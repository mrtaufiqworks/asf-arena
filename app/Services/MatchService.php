<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;

/**
 * Match state machine, server-authoritative timer, preparation, lineups,
 * events with corrections, result verification and finalization.
 * Every mutation locks the match row and bumps `version` (optimistic sync for clients).
 */
final class MatchService
{
    public const LIVE = ['first_half', 'half_time', 'second_half'];
    public const PRE = ['scheduled', 'preparation', 'awaiting_lineup', 'ready'];
    public const DONE = ['finalized', 'walkover'];

    public const TRANSITIONS = [
        'scheduled' => ['preparation', 'postponed', 'cancelled', 'walkover', 'awaiting_lineup'],
        'preparation' => ['awaiting_lineup', 'postponed', 'cancelled', 'walkover', 'scheduled'],
        'awaiting_lineup' => ['ready', 'postponed', 'cancelled', 'walkover', 'preparation'],
        'ready' => ['first_half', 'awaiting_lineup', 'postponed', 'cancelled', 'walkover'],
        'first_half' => ['half_time', 'interrupted'],
        'half_time' => ['second_half', 'interrupted'],
        'second_half' => ['full_time', 'interrupted'],
        'full_time' => ['penalty_shootout', 'awaiting_result'],
        'penalty_shootout' => ['awaiting_result', 'interrupted'],
        'awaiting_result' => ['finalized', 'disputed'],
        'disputed' => ['finalized', 'awaiting_result'],
        'finalized' => ['awaiting_result'],
        'interrupted' => ['first_half', 'half_time', 'second_half', 'penalty_shootout', 'abandoned'],
        'abandoned' => ['finalized'],
        'postponed' => ['scheduled', 'cancelled'],
        'cancelled' => [],
        'walkover' => ['awaiting_result'],
    ];

    public const EVENT_TYPES = ['goal', 'own_goal', 'penalty_goal', 'penalty_missed', 'yellow', 'second_yellow', 'red', 'injury', 'interruption', 'misconduct'];

    // ---------------------------------------------------------------- helpers

    public static function find(int $id): array
    {
        return DB::connection()->one('SELECT * FROM matches WHERE id = :id', ['id' => $id]) ?? throw new HttpException(404);
    }

    private static function lock(DB $db, int $id): array
    {
        return $db->lockOne('SELECT * FROM matches WHERE id = :id', ['id' => $id]) ?? throw new HttpException(404);
    }

    private static function assertTransition(array $m, string $to): void
    {
        if (!in_array($to, self::TRANSITIONS[$m['status']] ?? [], true)) {
            throw new RuleException('match.invalid_transition', ['from' => t('status.' . $m['status']), 'to' => t('status.' . $to)]);
        }
    }

    private static function save(DB $db, array $m, array $changes): void
    {
        $changes['version'] = (int)$m['version'] + 1;
        $changes['updated_at'] = now_utc();
        $n = $db->update('matches', $changes, 'id = :id AND version = :v', ['id' => $m['id'], 'v' => $m['version']]);
        if ($n === 0) {
            throw new RuleException('err.stale', [], 409);
        }
    }

    public static function elapsedMs(array $m, ?int $nowMs = null): int
    {
        $nowMs ??= now_ms();
        $e = (int)$m['period_elapsed_ms'];
        if ($m['period_started_ms'] !== null && !(int)$m['is_paused']) {
            $e += max(0, $nowMs - (int)$m['period_started_ms']);
        }
        return $e;
    }

    /** Match clock in seconds (counts up from 00:00; second half continues from half duration). */
    public static function clockSeconds(array $m, ?int $nowMs = null): int
    {
        $half = (int)$m['half_duration_s'];
        $e = min(intdiv(self::elapsedMs($m, $nowMs), 1000), $half); // no injury time
        return ((int)$m['period'] === 2 ? $half : 0) + $e;
    }

    public static function minuteOf(array $m, int $clockS): int
    {
        $half = (int)$m['half_duration_s'];
        $end = ((int)$m['period'] === 2 ? 2 * $half : $half);
        return (int)min(intdiv($clockS, 60) + 1, intdiv($end, 60));
    }

    public static function teamSide(array $m, int $teamId): string
    {
        if ((int)$m['home_team_id'] === $teamId) {
            return 'home';
        }
        if ((int)$m['away_team_id'] === $teamId) {
            return 'away';
        }
        throw new RuleException('match.team_not_in_match', [], 422);
    }

    public static function opponent(array $m, int $teamId): int
    {
        return self::teamSide($m, $teamId) === 'home' ? (int)$m['away_team_id'] : (int)$m['home_team_id'];
    }

    public static function matchDay(array $m): string
    {
        return $m['scheduled_at'] ? kl($m['scheduled_at'], 'Y-m-d') : kl_today();
    }

    /**
     * Can this player take part (start / enter) in this match now?
     * @return array{ok:bool,reason:?string,first_half_locked:bool}
     */
    public static function availability(array $m, array $reg): array
    {
        $db = DB::connection();
        $fail = fn(string $r) => ['ok' => false, 'reason' => $r, 'first_half_locked' => false];
        if ((int)$reg['team_id'] !== (int)$m['home_team_id'] && (int)$reg['team_id'] !== (int)$m['away_team_id']) {
            return $fail('avail.other_team');
        }
        if ($reg['status'] !== 'approved' || $reg['eligibility_status'] !== 'eligible') {
            return $fail('avail.not_eligible');
        }
        $team = $db->one('SELECT squad_status, status FROM teams WHERE id = :t', ['t' => $reg['team_id']]);
        if ($team['status'] !== 'approved' || !in_array($team['squad_status'], ['locked', 'approved'], true)) {
            return $fail('avail.squad_not_locked');
        }
        if (IdentityService::isBlacklisted((int)$reg['identity_id'])) {
            return $fail('avail.blacklisted');
        }
        if (!CheckinService::checkedIn((int)$reg['id'], self::matchDay($m))) {
            return $fail('avail.not_checked_in');
        }
        $s = DisciplineService::pendingSuspension((int)$reg['id'], (int)$m['id']);
        if ($s === 'full') {
            return $fail('avail.suspended');
        }
        return ['ok' => true, 'reason' => null, 'first_half_locked' => $s === 'first_half'];
    }

    // ---------------------------------------------------------------- preparation & lineups

