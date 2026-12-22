<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;

/**
 * ASF substitution engine.
 *  normal  : exactly N (default 2) opportunities per team per match; each may contain any number
 *            of valid replacements, committed atomically; half-time use consumes an opportunity.
 *  injury  : separate unlimited quota, reason mandatory, available after normal quota is exhausted.
 *  fill    : late arrivals (checked in after kick-off) filling original vacant starting places up
 *            to 11 without consuming a normal opportunity; never replaces a sent-off player.
 * No re-entry, no rolling substitutions, no replacement of a sent-off player.
 */
final class SubstitutionService
{
    /**
     * @param array<int,array{out:?int,in:int}> $pairs
     */
    public static function commit(int $matchId, int $teamId, string $kind, array $pairs, ?string $reason, ?string $clientOpId): int
    {
        if (!in_array($kind, ['normal', 'injury', 'fill'], true) || !$pairs) {
            throw new HttpException(400);
        }
        if ($kind === 'injury' && !$reason) {
            throw new RuleException('sub.injury_reason_required', [], 422);
        }
        $u = AuthService::require();
        $db = DB::connection();
        if ($clientOpId) {
            $existing = $db->val('SELECT id FROM substitution_opportunities WHERE client_op_id = :c', ['c' => $clientOpId]);
            if ($existing) {
                return (int)$existing; // idempotent retry
            }
        }
        $opId = $db->tx(function (DB $db) use ($matchId, $teamId, $kind, $pairs, $reason, $clientOpId, $u) {
            $m = $db->lockOne('SELECT * FROM matches WHERE id = :id', ['id' => $matchId]) ?? throw new HttpException(404);
            if (!in_array($m['status'], ['first_half', 'half_time', 'second_half'], true)) {
                throw new RuleException('match.not_active');
            }
            MatchService::teamSide($m, $teamId);
            $rules = RulesService::for((int)$m['edition_id'], (int)$m['category_id']);
            $states = [];
            foreach ($db->all('SELECT * FROM match_player_states WHERE match_id = :m AND team_id = :t', ['m' => $matchId, 't' => $teamId]) as $s) {
                $states[(int)$s['registration_id']] = $s;
            }
            if ($kind === 'normal') {
                $used = (int)$db->val("SELECT COUNT(*) FROM substitution_opportunities WHERE match_id = :m AND team_id = :t AND kind = 'normal' AND status = 'committed'", ['m' => $matchId, 't' => $teamId]);
                if ($used >= (int)$rules['normal_sub_opportunities']) {
                    throw new RuleException('sub.quota_exhausted', ['n' => $rules['normal_sub_opportunities']]);
                }
                $number = $used + 1;
            } else {
                $number = (int)$db->val('SELECT COUNT(*) FROM substitution_opportunities WHERE match_id = :m AND team_id = :t AND kind = :k AND status = \'committed\'', ['m' => $matchId, 't' => $teamId, 'k' => $kind]) + 1;
            }
            $outs = [];
            $ins = [];
            foreach ($pairs as $p) {
                $out = isset($p['out']) && $p['out'] !== null ? (int)$p['out'] : null;
                $in = (int)$p['in'];
                if (in_array($in, $ins, true) || ($out !== null && in_array($out, $outs, true)) || $in === $out) {
                    throw new RuleException('sub.duplicate_player', [], 422);
                }
                // Incoming player: must be on the bench (or an eligible late arrival), never re-entry.
                if (!isset($states[$in])) {
                    $reg = $db->one('SELECT * FROM player_registrations WHERE id = :r AND team_id = :t', ['r' => $in, 't' => $teamId]);
                    if (!$reg) {
                        throw new RuleException('sub.player_other_team', [], 422);
                    }
                    $a = MatchService::availability($m, $reg);
                    if (!$a['ok']) {
                        throw new RuleException($a['reason'], [], 422);
                    }
                    $db->insert('match_player_states', ['match_id' => $matchId, 'team_id' => $teamId, 'registration_id' => $in, 'state' => 'on_bench', 'started' => 0, 'is_goalkeeper' => 0, 'first_half_locked' => $a['first_half_locked'] ? 1 : 0]);
                    $states[$in] = ['state' => 'on_bench', 'first_half_locked' => $a['first_half_locked'] ? 1 : 0, 'registration_id' => $in];
                }
                $sIn = $states[$in];
                if ($sIn['state'] !== 'on_bench') {
                    throw new RuleException(in_array($sIn['state'], ['substituted_out', 'injured'], true) ? 'sub.no_reentry' : ($sIn['state'] === 'sent_off' ? 'sub.sent_off' : 'sub.in_not_on_bench'), [], 422);
                }
                if ((int)$sIn['first_half_locked'] && $m['status'] === 'first_half') {
                    throw new RuleException('sub.first_half_locked', [], 422);
                }
                if ($kind === 'fill') {
                    if ($out !== null) {
                        throw new RuleException('sub.fill_no_out', [], 422);
                    }
                    $arrived = $db->val('SELECT created_at FROM attendance WHERE registration_id = :r AND checkin_day = :d', ['r' => $in, 'd' => MatchService::matchDay($m)]);
                    if (!$arrived || ($m['kickoff_at'] && $arrived <= $m['kickoff_at'])) {
                        throw new RuleException('sub.fill_late_arrivals_only', [], 422);
                    }
                } else {
                    if ($out === null || !isset($states[$out])) {
                        throw new RuleException('sub.out_not_on_field', [], 422);
                    }
                    if ($states[$out]['state'] === 'sent_off') {
                        throw new RuleException('sub.cannot_replace_sent_off', [], 422);
                    }
                    if ($states[$out]['state'] !== 'on_field') {
                        throw new RuleException('sub.out_not_on_field', [], 422);
                    }
                }
                $outs[] = $out;
                $ins[] = $in;
            }
            $onField = MatchService::onFieldCount($db, $matchId, $teamId);
            if ($kind === 'fill') {
                $starters = (int)$db->val('SELECT COUNT(*) FROM match_player_states WHERE match_id = :m AND team_id = :t AND started = 1', ['m' => $matchId, 't' => $teamId]);
                $filled = (int)$db->val("SELECT COUNT(*) FROM substitution_items i JOIN substitution_opportunities o ON o.id = i.opportunity_id WHERE o.match_id = :m AND o.team_id = :t AND o.kind = 'fill' AND o.status = 'committed'", ['m' => $matchId, 't' => $teamId]);
                $vacancies = (int)$rules['lineup_max'] - $starters - $filled;
                if (count($ins) > $vacancies || $onField + count($ins) > (int)$rules['lineup_max']) {
                    throw new RuleException('sub.no_vacancy', [], 422);
                }
            }
            $period = $m['status'] === 'first_half' ? 1 : 2;
            $clock = $m['status'] === 'half_time' ? (int)$m['half_duration_s'] : MatchService::clockSeconds($m);
            $opId = $db->insert('substitution_opportunities', [
                'match_id' => $matchId, 'team_id' => $teamId, 'kind' => $kind, 'opportunity_no' => $number, 'status' => 'committed',
                'period' => $period, 'elapsed_s' => $clock, 'reason' => $reason ? mb_substr($reason, 0, 255) : null,
                'client_op_id' => $clientOpId, 'created_by' => $u['id'], 'created_at' => now_utc(),
            ]);
            foreach ($ins as $i => $in) {
                $out = $outs[$i];
                $db->insert('substitution_items', ['opportunity_id' => $opId, 'out_registration_id' => $out, 'in_registration_id' => $in, 'fills_vacancy' => $kind === 'fill' ? 1 : 0]);
                if ($out !== null) {
                    $db->run('UPDATE match_player_states SET state = :s WHERE match_id = :m AND registration_id = :r', ['s' => $kind === 'injury' ? 'injured' : 'substituted_out', 'm' => $matchId, 'r' => $out]);
                    $db->run('UPDATE match_participation SET out_period = :p, out_elapsed_s = :e WHERE match_id = :m AND registration_id = :r AND out_period IS NULL', ['p' => $period, 'e' => $clock, 'm' => $matchId, 'r' => $out]);
                }
                $db->run("UPDATE match_player_states SET state = 'on_field' WHERE match_id = :m AND registration_id = :r", ['m' => $matchId, 'r' => $in]);
                $db->insert('match_participation', ['match_id' => $matchId, 'registration_id' => $in, 'in_period' => $period, 'in_elapsed_s' => $clock]);
                MatchService::insertEvent($db, $m, $kind === 'injury' ? 'sub_injury' : ($kind === 'fill' ? 'sub_fill' : 'sub_normal'), $teamId, $in, $out, null, $reason, null, ['opportunity' => $opId]);
            }
            if (MatchService::onFieldCount($db, $matchId, $teamId) > (int)$rules['lineup_max']) {
                throw new RuleException('sub.too_many_on_field', [], 422);
            }
            $db->update('matches', ['version' => (int)$m['version'] + 1, 'updated_at' => now_utc()], 'id = :id', ['id' => $matchId]);
            return $opId;
        });
        AuditService::log('match.substitution', 'match', $matchId, ['reason' => $reason, 'after' => ['kind' => $kind, 'opportunity' => $opId, 'pairs' => count($pairs)]]);
        return $opId;
    }

