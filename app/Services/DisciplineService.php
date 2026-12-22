<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;

/**
 * Automatic suspension engine (ASF rules). Deterministic rebuild per category
 * from the card history so any authorized event correction recalculates outcomes.
 *
 *  - yellow in two consecutive TEAM matches  -> first half of the next match
 *    (consecutive by team match order; a team match without a qualifying yellow breaks the run,
 *     including when the player did not take part); accumulation resets after the sanction.
 *  - red from two yellows in one match       -> next 1 match
 *  - direct red                              -> next 2 matches (yellow earlier in same match not counted)
 *  - overlapping triggers from the same match: only the heaviest applies
 *  - served only by genuinely played team matches (walkovers do not count, configurable)
 *  - carries from Group Stage to Knockout; never to a new edition (rebuild is per category/edition)
 *  - appeals do not suspend punishment; an upheld appeal marks the suspension 'overturned'
 */
final class DisciplineService
{
    public static function playedSql(bool $walkoversCount): string
    {
        $base = "m.kickoff_at IS NOT NULL AND m.status NOT IN ('cancelled','scheduled','preparation','awaiting_lineup','ready')";
        return $walkoversCount ? "($base OR m.status = 'walkover')" : $base . " AND (m.result_type IS NULL OR m.result_type NOT IN ('walkover','both_absent'))";
    }