    public static function prepare(int $matchId, string $homeSet, string $awaySet): void
    {
        if (!in_array($homeSet, ['home', 'away'], true) || !in_array($awaySet, ['home', 'away'], true)) {
            throw new HttpException(400);
        }
        $db = DB::connection();
        $db->tx(function (DB $db) use ($matchId, $homeSet, $awaySet) {
            $m = self::lock($db, $matchId);
            if (!in_array($m['status'], self::PRE, true)) {
                throw new RuleException('match.not_pre');
            }
            if (!$m['home_team_id'] || !$m['away_team_id']) {
                throw new RuleException('match.teams_unresolved');
            }
            $changes = ['home_jersey_set' => $homeSet, 'away_jersey_set' => $awaySet];
            if ($m['status'] === 'scheduled') {
                $changes['status'] = 'preparation';
            }
            self::save($db, $m, $changes);
        });
        AuditService::log('match.prepared', 'match', $matchId, ['after' => ['home_set' => $homeSet, 'away_set' => $awaySet]]);
    }

    /** Suggest jersey sets: if colours clash, the HOME team changes to its away set. */
    public static function suggestJerseys(array $m): array
    {
        $db = DB::connection();
        $h = $db->one('SELECT home_colour, away_colour FROM teams WHERE id = :t', ['t' => $m['home_team_id']]);
        $a = $db->one('SELECT home_colour, away_colour FROM teams WHERE id = :t', ['t' => $m['away_team_id']]);
        if (!$h || !$a) {
            return ['home' => 'home', 'away' => 'home', 'clash' => false];
        }
        $clash = SchoolService::normalize($h['home_colour']) === SchoolService::normalize($a['home_colour']);
        return ['home' => $clash ? 'away' : 'home', 'away' => 'home', 'clash' => $clash];
    }

    /** Marshal enters First Eleven obtained physically from the Captain. */
    public static function submitLineup(int $matchId, int $teamId, array $starterIds, int $goalkeeperId): int
    {
        $u = AuthService::require();
        $db = DB::connection();
        $id = $db->tx(function (DB $db) use ($matchId, $teamId, $starterIds, $goalkeeperId, $u) {
            $m = self::lock($db, $matchId);
            if (!in_array($m['status'], self::PRE, true)) {
                throw new RuleException('match.lineup_locked');
            }
            self::teamSide($m, $teamId);
            if (!$m['home_jersey_set'] || !$m['away_jersey_set']) {
                throw new RuleException('match.jersey_not_selected');
            }
            $team = $db->one('SELECT * FROM teams WHERE id = :t', ['t' => $teamId]);
            if (!PaymentService::clearedToPlay($team)) {
                throw new RuleException('match.team_payment_outstanding');
            }
            $rules = RulesService::for((int)$m['edition_id'], (int)$m['category_id']);
            $starterIds = array_values(array_unique(array_map('intval', $starterIds)));
            if (count($starterIds) < (int)$rules['lineup_min'] || count($starterIds) > (int)$rules['lineup_max']) {
                throw new RuleException('lineup.size', ['min' => $rules['lineup_min'], 'max' => $rules['lineup_max']], 422);
            }
            if (!in_array($goalkeeperId, $starterIds, true)) {
                throw new RuleException('lineup.goalkeeper_required', [], 422);
            }
            foreach ($starterIds as $rid) {
                $reg = $db->one('SELECT * FROM player_registrations WHERE id = :id AND team_id = :t', ['id' => $rid, 't' => $teamId]);
                if (!$reg) {
                    throw new RuleException('avail.other_team', [], 422);
                }
                $a = self::availability($m, $reg);
                if (!$a['ok']) {
                    throw new RuleException($a['reason'], ['jersey' => $reg[($m[self::teamSide($m, $teamId) . '_jersey_set'] === 'away' ? 'jersey_away' : 'jersey_home')]], 422);
                }
                if ($a['first_half_locked']) {
                    throw new RuleException('lineup.first_half_suspended_cannot_start', [], 422);
                }
            }
            $version = (int)$db->val('SELECT COALESCE(MAX(version),0) FROM lineups WHERE match_id = :m AND team_id = :t', ['m' => $matchId, 't' => $teamId]) + 1;
            $db->run("UPDATE lineups SET status = 'superseded' WHERE match_id = :m AND team_id = :t AND status IN ('submitted','confirmed','rejected')", ['m' => $matchId, 't' => $teamId]);
            $lid = $db->insert('lineups', [
                'match_id' => $matchId, 'team_id' => $teamId, 'version' => $version, 'status' => 'submitted',
                'goalkeeper_registration_id' => $goalkeeperId, 'submitted_by' => $u['id'], 'submitted_at' => now_utc(),
            ]);
            foreach ($starterIds as $rid) {
                $db->insert('lineup_players', ['lineup_id' => $lid, 'registration_id' => $rid]);
            }
            self::save($db, $m, ['status' => in_array($m['status'], ['scheduled', 'preparation', 'ready'], true) ? 'awaiting_lineup' : $m['status']]);
            return $lid;
        });
        AuditService::log('lineup.submitted', 'match', $matchId, ['after' => ['team_id' => $teamId, 'lineup_id' => $id]]);
        NotificationService::notifyTeamCaptain($teamId, 'lineup_confirm', [], '/captain/matches/' . $matchId, 'lu' . $id);
        return $id;
    }

    /**
     * Captain confirms (or Marshal records confirmation from a teammate when the Captain is absent).
     */
    public static function decideLineup(int $lineupId, bool $confirm, ?string $note, ?int $teammateRegId = null): void
    {
        $u = AuthService::require();
        $db = DB::connection();
        $matchId = $db->tx(function (DB $db) use ($lineupId, $confirm, $note, $teammateRegId, $u) {
            $l = $db->lockOne('SELECT * FROM lineups WHERE id = :id', ['id' => $lineupId]) ?? throw new HttpException(404);
            $m = self::lock($db, (int)$l['match_id']);
            if ($u['role'] === 'captain') {
                if (!Policy::captainOwnsTeam($u, (int)$l['team_id'])) {
                    throw new HttpException(404);
                }
            } else {
                if (!Policy::canOperateMatch($u, $m)) {
                    throw new HttpException(403);
                }
                if ($confirm && (!$teammateRegId || !$note)) {
                    throw new RuleException('lineup.teammate_confirmation_required', [], 422);
                }
                if ($teammateRegId && !$db->val("SELECT 1 FROM player_registrations WHERE id = :r AND team_id = :t AND status = 'approved'", ['r' => $teammateRegId, 't' => $l['team_id']])) {
                    throw new HttpException(422);
                }
            }
            if ($l['status'] !== 'submitted') {
                throw new RuleException('lineup.not_pending');
            }
            if (!in_array($m['status'], self::PRE, true)) {
                throw new RuleException('match.lineup_locked');
            }
            if (!$confirm && !$note) {
                throw new RuleException('val.reason_required', [], 422);
            }
            $db->update('lineups', [
                'status' => $confirm ? 'confirmed' : 'rejected', 'decided_at' => now_utc(),
                'confirmed_by_user_id' => $u['id'], 'confirmed_by_registration_id' => $teammateRegId, 'decision_note' => $note,
            ], 'id = :id', ['id' => $lineupId]);
            $confirmed = (int)$db->val("SELECT COUNT(*) FROM lineups WHERE match_id = :m AND status = 'confirmed'", ['m' => $m['id']]);
            $newStatus = $confirmed >= 2 ? 'ready' : 'awaiting_lineup';
            if ($m['status'] !== $newStatus) {
                self::save($db, $m, ['status' => $newStatus]);
            } else {
                self::save($db, $m, []);
            }
            return (int)$m['id'];
        });
        AuditService::log($confirm ? 'lineup.confirmed' : 'lineup.rejected', 'lineup', $lineupId, ['reason' => $note, 'after' => ['teammate_registration_id' => $teammateRegId]]);
    }

