<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;

/**
 * Penalty shootout after a drawn knockout match (no extra time).
 * Initial kicks per stage (QF 3, SF 5, Final 5; third place configurable),
 * sudden death by default, decisive winner, no premature winner, no duplicates.
 * Shootout goals are stored separately and never count for the Golden Boot.
 */
final class ShootoutService
{
    public static function start(int $matchId, int $firstTeamId): int
    {
        $db = DB::connection();
        $id = $db->tx(function (DB $db) use ($matchId, $firstTeamId) {
            $m = $db->lockOne('SELECT * FROM matches WHERE id = :id', ['id' => $matchId]) ?? throw new HttpException(404);
            if ($m['status'] !== 'penalty_shootout') {
                throw new RuleException('shootout.not_in_shootout');
            }
            MatchService::teamSide($m, $firstTeamId);
            if ($db->val('SELECT 1 FROM penalty_shootouts WHERE match_id = :m', ['m' => $matchId])) {
                throw new RuleException('shootout.already_started');
            }
            $rules = RulesService::for((int)$m['edition_id'], (int)$m['category_id']);
            return $db->insert('penalty_shootouts', [
                'match_id' => $matchId, 'initial_kicks' => (int)($rules['shootout_kicks'][$m['stage']] ?? 5),
                'sudden_death' => $rules['shootout_sudden_death'] ? 1 : 0, 'first_team_id' => $firstTeamId, 'status' => 'in_progress', 'created_at' => now_utc(),
            ]);
        });
        AuditService::log('shootout.started', 'match', $matchId);
        return $id;
    }

    /** Eligible takers: match squad (incl. substitutes and substituted-out), excluding sent-off/suspended. */
    public static function eligibleTakers(int $matchId, int $teamId): array
    {
        return array_map('intval', array_column(DB::connection()->all("SELECT registration_id FROM match_player_states WHERE match_id = :m AND team_id = :t AND state <> 'sent_off'", ['m' => $matchId, 't' => $teamId]), 'registration_id'));
    }

    public static function kick(int $matchId, int $teamId, int $regId, bool $scored, ?string $clientOpId): array
    {
        $u = AuthService::require();
        $db = DB::connection();
        if ($clientOpId && ($prev = $db->one('SELECT * FROM penalty_kicks WHERE client_op_id = :c', ['c' => $clientOpId]))) {
            return ['kick' => $prev, 'state' => self::state($matchId)];
        }
        $db->tx(function (DB $db) use ($matchId, $teamId, $regId, $scored, $clientOpId, $u) {
            $m = $db->lockOne('SELECT * FROM matches WHERE id = :id', ['id' => $matchId]) ?? throw new HttpException(404);
            $so = $db->lockOne('SELECT * FROM penalty_shootouts WHERE match_id = :m', ['m' => $matchId]) ?? throw new RuleException('shootout.not_started');
            if ($so['status'] !== 'in_progress' || $m['status'] !== 'penalty_shootout') {
                throw new RuleException('shootout.decided');
            }
            $kicks = $db->all('SELECT * FROM penalty_kicks WHERE shootout_id = :s ORDER BY seq', ['s' => $so['id']]);
            $other = MatchService::opponent($m, (int)$so['first_team_id']);
            $expected = count($kicks) % 2 === 0 ? (int)$so['first_team_id'] : $other;
            if ($teamId !== $expected) {
                throw new RuleException('shootout.wrong_order', [], 422);
            }
            if (!in_array($regId, self::eligibleTakers($matchId, $teamId), true)) {
                throw new RuleException('shootout.taker_ineligible', [], 422);
            }
            $round = count(array_filter($kicks, fn($k) => (int)$k['team_id'] === $teamId)) + 1;
            $db->insert('penalty_kicks', [
                'shootout_id' => $so['id'], 'seq' => count($kicks) + 1, 'round_no' => $round, 'team_id' => $teamId,
                'registration_id' => $regId, 'scored' => $scored ? 1 : 0, 'client_op_id' => $clientOpId, 'created_by' => $u['id'], 'created_at' => now_utc(),
            ]);
            self::evaluate($db, $m, $so);
        });
        AuditService::log('shootout.kick', 'match', $matchId, ['after' => ['team' => $teamId, 'scored' => $scored]]);
        $state = self::state($matchId);
        if ($state['status'] === 'decided') {
            $m = MatchService::find($matchId);
            foreach (['home_team_id', 'away_team_id'] as $k) {
                NotificationService::notifyTeamCaptain((int)$m[$k], 'result_confirm', ['no' => (string)$m['match_no']], '/captain/matches/' . $matchId, 'so' . $matchId . $m['result_version']);
            }
        }
        return ['state' => $state];
    }