    /** Correct a mistaken substitution (most recent for the team, no later events for incoming players). */
    public static function revert(int $opportunityId, string $reason): void
    {
        $db = DB::connection();
        $db->tx(function (DB $db) use ($opportunityId, $reason) {
            $op = $db->lockOne("SELECT * FROM substitution_opportunities WHERE id = :id AND status = 'committed'", ['id' => $opportunityId]) ?? throw new HttpException(404);
            $m = $db->lockOne('SELECT * FROM matches WHERE id = :id', ['id' => $op['match_id']]);
            if (!in_array($m['status'], ['first_half', 'half_time', 'second_half', 'interrupted'], true)) {
                throw new RuleException('match.not_active');
            }
            $later = (int)$db->val("SELECT COUNT(*) FROM substitution_opportunities WHERE match_id = :m AND team_id = :t AND status = 'committed' AND id > :id", ['m' => $op['match_id'], 't' => $op['team_id'], 'id' => $op['id']]);
            if ($later > 0) {
                throw new RuleException('sub.revert_latest_only');
            }
            $items = $db->all('SELECT * FROM substitution_items WHERE opportunity_id = :o', ['o' => $op['id']]);
            foreach ($items as $it) {
                $evAfter = (int)$db->val("SELECT COUNT(*) FROM match_events WHERE match_id = :m AND registration_id = :r AND status = 'active' AND etype NOT LIKE 'sub_%' AND created_at >= :c", ['m' => $op['match_id'], 'r' => $it['in_registration_id'], 'c' => $op['created_at']]);
                if ($evAfter > 0) {
                    throw new RuleException('sub.revert_has_events');
                }
            }
            foreach ($items as $it) {
                $db->run("UPDATE match_player_states SET state = 'on_bench' WHERE match_id = :m AND registration_id = :r", ['m' => $op['match_id'], 'r' => $it['in_registration_id']]);
                $db->run('DELETE FROM match_participation WHERE match_id = :m AND registration_id = :r AND in_period = :p AND in_elapsed_s = :e', ['m' => $op['match_id'], 'r' => $it['in_registration_id'], 'p' => $op['period'], 'e' => $op['elapsed_s']]);
                if ($it['out_registration_id']) {
                    $db->run("UPDATE match_player_states SET state = 'on_field' WHERE match_id = :m AND registration_id = :r", ['m' => $op['match_id'], 'r' => $it['out_registration_id']]);
                    $last = $db->one('SELECT id FROM match_participation WHERE match_id = :m AND registration_id = :r ORDER BY id DESC LIMIT 1', ['m' => $op['match_id'], 'r' => $it['out_registration_id']]);
                    if ($last) {
                        $db->update('match_participation', ['out_period' => null, 'out_elapsed_s' => null], 'id = :id', ['id' => $last['id']]);
                    }
                }
            }
            $db->run("UPDATE match_events SET status = 'voided', void_reason = :r, voided_at = :n WHERE match_id = :m AND etype LIKE 'sub_%' AND status = 'active' AND meta_json = :meta", ['r' => $reason, 'n' => now_utc(), 'm' => $op['match_id'], 'meta' => json_encode(['opportunity' => (int)$op['id']])]);
            $db->update('substitution_opportunities', ['status' => 'cancelled', 'reason' => mb_substr('REVERTED: ' . $reason, 0, 255)], 'id = :id', ['id' => $op['id']]);
            $db->update('matches', ['version' => (int)$m['version'] + 1, 'updated_at' => now_utc()], 'id = :id', ['id' => $m['id']]);
        });
        AuditService::log('match.substitution_reverted', 'substitution', $opportunityId, ['reason' => $reason]);
    }