    public static function currentLineup(int $matchId, int $teamId): ?array
    {
        $db = DB::connection();
        $l = $db->one("SELECT * FROM lineups WHERE match_id = :m AND team_id = :t AND status <> 'superseded' ORDER BY version DESC LIMIT 1", ['m' => $matchId, 't' => $teamId]);
        if ($l) {
            $l['players'] = array_map('intval', array_column($db->all('SELECT registration_id FROM lineup_players WHERE lineup_id = :l', ['l' => $l['id']]), 'registration_id'));
        }
        return $l;
    }

    // ---------------------------------------------------------------- timer & periods

    public static function kickOff(int $matchId, bool $adminOverride = false, ?string $reason = null): void
    {
        $db = DB::connection();
        $db->tx(function (DB $db) use ($matchId, $adminOverride) {
            $m = self::lock($db, $matchId);
            if ($m['status'] !== 'ready') {
                throw new RuleException('match.lineup_unconfirmed');
            }
            self::assertTransition($m, 'first_half');
            foreach (['home', 'away'] as $side) {
                $teamId = (int)$m[$side . '_team_id'];
                $l = self::currentLineup($matchId, $teamId);
                if (!$l || $l['status'] !== 'confirmed') {
                    throw new RuleException('match.lineup_unconfirmed');
                }
                $db->run('DELETE FROM match_player_states WHERE match_id = :m AND team_id = :t', ['m' => $matchId, 't' => $teamId]);
                $roster = $db->all("SELECT * FROM player_registrations WHERE team_id = :t AND status = 'approved'", ['t' => $teamId]);
                foreach ($roster as $reg) {
                    $isStarter = in_array((int)$reg['id'], $l['players'], true);
                    $a = self::availability($m, $reg);
                    if ($isStarter && (!$a['ok'] || $a['first_half_locked'])) {
                        throw new RuleException($a['reason'] ?? 'lineup.first_half_suspended_cannot_start', ['jersey' => $reg['jersey_home']]);
                    }
                    if (!$a['ok']) {
                        continue; // not checked in yet / suspended: may be added later if they arrive
                    }
                    $db->insert('match_player_states', [
                        'match_id' => $matchId, 'team_id' => $teamId, 'registration_id' => $reg['id'],
                        'state' => $isStarter ? 'on_field' : 'on_bench', 'started' => $isStarter ? 1 : 0,
                        'is_goalkeeper' => (int)$reg['id'] === (int)$l['goalkeeper_registration_id'] ? 1 : 0,
                        'first_half_locked' => $a['first_half_locked'] ? 1 : 0,
                    ]);
                    if ($isStarter) {
                        $db->insert('match_participation', ['match_id' => $matchId, 'registration_id' => $reg['id'], 'in_period' => 1, 'in_elapsed_s' => 0]);
                    }
                }
            }
            self::save($db, $m, ['status' => 'first_half', 'period' => 1, 'period_started_ms' => now_ms(), 'period_elapsed_ms' => 0, 'is_paused' => 0, 'kickoff_at' => now_utc()]);
        });
        AuditService::log('match.kickoff', 'match', $matchId, ['reason' => $reason]);
        self::notifyBoth(self::find($matchId), 'match_started');
    }

    public static function pause(int $matchId): void
    {
        DB::connection()->tx(function (DB $db) use ($matchId) {
            $m = self::lock($db, $matchId);
            if (!in_array($m['status'], ['first_half', 'second_half'], true) || (int)$m['is_paused']) {
                throw new RuleException('match.cannot_pause');
            }
            self::save($db, $m, ['period_elapsed_ms' => self::elapsedMs($m), 'period_started_ms' => null, 'is_paused' => 1]);
        });
        AuditService::log('match.pause', 'match', $matchId);
    }

    public static function resume(int $matchId): void
    {
        DB::connection()->tx(function (DB $db) use ($matchId) {
            $m = self::lock($db, $matchId);
            if (!in_array($m['status'], ['first_half', 'second_half'], true) || !(int)$m['is_paused']) {
                throw new RuleException('match.cannot_resume');
            }
            self::save($db, $m, ['period_started_ms' => now_ms(), 'is_paused' => 0]);
        });
        AuditService::log('match.resume', 'match', $matchId);
    }

    public static function endPeriod(int $matchId): void
    {
        $db = DB::connection();
        $after = $db->tx(function (DB $db) use ($matchId) {
            $m = self::lock($db, $matchId);
            if (!in_array($m['status'], ['first_half', 'second_half'], true)) {
                throw new RuleException('match.invalid_transition', ['from' => t('status.' . $m['status']), 'to' => '-']);
            }
            $half = (int)$m['half_duration_s'];
            if ($m['status'] === 'first_half') {
                self::save($db, $m, ['status' => 'half_time', 'period_elapsed_ms' => min(self::elapsedMs($m), $half * 1000), 'period_started_ms' => null, 'is_paused' => 0]);
                return 'half_time';
            }
            // Full time: close participation intervals.
            $db->run('UPDATE match_participation SET out_period = 2, out_elapsed_s = :s WHERE match_id = :m AND out_period IS NULL', ['s' => 2 * $half, 'm' => $matchId]);
            $koDraw = $m['stage'] !== 'group' && (int)$m['home_score'] === (int)$m['away_score'];
            self::save($db, $m, ['status' => $koDraw ? 'penalty_shootout' : 'awaiting_result', 'period_elapsed_ms' => min(self::elapsedMs($m), $half * 1000), 'period_started_ms' => null, 'is_paused' => 0, 'ended_at' => now_utc()]);
            return $koDraw ? 'penalty_shootout' : 'full_time';
        });
        AuditService::log('match.period_end', 'match', $matchId, ['after' => ['result' => $after]]);
        if ($after === 'full_time') {
            $m = self::find($matchId);
            self::notifyBoth($m, 'result_confirm', '/captain/matches/' . $matchId);
        }
    }