    /** Pure decision function (unit-tested): returns winner team id or null while undecided. */
    public static function decide(int $initial, bool $suddenDeath, int $aGoals, int $aKicks, int $bGoals, int $bKicks): ?string
    {
        if ($aKicks <= $initial && $bKicks <= $initial) {
            $aRem = $initial - $aKicks;
            $bRem = $initial - $bKicks;
            if ($aGoals > $bGoals + $bRem) {
                return 'a';
            }
            if ($bGoals > $aGoals + $aRem) {
                return 'b';
            }
            if ($aKicks < $initial || $bKicks < $initial) {
                return null;
            }
        }
        if ($aKicks === $bKicks && $aKicks >= $initial && $aGoals !== $bGoals) {
            return $aGoals > $bGoals ? 'a' : 'b';
        }
        if ($aKicks === $bKicks && $aKicks >= $initial && !$suddenDeath) {
            return 'admin';
        }
        return null;
    }

    private static function evaluate(DB $db, array $m, array $so): void
    {
        $kicks = $db->all('SELECT * FROM penalty_kicks WHERE shootout_id = :s', ['s' => $so['id']]);
        $a = (int)$so['first_team_id'];
        $b = MatchService::opponent($m, $a);
        $count = fn(int $t, bool $goals) => count(array_filter($kicks, fn($k) => (int)$k['team_id'] === $t && (!$goals || (int)$k['scored'])));
        $res = self::decide((int)$so['initial_kicks'], (bool)$so['sudden_death'], $count($a, true), $count($a, false), $count($b, true), $count($b, false));
        $homeIsA = (int)$m['home_team_id'] === $a;
        $soHome = $homeIsA ? $count($a, true) : $count($b, true);
        $soAway = $homeIsA ? $count($b, true) : $count($a, true);
        $changes = ['so_home' => $soHome, 'so_away' => $soAway, 'version' => (int)$m['version'] + 1, 'updated_at' => now_utc()];
        if ($res === 'a' || $res === 'b') {
            $winner = $res === 'a' ? $a : $b;
            $db->update('penalty_shootouts', ['status' => 'decided', 'winner_team_id' => $winner], 'id = :id', ['id' => $so['id']]);
            $changes['status'] = 'awaiting_result';
        }
        $db->update('matches', $changes, 'id = :id', ['id' => $m['id']]);
    }

    /** Correct the most recent kick (before the result is finalized). */
    public static function voidLastKick(int $matchId, string $reason): void
    {
        $db = DB::connection();
        $db->tx(function (DB $db) use ($matchId) {
            $m = $db->lockOne('SELECT * FROM matches WHERE id = :id', ['id' => $matchId]);
            if (!in_array($m['status'], ['penalty_shootout', 'awaiting_result', 'disputed'], true)) {
                throw new RuleException('match.finalized_locked');
            }
            $so = $db->lockOne('SELECT * FROM penalty_shootouts WHERE match_id = :m', ['m' => $matchId]) ?? throw new HttpException(404);
            $last = $db->one('SELECT id FROM penalty_kicks WHERE shootout_id = :s ORDER BY seq DESC LIMIT 1', ['s' => $so['id']]);
            if (!$last) {
                throw new HttpException(404);
            }
            $db->run('DELETE FROM penalty_kicks WHERE id = :id', ['id' => $last['id']]);
            $db->update('penalty_shootouts', ['status' => 'in_progress', 'winner_team_id' => null], 'id = :id', ['id' => $so['id']]);
            $db->update('matches', ['status' => 'penalty_shootout', 'version' => (int)$m['version'] + 1, 'updated_at' => now_utc()], 'id = :id', ['id' => $matchId]);
            $m = $db->one('SELECT * FROM matches WHERE id = :id', ['id' => $matchId]);
            $so = $db->one('SELECT * FROM penalty_shootouts WHERE id = :id', ['id' => $so['id']]);
            self::evaluate($db, $m, $so);
        });
        AuditService::log('shootout.kick_voided', 'match', $matchId, ['reason' => $reason]);
    }

    public static function state(int $matchId): array
    {
        $db = DB::connection();
        $so = $db->one('SELECT * FROM penalty_shootouts WHERE match_id = :m', ['m' => $matchId]);
        if (!$so) {
            return ['status' => 'not_started', 'kicks' => []];
        }
        $kicks = $db->all('SELECT k.seq, k.round_no, k.team_id, k.scored, p.jersey_home, p.jersey_away, i.full_name FROM penalty_kicks k JOIN player_registrations p ON p.id = k.registration_id JOIN identities i ON i.id = p.identity_id WHERE k.shootout_id = :s ORDER BY k.seq', ['s' => $so['id']]);
        return ['status' => $so['status'], 'first_team_id' => (int)$so['first_team_id'], 'initial' => (int)$so['initial_kicks'], 'winner_team_id' => $so['winner_team_id'] ? (int)$so['winner_team_id'] : null, 'kicks' => $kicks];
    }
}