    public static function rebuildCategory(int $categoryId): void
    {
        $db = DB::connection();
        $cat = $db->one('SELECT * FROM categories WHERE id = :id', ['id' => $categoryId]);
        if (!$cat) {
            return;
        }
        $rules = RulesService::for((int)$cat['edition_id'], $categoryId);
        $sRules = $rules['suspension'];
        $played = self::playedSql((bool)$rules['walkovers_count_for_discipline']);
        $matches = $db->all("SELECT m.id, m.home_team_id, m.away_team_id, m.kickoff_at, m.scheduled_at, m.match_no FROM matches m WHERE m.category_id = :c AND $played ORDER BY COALESCE(m.kickoff_at, m.scheduled_at), m.match_no", ['c' => $categoryId]);
        $teamMatches = [];
        foreach ($matches as $m) {
            foreach (['home_team_id', 'away_team_id'] as $k) {
                if ($m[$k]) {
                    $teamMatches[(int)$m[$k]][] = $m;
                }
            }
        }
        // Cards per registration per match (active events only).
        $cards = [];
        foreach ($db->all("SELECT e.match_id, e.registration_id, e.etype FROM match_events e JOIN matches m ON m.id = e.match_id WHERE m.category_id = :c AND e.status = 'active' AND e.etype IN ('yellow','second_yellow','red') AND $played", ['c' => $categoryId]) as $e) {
            $cards[(int)$e['registration_id']][(int)$e['match_id']][] = $e['etype'];
        }
        $regs = $db->all("SELECT id, team_id, edition_id, category_id, public_id FROM player_registrations WHERE category_id = :c", ['c' => $categoryId]);
        $adminSusp = $db->all("SELECT * FROM suspensions WHERE category_id = :c AND source = 'admin' AND status IN ('active','served')", ['c' => $categoryId]);
        $adminByReg = [];
        foreach ($adminSusp as $s) {
            $adminByReg[(int)$s['registration_id']][] = $s;
        }
        $desired = [];
        $service = [];
        $db->tx(function (DB $db) use ($regs, $teamMatches, $cards, $adminByReg, $sRules, $categoryId, &$desired, &$service) {
            foreach ($regs as $reg) {
                $rid = (int)$reg['id'];
                $tms = $teamMatches[(int)$reg['team_id']] ?? [];
                if (!isset($cards[$rid]) && !isset($adminByReg[$rid])) {
                    continue;
                }
                $queue = [];
                $pendingYellow = false;
                $overturned = array_column($db->all("SELECT auto_key FROM suspensions WHERE registration_id = :r AND status = 'overturned' AND auto_key IS NOT NULL", ['r' => $rid]), 'auto_key');
                $admins = $adminByReg[$rid] ?? [];
                foreach ($tms as $i => $m) {
                    // Admin suspensions join the queue for matches kicking off after their creation.
                    foreach ($admins as $k => $a) {
                        if (($m['kickoff_at'] ?? $m['scheduled_at']) > $a['created_at']) {
                            $queue[] = ['key' => 'admin:' . $a['id'], 'admin_id' => (int)$a['id'], 'type' => $a['stype'], 'remaining' => (int)$a['matches_total'], 'served' => []];
                            unset($admins[$k]);
                        }
                    }
                    // Serve the head of the queue with this genuine team match.
                    if ($queue) {
                        $queue[0]['served'][] = (int)$m['id'];
                        $queue[0]['remaining']--;
                        if ($queue[0]['remaining'] <= 0) {
                            $done = array_shift($queue);
                            self::collect($done, $desired, $service);
                        }
                    }
                    $c = $cards[$rid][(int)$m['id']] ?? [];
                    $new = null;
                    if (in_array('red', $c, true)) {
                        $new = ['type' => 'matches', 'n' => (int)$sRules['direct_red_matches'], 'src' => 'direct_red'];
                        $pendingYellow = false;
                    } elseif (in_array('second_yellow', $c, true)) {
                        $new = ['type' => 'matches', 'n' => (int)$sRules['second_yellow_matches'], 'src' => 'second_yellow'];
                        $pendingYellow = false;
                    } elseif (in_array('yellow', $c, true)) {
                        if ($pendingYellow) {
                            $new = ['type' => 'first_half', 'n' => 1, 'src' => 'yellow_accum'];
                            $pendingYellow = false;
                        } else {
                            $pendingYellow = true;
                        }
                    } else {
                        $pendingYellow = false;
                    }
                    if ($new) {
                        $key = 'r' . $rid . '|m' . $m['id'] . '|' . $new['src'];
                        if (!in_array($key, $overturned, true)) {
                            $queue[] = ['key' => $key, 'type' => $new['type'], 'total' => $new['n'], 'remaining' => $new['n'], 'served' => [], 'src' => $new['src'], 'match' => (int)$m['id'], 'reg' => $reg];
                        }
                    }
                }
                foreach ($queue as $q) {
                    self::collect($q, $desired, $service);
                }
            }
            // Persist automatic suspensions.
            $existing = [];
            foreach ($db->all("SELECT * FROM suspensions WHERE category_id = :c AND source <> 'admin'", ['c' => $categoryId]) as $s) {
                $existing[$s['auto_key']] = $s;
            }
            foreach ($desired as $key => $d) {
                if (isset($d['admin_id'])) {
                    $sid = $d['admin_id'];
                    $db->update('suspensions', ['matches_served' => count($d['served']), 'status' => $d['remaining'] <= 0 ? 'served' : 'active'], 'id = :id', ['id' => $sid]);
                } elseif (isset($existing[$key])) {
                    $sid = (int)$existing[$key]['id'];
                    $status = $existing[$key]['status'] === 'overturned' ? 'overturned' : ($d['remaining'] <= 0 ? 'served' : 'active');
                    $db->update('suspensions', ['matches_total' => $d['total'], 'matches_served' => count($d['served']), 'status' => $status], 'id = :id', ['id' => $sid]);
                    unset($existing[$key]);
                } else {
                    $reg = $d['reg'];
                    $sid = $db->insert('suspensions', [
                        'edition_id' => $reg['edition_id'], 'category_id' => $reg['category_id'], 'team_id' => $reg['team_id'], 'registration_id' => $reg['id'],
                        'stype' => $d['type'], 'matches_total' => $d['total'], 'matches_served' => count($d['served']), 'source' => $d['src'],
                        'source_match_id' => $d['match'], 'auto_key' => $key, 'status' => $d['remaining'] <= 0 ? 'served' : 'active', 'created_at' => now_utc(),
                    ]);
                    $desired[$key]['new_id'] = $sid;
                }
                $db->run('DELETE FROM suspension_service WHERE suspension_id = :s', ['s' => $sid]);
                foreach ($d['served'] as $mid) {
                    $db->insert('suspension_service', ['suspension_id' => $sid, 'match_id' => $mid]);
                }
            }
            foreach ($existing as $key => $s) {
                if (!in_array($s['status'], ['overturned', 'recalculated'], true)) {
                    $db->update('suspensions', ['status' => 'recalculated', 'reason' => t('susp.removed_correction')], 'id = :id', ['id' => $s['id']]);
                    $db->run('DELETE FROM suspension_service WHERE suspension_id = :s', ['s' => $s['id']]);
                }
            }
        });
        foreach ($desired as $key => $d) {
            if (!empty($d['new_id'])) {
                NotificationService::notifyTeamCaptain((int)$d['reg']['team_id'], 'player_suspended', ['type' => t('susp.' . $d['type']), 'n' => $d['total']], '/captain/discipline', 'susp' . $key);
            }
        }
    }