    public static function startSecondHalf(int $matchId): void
    {
        DB::connection()->tx(function (DB $db) use ($matchId) {
            $m = self::lock($db, $matchId);
            if ($m['status'] !== 'half_time') {
                throw new RuleException('match.invalid_transition', ['from' => t('status.' . $m['status']), 'to' => t('status.second_half')]);
            }
            // First-half suspensions end: players become available from the bench.
            $db->run('UPDATE match_player_states SET first_half_locked = 0 WHERE match_id = :m', ['m' => $matchId]);
            self::save($db, $m, ['status' => 'second_half', 'period' => 2, 'period_started_ms' => now_ms(), 'period_elapsed_ms' => 0, 'is_paused' => 0]);
        });
        AuditService::log('match.second_half', 'match', $matchId);
    }

    public static function interrupt(int $matchId, string $reason): void
    {
        DB::connection()->tx(function (DB $db) use ($matchId, $reason) {
            $m = self::lock($db, $matchId);
            self::assertTransition($m, 'interrupted');
            $changes = ['status' => 'interrupted', 'status_before_interrupt' => $m['status'], 'interruption_reason' => mb_substr($reason, 0, 255)];
            if ($m['period_started_ms'] !== null) {
                $changes['period_elapsed_ms'] = self::elapsedMs($m);
                $changes['period_started_ms'] = null;
                $changes['is_paused'] = 1;
            }
            self::save($db, $m, $changes);
            self::insertEvent($db, $m, 'interruption', null, null, null, null, $reason, null);
        });
        AuditService::log('match.interrupted', 'match', $matchId, ['reason' => $reason]);
        NotificationService::notifyAdmins('match_interrupted', ['no' => (string)self::find($matchId)['match_no']], '/admin/matches/' . $matchId, 'int' . $matchId . now_utc());
    }

    /** Resume the remaining duration after an interruption (e.g. weather). */
    public static function resumeAfterInterruption(int $matchId, ?int $newHalfMinutes, string $reason): void
    {
        $u = AuthService::require();
        DB::connection()->tx(function (DB $db) use ($matchId, $newHalfMinutes, $reason, $u) {
            $m = self::lock($db, $matchId);
            if ($m['status'] !== 'interrupted') {
                throw new RuleException('match.not_interrupted');
            }
            $back = $m['status_before_interrupt'] ?: 'first_half';
            $changes = ['status' => $back, 'status_before_interrupt' => null];
            if ($newHalfMinutes !== null) {
                if (!PermissionService::has($u, 'match.admin')) {
                    throw new HttpException(403);
                }
                $newS = $newHalfMinutes * 60;
                if ($newS * 1000 < (int)$m['period_elapsed_ms'] || $newS < 60) {
                    throw new RuleException('match.duration_too_short', [], 422);
                }
                $changes['half_duration_s'] = $newS;
            }
            if (in_array($back, ['first_half', 'second_half'], true)) {
                $changes['period_started_ms'] = now_ms();
                $changes['is_paused'] = 0;
            }
            self::save($db, $m, $changes);
        });
        AuditService::log('match.resumed', 'match', $matchId, ['reason' => $reason, 'after' => ['half_minutes' => $newHalfMinutes]]);
    }

    // ---------------------------------------------------------------- events