    public static function quota(int $matchId, int $teamId): array
    {
        $db = DB::connection();
        $m = MatchService::find($matchId);
        $rules = RulesService::for((int)$m['edition_id'], (int)$m['category_id']);
        $used = (int)$db->val("SELECT COUNT(*) FROM substitution_opportunities WHERE match_id = :m AND team_id = :t AND kind = 'normal' AND status = 'committed'", ['m' => $matchId, 't' => $teamId]);
        $starters = (int)$db->val('SELECT COUNT(*) FROM match_player_states WHERE match_id = :m AND team_id = :t AND started = 1', ['m' => $matchId, 't' => $teamId]);
        $filled = (int)$db->val("SELECT COUNT(*) FROM substitution_items i JOIN substitution_opportunities o ON o.id = i.opportunity_id WHERE o.match_id = :m AND o.team_id = :t AND o.kind = 'fill' AND o.status = 'committed'", ['m' => $matchId, 't' => $teamId]);
        return ['normal_used' => $used, 'normal_max' => (int)$rules['normal_sub_opportunities'], 'normal_left' => max(0, (int)$rules['normal_sub_opportunities'] - $used), 'vacancies' => max(0, (int)$rules['lineup_max'] - $starters - $filled), 'on_field' => MatchService::onFieldCount($db, $matchId, $teamId)];
    }
}