    private static function collect(array $q, array &$desired, array &$service): void
    {
        if (isset($q['admin_id'])) {
            $desired['admin:' . $q['admin_id']] = $q;
            return;
        }
        $desired[$q['key']] = $q;
    }

    /** 'full' | 'first_half' | null — sanction applying to this player for this match. */
    public static function pendingSuspension(int $regId, int $matchId): ?string
    {
        $db = DB::connection();
        $served = $db->one('SELECT s.stype FROM suspension_service ss JOIN suspensions s ON s.id = ss.suspension_id WHERE ss.match_id = :m AND s.registration_id = :r AND s.status IN (\'active\',\'served\') LIMIT 1', ['m' => $matchId, 'r' => $regId]);
        if ($served) {
            return $served['stype'] === 'first_half' ? 'first_half' : 'full';
        }
        $m = $db->one('SELECT kickoff_at, status FROM matches WHERE id = :id', ['id' => $matchId]);
        $s = $db->one("SELECT stype FROM suspensions WHERE registration_id = :r AND status = 'active' AND matches_served < matches_total ORDER BY created_at, id LIMIT 1", ['r' => $regId]);
        if (!$s) {
            return null;
        }
        return $s['stype'] === 'first_half' ? 'first_half' : 'full';
    }

    /** Additional sanction for serious misconduct (Admin). */
    public static function adminSuspend(int $regId, int $matches, string $reason, ?int $incidentId = null): int
    {
        $admin = AuthService::require();
        if ($matches < 1 || $matches > 50) {
            throw new RuleException('val.between', [], 422);
        }
        $db = DB::connection();
        $reg = PlayerService::find($regId);
        $id = $db->insert('suspensions', [
            'edition_id' => $reg['edition_id'], 'category_id' => $reg['category_id'], 'team_id' => $reg['team_id'], 'registration_id' => $regId,
            'stype' => 'matches', 'matches_total' => $matches, 'matches_served' => 0, 'source' => 'admin', 'status' => 'active',
            'reason' => $reason, 'created_by' => $admin['id'], 'created_at' => now_utc(),
        ]);
        $db->insert('sanctions', ['edition_id' => $reg['edition_id'], 'target_type' => 'player', 'target_id' => $regId, 'stype' => 'suspension', 'ref_id' => $id, 'reason' => $reason, 'incident_id' => $incidentId, 'created_by' => $admin['id'], 'created_at' => now_utc()]);
        AuditService::log('discipline.admin_suspension', 'player_registration', $reg['public_id'], ['edition_id' => (int)$reg['edition_id'], 'reason' => $reason, 'after' => ['matches' => $matches]]);
        self::rebuildCategory((int)$reg['category_id']);
        NotificationService::notifyTeamCaptain((int)$reg['team_id'], 'player_suspended', ['type' => t('susp.matches'), 'n' => $matches], '/captain/discipline', 'adm' . $id);
        return $id;
    }