    /**
     * Record a match event. Idempotent on $clientOpId (offline retry safe).
     * @return array the event row
     */
    public static function recordEvent(int $matchId, string $type, ?int $teamId, ?int $regId, ?int $relatedRegId, ?string $clientOpId, ?string $note = null, ?int $correctsEventId = null): array
    {
        if (!in_array($type, self::EVENT_TYPES, true)) {
            throw new HttpException(400);
        }
        $db = DB::connection();
        if ($clientOpId) {
            $existing = $db->one('SELECT * FROM match_events WHERE client_op_id = :c', ['c' => $clientOpId]);
            if ($existing) {
                if ((int)$existing['match_id'] !== $matchId) {
                    throw new HttpException(409);
                }
                return $existing;
            }
        }
        $u = AuthService::require();
        $belowMin = null;
        $event = $db->tx(function (DB $db) use ($matchId, $type, $teamId, $regId, $relatedRegId, $clientOpId, $note, $correctsEventId, $u, &$belowMin) {
            $m = self::lock($db, $matchId);
            $isAdminEdit = in_array($m['status'], ['awaiting_result', 'disputed', 'full_time'], true) && PermissionService::has($u, 'match.admin');
            $goalTypes = ['goal', 'own_goal', 'penalty_goal', 'penalty_missed'];
            if (in_array($type, $goalTypes, true) && !in_array($m['status'], ['first_half', 'second_half'], true) && !$isAdminEdit) {
                throw new RuleException('match.not_active');
            }
            if (!in_array($m['status'], array_merge(self::LIVE, ['interrupted']), true) && !$isAdminEdit) {
                throw new RuleException('match.not_active');
            }
            $meta = [];
            if ($type !== 'interruption') {
                if (!$teamId || !$regId) {
                    throw new RuleException('val.required', [], 422);
                }
                self::teamSide($m, $teamId);
                $st = $db->one('SELECT * FROM match_player_states WHERE match_id = :m AND registration_id = :r AND team_id = :t', ['m' => $matchId, 'r' => $regId, 't' => $teamId]);
                if (!$st) {
                    throw new RuleException('event.player_not_in_match', [], 422);
                }
                $meta['prev_state'] = $st['state'];
                if (in_array($type, $goalTypes, true) && $st['state'] !== 'on_field' && !$isAdminEdit) {
                    throw new RuleException('event.player_not_on_field', [], 422);
                }
                if (in_array($type, ['yellow', 'second_yellow', 'red', 'misconduct'], true) && $st['state'] === 'sent_off') {
                    throw new RuleException('event.player_sent_off', [], 422);
                }
                if ($type === 'yellow') {
                    $yellows = (int)$db->val("SELECT COUNT(*) FROM match_events WHERE match_id = :m AND registration_id = :r AND etype = 'yellow' AND status = 'active'", ['m' => $matchId, 'r' => $regId]);
                    if ($yellows >= 1) {
                        $type = 'second_yellow';
                    }
                }
                if ($type === 'second_yellow' && !(int)$db->val("SELECT COUNT(*) FROM match_events WHERE match_id = :m AND registration_id = :r AND etype = 'yellow' AND status = 'active'", ['m' => $matchId, 'r' => $regId])) {
                    throw new RuleException('event.second_yellow_without_first', [], 422);
                }
                if ($relatedRegId !== null) {
                    if ($type !== 'goal' && $type !== 'penalty_goal') {
                        throw new RuleException('event.assist_only_for_goal', [], 422);
                    }
                    $ast = $db->one('SELECT * FROM match_player_states WHERE match_id = :m AND registration_id = :r AND team_id = :t', ['m' => $matchId, 'r' => $relatedRegId, 't' => $teamId]);
                    if (!$ast || $relatedRegId === $regId || ($ast['state'] !== 'on_field' && !$isAdminEdit)) {
                        throw new RuleException('event.assist_invalid', [], 422);
                    }
                }
            }
            $ev = self::insertEvent($db, $m, $type, $teamId, $regId, $relatedRegId, $clientOpId, $note, $correctsEventId, $meta);
            if (in_array($type, ['second_yellow', 'red'], true)) {
                $wasOnField = $meta['prev_state'] === 'on_field';
                $db->run("UPDATE match_player_states SET state = 'sent_off' WHERE match_id = :m AND registration_id = :r", ['m' => $matchId, 'r' => $regId]);
                if ($wasOnField) {
                    self::closeParticipation($db, $m, (int)$regId);
                    $belowMin = self::checkMinimum($db, $m, (int)$teamId);
                }
            }
            if ($type === 'injury' && $note === 'leaves_field') {
                if ($meta['prev_state'] === 'on_field') {
                    $db->run("UPDATE match_player_states SET state = 'injured' WHERE match_id = :m AND registration_id = :r", ['m' => $matchId, 'r' => $regId]);
                    self::closeParticipation($db, $m, (int)$regId);
                    $belowMin = self::checkMinimum($db, $m, (int)$teamId);
                }
            }
            self::recomputeScore($db, $matchId);
            $fresh = self::lock($db, $matchId);
            self::save($db, $fresh, []);
            return $ev;
        });
        AuditService::log('match.event', 'match', $matchId, ['after' => ['type' => $event['etype'], 'event' => $event['public_id']]]);
        if ($belowMin) {
            self::interrupt($matchId, 'below_minimum_players');
        }
        return $event;
    }

    public static function insertEvent(DB $db, array $m, string $type, ?int $teamId, ?int $regId, ?int $relatedRegId, ?string $clientOpId, ?string $note, ?int $corrects, array $meta = []): array
    {
        $seq = (int)$db->val('SELECT COALESCE(MAX(seq),0) FROM match_events WHERE match_id = :m', ['m' => $m['id']]) + 1;
        $clock = self::clockSeconds($m);
        $isClockRunning = in_array($m['status'], ['first_half', 'second_half', 'interrupted', 'half_time'], true);
        $row = [
            'public_id' => ulid(), 'match_id' => $m['id'], 'seq' => $seq, 'team_id' => $teamId, 'registration_id' => $regId,
            'related_registration_id' => $relatedRegId, 'etype' => $type, 'period' => max(1, (int)$m['period']),
            'elapsed_s' => $isClockRunning ? $clock : null, 'minute_display' => $isClockRunning ? self::minuteOf($m, $clock) : null,
            'server_ts_ms' => now_ms(), 'client_op_id' => $clientOpId, 'status' => 'active', 'corrects_event_id' => $corrects,
            'note' => $note ? mb_substr($note, 0, 255) : null, 'meta_json' => $meta ? json_encode($meta) : null,
            'created_by' => AuthService::require()['id'], 'created_at' => now_utc(),
        ];
        $row['id'] = $db->insert('match_events', $row);
        return $row;
    }

    private static function closeParticipation(DB $db, array $m, int $regId): void
    {
        $db->run('UPDATE match_participation SET out_period = :p, out_elapsed_s = :s WHERE match_id = :m AND registration_id = :r AND out_period IS NULL', ['p' => max(1, (int)$m['period']), 's' => self::clockSeconds($m), 'm' => $m['id'], 'r' => $regId]);
    }

    public static function onFieldCount(DB $db, int $matchId, int $teamId): int
    {
        return (int)$db->val("SELECT COUNT(*) FROM match_player_states WHERE match_id = :m AND team_id = :t AND state = 'on_field'", ['m' => $matchId, 't' => $teamId]);
    }

    private static function checkMinimum(DB $db, array $m, int $teamId): bool
    {
        $rules = RulesService::for((int)$m['edition_id'], (int)$m['category_id']);
        return self::onFieldCount($db, (int)$m['id'], $teamId) < (int)$rules['min_players_continue'];
    }

    /** Scores are always derived from active events (corrections recalculate automatically). */
    public static function recomputeScore(DB $db, int $matchId): void
    {
        $m = $db->one('SELECT * FROM matches WHERE id = :id', ['id' => $matchId]);
        if (in_array($m['result_type'], ['walkover', 'admin_decision', 'both_absent'], true)) {
            return;
        }
        $home = 0;
        $away = 0;
        foreach ($db->all("SELECT etype, team_id FROM match_events WHERE match_id = :m AND status = 'active' AND etype IN ('goal','penalty_goal','own_goal')", ['m' => $matchId]) as $e) {
            $scoringHome = $e['etype'] === 'own_goal' ? (int)$e['team_id'] === (int)$m['away_team_id'] : (int)$e['team_id'] === (int)$m['home_team_id'];
            $scoringHome ? $home++ : $away++;
        }
        $db->update('matches', ['home_score' => $home, 'away_score' => $away], 'id = :id', ['id' => $matchId]);
    }

    /** Authorized correction: void the original (kept for history) and optionally record a replacement. */
    public static function voidEvent(int $eventId, string $reason): void
    {
        $u = AuthService::require();
        $db = DB::connection();
        $matchId = $db->tx(function (DB $db) use ($eventId, $reason, $u) {
            $e = $db->lockOne('SELECT * FROM match_events WHERE id = :id', ['id' => $eventId]) ?? throw new HttpException(404);
            $m = self::lock($db, (int)$e['match_id']);
            if (in_array($m['status'], self::DONE, true)) {
                throw new RuleException('match.finalized_locked');
            }
            if (!in_array($m['status'], array_merge(self::LIVE, ['interrupted', 'penalty_shootout']), true) && !PermissionService::has($u, 'match.admin')) {
                throw new HttpException(403);
            }
            if ($e['status'] !== 'active') {
                throw new RuleException('event.already_void');
            }
            if (in_array($e['etype'], ['sub_normal', 'sub_injury'], true)) {
                throw new RuleException('event.use_substitution_revert');
            }
            $db->update('match_events', ['status' => 'voided', 'void_reason' => $reason, 'voided_by' => $u['id'], 'voided_at' => now_utc()], 'id = :id', ['id' => $eventId]);
            $meta = json_decode((string)$e['meta_json'], true) ?: [];
            if (in_array($e['etype'], ['second_yellow', 'red'], true) || ($e['etype'] === 'injury' && $e['note'] === 'leaves_field')) {
                $prev = $meta['prev_state'] ?? 'on_bench';
                $db->run('UPDATE match_player_states SET state = :s WHERE match_id = :m AND registration_id = :r', ['s' => $prev, 'm' => $m['id'], 'r' => $e['registration_id']]);
                if ($prev === 'on_field') {
                    // Reopen the participation interval that the dismissal closed.
                    $last = $db->one('SELECT id FROM match_participation WHERE match_id = :m AND registration_id = :r ORDER BY id DESC LIMIT 1', ['m' => $m['id'], 'r' => $e['registration_id']]);
                    if ($last) {
                        $db->update('match_participation', ['out_period' => null, 'out_elapsed_s' => null], 'id = :id', ['id' => $last['id']]);
                    }
                }
            }
            self::recomputeScore($db, (int)$m['id']);
            $fresh = self::lock($db, (int)$m['id']);
            self::save($db, $fresh, []);
            return (int)$m['id'];
        });
        AuditService::log('match.event_voided', 'match_event', $eventId, ['reason' => $reason]);
        $m = self::find($matchId);
        if (in_array($m['status'], ['awaiting_result', 'disputed'], true)) {
            DisciplineService::rebuildCategory((int)$m['category_id']);
        }
    }

    // ---------------------------------------------------------------- results

    public static function confirmResult(int $matchId, int $teamId, string $decision, ?string $reason, bool $adminException = false): void
    {
        $u = AuthService::require();
        if (!in_array($decision, ['confirm', 'dispute'], true)) {
            throw new HttpException(400);
        }
        if ($decision === 'dispute' && !$reason) {
            throw new RuleException('val.reason_required', [], 422);
        }
        $db = DB::connection();
        $db->tx(function (DB $db) use ($matchId, $teamId, $decision, $reason, $adminException, $u) {
            $m = self::lock($db, $matchId);
            self::teamSide($m, $teamId);
            if ($m['status'] !== 'awaiting_result') {
                throw new RuleException('match.not_awaiting_result');
            }
            if ($adminException) {
                if (!PermissionService::has($u, 'match.admin') || !$reason) {
                    throw new HttpException(403);
                }
            } elseif (!Policy::captainOwnsTeam($u, $teamId)) {
                throw new HttpException(404);
            }
            try {
                $db->insert('result_confirmations', [
                    'match_id' => $matchId, 'team_id' => $teamId, 'result_version' => $m['result_version'], 'decision' => $decision,
                    'reason' => $reason, 'user_id' => $u['id'], 'via_admin_exception' => $adminException ? 1 : 0, 'created_at' => now_utc(),
                ]);
            } catch (\PDOException $e) {
                if (DB::isUniqueViolation($e)) {
                    throw new RuleException('result.already_answered', [], 409);
                }
                throw $e;
            }
            self::save($db, $m, $decision === 'dispute' ? ['status' => 'disputed'] : []);
        });
        AuditService::log('result.' . $decision, 'match', $matchId, ['reason' => $reason, 'after' => ['team_id' => $teamId, 'admin_exception' => $adminException]]);
        if ($decision === 'dispute') {
            NotificationService::notifyAdmins('result_disputed', ['no' => (string)self::find($matchId)['match_no']], '/admin/matches/' . $matchId, 'disp' . $matchId . now_utc());
        }
    }

    public static function confirmationsComplete(array $m): bool
    {
        $n = (int)DB::connection()->val("SELECT COUNT(DISTINCT team_id) FROM result_confirmations WHERE match_id = :m AND result_version = :v AND decision = 'confirm'", ['m' => $m['id'], 'v' => $m['result_version']]);
        return $n >= 2;
    }

    /** Marshal finalizes after both Captains confirmed; Admin may finalize disputed matches after review. */
    public static function finalize(int $matchId, ?string $adminNote = null): void
    {
        $u = AuthService::require();
        $db = DB::connection();
        $db->tx(function (DB $db) use ($matchId, $adminNote, $u) {
            $m = self::lock($db, $matchId);
            $isAdmin = PermissionService::has($u, 'match.admin');
            if ($m['status'] === 'disputed' || $m['status'] === 'abandoned') {
                if (!$isAdmin || !$adminNote) {
                    throw new RuleException('result.dispute_admin_only');
                }
            } elseif ($m['status'] === 'awaiting_result') {
                if (!self::confirmationsComplete($m)) {
                    throw new RuleException('result.awaiting_captains');
                }
            } else {
                throw new RuleException('match.not_awaiting_result');
            }
            [$winner, $loser] = self::decideWinner($db, $m);
            if ($m['stage'] !== 'group' && $winner === null) {
                throw new RuleException('result.knockout_needs_winner');
            }
            CompetitionService::guardDownstream($db, $m, $winner, $loser);
            self::save($db, $m, ['status' => 'finalized', 'winner_team_id' => $winner, 'loser_team_id' => $loser, 'finalized_at' => now_utc(), 'finalized_by' => $u['id'], 'result_type' => $m['result_type'] ?: ($m['so_home'] !== null ? 'shootout' : 'normal')]);
            if ($m['stage'] === 'group') {
                CompetitionService::assertGroupDependantsConsistent((int)$m['category_id']);
            }
        });
        AuditService::log('match.finalized', 'match', $matchId, ['reason' => $adminNote]);
        self::afterResult($matchId);
    }