    public static function overturn(int $suspensionId, string $reason): void
    {
        $db = DB::connection();
        $s = $db->one('SELECT * FROM suspensions WHERE id = :id', ['id' => $suspensionId]) ?? throw new HttpException(404);
        $db->update('suspensions', ['status' => 'overturned', 'reason' => mb_substr($reason, 0, 255)], 'id = :id', ['id' => $suspensionId]);
        AuditService::log('discipline.suspension_overturned', 'suspension', $suspensionId, ['edition_id' => (int)$s['edition_id'], 'reason' => $reason]);
        self::rebuildCategory((int)$s['category_id']);
    }

    /** Time-limited blacklist (may span editions until expiry). */
    public static function blacklist(?int $identityId, ?int $schoolId, string $reason, string $endsAtUtc): int
    {
        $admin = AuthService::require();
        if (!$identityId && !$schoolId) {
            throw new HttpException(400);
        }
        if ($endsAtUtc <= now_utc()) {
            throw new RuleException('val.datetime', [], 422);
        }
        $id = DB::connection()->insert('blacklists', [
            'target_type' => $identityId ? 'player' : 'school', 'identity_id' => $identityId, 'school_id' => $schoolId,
            'reason' => $reason, 'starts_at' => now_utc(), 'ends_at' => $endsAtUtc, 'created_by' => $admin['id'], 'created_at' => now_utc(),
        ]);
        AuditService::log('discipline.blacklist', 'blacklist', $id, ['reason' => $reason, 'after' => ['ends_at' => $endsAtUtc]]);
        if ($identityId) {
            foreach (DB::connection()->all("SELECT id FROM player_registrations WHERE identity_id = :i AND status NOT IN ('removed','withdrawn')", ['i' => $identityId]) as $r) {
                EligibilityService::refresh((int)$r['id']);
            }
        }
        return $id;
    }

    public static function revokeBlacklist(int $id, string $reason): void
    {
        DB::connection()->update('blacklists', ['revoked_at' => now_utc()], 'id = :id', ['id' => $id]);
        AuditService::log('discipline.blacklist_revoked', 'blacklist', $id, ['reason' => $reason]);
    }

    /** Card history (team-scoped for Captains). */
    public static function teamDiscipline(int $teamId): array
    {
        $db = DB::connection();
        return [
            'cards' => $db->all("SELECT e.etype, e.minute_display, m.match_no, p.jersey_home, i.full_name, e.created_at FROM match_events e JOIN matches m ON m.id = e.match_id JOIN player_registrations p ON p.id = e.registration_id JOIN identities i ON i.id = p.identity_id WHERE p.team_id = :t AND e.status = 'active' AND e.etype IN ('yellow','second_yellow','red') ORDER BY e.id DESC", ['t' => $teamId]),
            'suspensions' => $db->all("SELECT s.*, p.jersey_home, i.full_name FROM suspensions s JOIN player_registrations p ON p.id = s.registration_id JOIN identities i ON i.id = p.identity_id WHERE s.team_id = :t AND s.status IN ('active','served','overturned') ORDER BY s.id DESC", ['t' => $teamId]),
        ];
    }

    /** Fair play points: lower is better. Weights configurable per edition. */
    public static function fairPlayPoints(int $teamId, array $matchIds, array $weights): int
    {
        if (!$matchIds) {
            return 0;
        }
        [$ph, $params] = DB::in($matchIds, 'm');
        $rows = DB::connection()->all("SELECT match_id, registration_id, etype FROM match_events WHERE team_id = :t AND status = 'active' AND etype IN ('yellow','second_yellow','red') AND match_id IN ($ph)", array_merge(['t' => $teamId], $params));
        $per = [];
        foreach ($rows as $r) {
            $per[$r['match_id'] . ':' . $r['registration_id']][] = $r['etype'];
        }
        $pts = 0;
        foreach ($per as $c) {
            $hasRed = in_array('red', $c, true);
            $hasY = in_array('yellow', $c, true);
            $pts += match (true) {
                $hasRed && $hasY => (int)$weights['yellow_then_direct_red'],
                $hasRed => (int)$weights['direct_red'],
                in_array('second_yellow', $c, true) => (int)$weights['second_yellow'],
                $hasY => (int)$weights['yellow'],
                default => 0,
            };
        }
        return $pts;
    }
}