    public static function decideWinner(DB $db, array $m): array
    {
        $h = (int)$m['home_team_id'];
        $a = (int)$m['away_team_id'];
        if ((int)$m['home_score'] > (int)$m['away_score']) {
            return [$h, $a];
        }
        if ((int)$m['away_score'] > (int)$m['home_score']) {
            return [$a, $h];
        }
        if ($m['so_home'] !== null && $m['so_away'] !== null && (int)$m['so_home'] !== (int)$m['so_away']) {
            return (int)$m['so_home'] > (int)$m['so_away'] ? [$h, $a] : [$a, $h];
        }
        $so = $db->one("SELECT winner_team_id FROM penalty_shootouts WHERE match_id = :m AND status = 'decided'", ['m' => $m['id']]);
        if ($so && $so['winner_team_id']) {
            $w = (int)$so['winner_team_id'];
            return [$w, $w === $h ? $a : $h];
        }
        return [null, null];
    }

    public static function afterResult(int $matchId): void
    {
        $m = self::find($matchId);
        DisciplineService::rebuildCategory((int)$m['category_id']);
        CompetitionService::resolveBracket((int)$m['category_id']);
        self::notifyBoth($m, 'match_finalized', '/captain/matches/' . $matchId);
    }

    /** Admin reopens a finalized result (step-up at route level). Requires fresh confirmations. */
    public static function reopen(int $matchId, string $reason): void
    {
        $db = DB::connection();
        $db->tx(function (DB $db) use ($matchId) {
            $m = self::lock($db, $matchId);
            if (!in_array($m['status'], self::DONE, true)) {
                throw new RuleException('match.not_finalized');
            }
            self::save($db, $m, ['status' => 'awaiting_result', 'result_version' => (int)$m['result_version'] + 1, 'reopen_count' => (int)$m['reopen_count'] + 1, 'finalized_at' => null]);
        });
        AuditService::log('match.reopened', 'match', $matchId, ['reason' => $reason]);
        $m = self::find($matchId);
        DisciplineService::rebuildCategory((int)$m['category_id']);
        self::notifyBoth($m, 'result_confirm', '/captain/matches/' . $matchId);
    }

    /** Walkover / both absent (Admin). Default 3–0; both absent: no points for either. */
    public static function walkover(int $matchId, ?int $absentTeamId, bool $bothAbsent, string $reason): void
    {
        $u = AuthService::require();
        $db = DB::connection();
        $db->tx(function (DB $db) use ($matchId, $absentTeamId, $bothAbsent, $reason, $u) {
            $m = self::lock($db, $matchId);
            self::assertTransition($m, 'walkover');
            $rules = RulesService::for((int)$m['edition_id'], (int)$m['category_id']);
            if ($m['scheduled_at'] && strtotime($m['scheduled_at'] . ' UTC') + 60 * (int)$rules['walkover_grace_minutes'] > time()) {
                throw new RuleException('match.grace_not_elapsed', ['min' => $rules['walkover_grace_minutes']]);
            }
            if ($bothAbsent) {
                if ($m['stage'] !== 'group') {
                    throw new RuleException('match.both_absent_knockout');
                }
                self::save($db, $m, ['status' => 'walkover', 'result_type' => 'both_absent', 'home_score' => 0, 'away_score' => 0, 'winner_team_id' => null, 'loser_team_id' => null, 'finalized_at' => now_utc(), 'finalized_by' => $u['id']]);
                return;
            }
            $side = self::teamSide($m, (int)$absentTeamId);
            [$w, $l] = $rules['walkover_score'];
            $present = self::opponent($m, (int)$absentTeamId);
            CompetitionService::guardDownstream($db, $m, $present, (int)$absentTeamId);
            self::save($db, $m, [
                'status' => 'walkover', 'result_type' => 'walkover',
                'home_score' => $side === 'home' ? $l : $w, 'away_score' => $side === 'home' ? $w : $l,
                'winner_team_id' => $present, 'loser_team_id' => $absentTeamId, 'finalized_at' => now_utc(), 'finalized_by' => $u['id'],
            ]);
            if ($m['stage'] === 'group') {
                CompetitionService::assertGroupDependantsConsistent((int)$m['category_id']);
            }
        });
        AuditService::log('match.walkover', 'match', $matchId, ['reason' => $reason, 'after' => ['absent_team' => $absentTeamId, 'both' => $bothAbsent]]);
        self::afterResult($matchId);
    }

    /** Admin decision for abandoned/serious-misconduct matches based on the referee's report. */
    public static function adminDecision(int $matchId, int $homeScore, int $awayScore, ?int $winnerTeamId, string $reason): void
    {
        $u = AuthService::require();
        $db = DB::connection();
        $db->tx(function (DB $db) use ($matchId, $homeScore, $awayScore, $winnerTeamId, $reason, $u) {
            $m = self::lock($db, $matchId);
            if (!in_array($m['status'], ['interrupted', 'abandoned', 'disputed', 'awaiting_result'], true)) {
                throw new RuleException('match.invalid_transition', ['from' => t('status.' . $m['status']), 'to' => t('status.finalized')]);
            }
            if ($winnerTeamId !== null) {
                self::teamSide($m, $winnerTeamId);
            }
            if ($m['stage'] !== 'group' && $winnerTeamId === null && $homeScore === $awayScore) {
                throw new RuleException('result.knockout_needs_winner');
            }
            $winner = $winnerTeamId ?? ($homeScore > $awayScore ? (int)$m['home_team_id'] : ($awayScore > $homeScore ? (int)$m['away_team_id'] : null));
            $loser = $winner === null ? null : self::opponent($m, $winner);
            CompetitionService::guardDownstream($db, $m, $winner, $loser);
            $db->run('UPDATE match_participation SET out_period = :p, out_elapsed_s = :s WHERE match_id = :m AND out_period IS NULL', ['p' => max(1, (int)$m['period']), 's' => self::clockSeconds($m), 'm' => $matchId]);
            self::save($db, $m, ['status' => 'finalized', 'result_type' => 'admin_decision', 'home_score' => $homeScore, 'away_score' => $awayScore, 'winner_team_id' => $winner, 'loser_team_id' => $loser, 'finalized_at' => now_utc(), 'finalized_by' => $u['id'], 'interruption_reason' => mb_substr($reason, 0, 255)]);
        });
        AuditService::log('match.admin_decision', 'match', $matchId, ['reason' => $reason, 'after' => ['home' => $homeScore, 'away' => $awayScore, 'winner' => $winnerTeamId]]);
        self::afterResult($matchId);
    }

    public static function abandon(int $matchId, string $reason): void
    {
        DB::connection()->tx(function (DB $db) use ($matchId) {
            $m = self::lock($db, $matchId);
            self::assertTransition($m, 'abandoned');
            self::save($db, $m, ['status' => 'abandoned']);
        });
        AuditService::log('match.abandoned', 'match', $matchId, ['reason' => $reason]);
    }

    public static function setStatus(int $matchId, string $to, string $reason): void
    {
        if (!in_array($to, ['postponed', 'cancelled', 'scheduled'], true)) {
            throw new HttpException(400);
        }
        DB::connection()->tx(function (DB $db) use ($matchId, $to) {
            $m = self::lock($db, $matchId);
            self::assertTransition($m, $to);
            self::save($db, $m, ['status' => $to]);
        });
        AuditService::log('match.status_' . $to, 'match', $matchId, ['reason' => $reason]);
        self::notifyBoth(self::find($matchId), 'fixture_changed', '/captain/matches');
    }

    private static function notifyBoth(array $m, string $type, ?string $link = null): void
    {
        foreach (['home_team_id', 'away_team_id'] as $k) {
            if ($m[$k]) {
                NotificationService::notifyTeamCaptain((int)$m[$k], $type, ['no' => (string)$m['match_no']], $link ?? '/captain/matches', $type . $m['id'] . '-' . $m['result_version'] . '-' . $m['updated_at']);
            }
        }
    }

    // ---------------------------------------------------------------- read models

    /** Public-safe live snapshot (no personal data). */
    public static function snapshot(int $matchId, bool $includeLineups = true): array
    {
        $db = DB::connection();
        $m = self::find($matchId);
        $teams = [];
        foreach (['home', 'away'] as $side) {
            $tid = $m[$side . '_team_id'];
            $teams[$side] = $tid ? $db->one('SELECT id, public_id, name, logo_path FROM teams WHERE id = :t', ['t' => $tid]) : ['name' => $m[$side . '_source'], 'logo_path' => null, 'id' => null];
        }
        $jersey = fn(string $side) => $m[$side . '_jersey_set'] === 'away' ? 'jersey_away' : 'jersey_home';
        $events = [];
        foreach ($db->all("SELECT e.public_id, e.seq, e.etype, e.team_id, e.minute_display, e.period, e.registration_id, e.related_registration_id, e.status, i1.full_name AS player, i2.full_name AS related, p1.jersey_home AS j1h, p1.jersey_away AS j1a FROM match_events e LEFT JOIN player_registrations p1 ON p1.id = e.registration_id LEFT JOIN identities i1 ON i1.id = p1.identity_id LEFT JOIN player_registrations p2 ON p2.id = e.related_registration_id LEFT JOIN identities i2 ON i2.id = p2.identity_id WHERE e.match_id = :m AND e.status = 'active' ORDER BY e.seq", ['m' => $matchId]) as $e) {
            $side = $e['team_id'] ? ((int)$e['team_id'] === (int)$m['home_team_id'] ? 'home' : 'away') : null;
            $events[] = [
                'id' => $e['public_id'], 'seq' => (int)$e['seq'], 'type' => $e['etype'], 'side' => $side, 'minute' => $e['minute_display'] !== null ? (int)$e['minute_display'] : null,
                'player' => $e['player'], 'related' => $e['related'], 'jersey' => $side ? ($m[$side . '_jersey_set'] === 'away' ? $e['j1a'] : $e['j1h']) : null,
            ];
        }
        $snap = [
            'id' => (int)$m['id'], 'pid' => $m['public_id'], 'no' => (int)$m['match_no'], 'stage' => $m['stage'], 'division' => $m['division'],
            'status' => $m['status'], 'version' => (int)$m['version'], 'scheduled_at' => $m['scheduled_at'],
            'home' => ['name' => $teams['home']['name'], 'logo' => $teams['home']['logo_path'], 'score' => (int)$m['home_score'], 'so' => $m['so_home'] !== null ? (int)$m['so_home'] : null],
            'away' => ['name' => $teams['away']['name'], 'logo' => $teams['away']['logo_path'], 'score' => (int)$m['away_score'], 'so' => $m['so_away'] !== null ? (int)$m['so_away'] : null],
            'clock' => ['seconds' => self::clockSeconds($m), 'running' => in_array($m['status'], ['first_half', 'second_half'], true) && !(int)$m['is_paused'], 'half' => (int)$m['half_duration_s'], 'period' => (int)$m['period'], 'server_ms' => now_ms()],
            'events' => $events, 'finalized' => in_array($m['status'], self::DONE, true),
        ];
        if ($includeLineups) {
            foreach (['home', 'away'] as $side) {
                $tid = $m[$side . '_team_id'];
                $snap[$side]['lineup'] = [];
                $snap[$side]['subs'] = [];
                if (!$tid) {
                    continue;
                }
                $l = self::currentLineup($matchId, (int)$tid);
                if (!$l || $l['status'] !== 'confirmed') {
                    continue;
                }
                $col = $jersey($side);
                $states = $db->all("SELECT s.state, s.started, s.is_goalkeeper, p.$col AS jersey, p.classification, p.publish_consent, i.full_name FROM match_player_states s JOIN player_registrations p ON p.id = s.registration_id JOIN identities i ON i.id = p.identity_id WHERE s.match_id = :m AND s.team_id = :t ORDER BY p.$col", ['m' => $matchId, 't' => $tid]);
                if (!$states) {
                    $states = $db->all("SELECT CASE WHEN lp.id IS NULL THEN 'on_bench' ELSE 'on_field' END AS state, CASE WHEN lp.id IS NULL THEN 0 ELSE 1 END AS started, CASE WHEN p.id = :gk THEN 1 ELSE 0 END AS is_goalkeeper, p.$col AS jersey, p.classification, p.publish_consent, i.full_name FROM player_registrations p JOIN identities i ON i.id = p.identity_id LEFT JOIN lineup_players lp ON lp.registration_id = p.id AND lp.lineup_id = :l WHERE p.team_id = :t AND p.status = 'approved' ORDER BY p.$col", ['gk' => $l['goalkeeper_registration_id'], 'l' => $l['id'], 't' => $tid]);
                }
                foreach ($states as $s) {
                    $row = ['n' => (int)$s['jersey'], 'name' => $s['full_name'], 'gk' => (bool)$s['is_goalkeeper'], 'import' => $s['classification'] === 'import', 'state' => $s['state']];
                    $s['started'] ? $snap[$side]['lineup'][] = $row : $snap[$side]['subs'][] = $row;
                }
            }
        }
        return $snap;
    }
}
