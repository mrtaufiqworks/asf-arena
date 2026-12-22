<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Player statistics computed from authoritative records (events, participation
 * intervals). Missing data is reported as unknown, never fabricated.
 */
final class StatsService
{
    /**
     * @param bool $finalizedOnly official (finalized/walkover) vs provisional (includes live)
     * @return array<int,array> keyed by registration id
     */
    public static function players(?int $categoryId, ?int $teamId = null, bool $finalizedOnly = true, ?int $identityId = null): array
    {
        $db = DB::connection();
        $statusFilter = $finalizedOnly ? "m.status IN ('finalized','walkover')" : "m.kickoff_at IS NOT NULL AND m.status NOT IN ('cancelled')";
        $where = [];
        $params = [];
        if ($categoryId) {
            $where[] = 'p.category_id = :c';
            $params['c'] = $categoryId;
        }
        if ($teamId) {
            $where[] = 'p.team_id = :t';
            $params['t'] = $teamId;
        }
        if ($identityId) {
            $where[] = 'p.identity_id = :i';
            $params['i'] = $identityId;
        }
        $w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $regs = $db->all("SELECT p.id, p.public_id, p.team_id, p.identity_id, p.classification, p.jersey_home, p.publish_consent, p.public_photo_path, p.edition_id, i.full_name, i.public_id AS identity_pid, t.name AS team_name, t.public_id AS team_pid FROM player_registrations p JOIN identities i ON i.id = p.identity_id JOIN teams t ON t.id = p.team_id $w", $params);
        $out = [];
        foreach ($regs as $r) {
            $out[(int)$r['id']] = $r + ['apps' => 0, 'starts' => 0, 'goals' => 0, 'assists' => 0, 'own_goals' => 0, 'yellow' => 0, 'red' => 0, 'minutes' => 0, 'minutes_complete' => true];
        }
        if (!$out) {
            return [];
        }
        [$ph, $ip] = DB::in(array_keys($out), 'r');
        foreach ($db->all("SELECT e.registration_id, e.related_registration_id, e.etype FROM match_events e JOIN matches m ON m.id = e.match_id WHERE e.status = 'active' AND $statusFilter AND (e.registration_id IN ($ph) OR e.related_registration_id IN ($ph))", $ip) as $e) {
            $rid = (int)$e['registration_id'];
            $rel = (int)$e['related_registration_id'];
            switch ($e['etype']) {
                case 'goal':
                case 'penalty_goal':
                    if (isset($out[$rid])) { $out[$rid]['goals']++; }
                    if ($rel && isset($out[$rel])) { $out[$rel]['assists']++; }
                    break;
                case 'own_goal':
                    if (isset($out[$rid])) { $out[$rid]['own_goals']++; }
                    break;
                case 'yellow':
                    if (isset($out[$rid])) { $out[$rid]['yellow']++; }
                    break;
                case 'second_yellow':
                    if (isset($out[$rid])) { $out[$rid]['yellow']++; $out[$rid]['red']++; }
                    break;
                case 'red':
                    if (isset($out[$rid])) { $out[$rid]['red']++; }
                    break;
            }
        }
        foreach ($db->all("SELECT s.registration_id, s.started, s.match_id FROM match_player_states s JOIN matches m ON m.id = s.match_id WHERE $statusFilter AND s.registration_id IN ($ph)", $ip) as $s) {
            if ((int)$s['started']) {
                $out[(int)$s['registration_id']]['starts']++;
            }
        }
        $halfByMatch = [];
        foreach ($db->all("SELECT mp.*, m.half_duration_s, m.status, m.period, m.period_elapsed_ms, m.period_started_ms, m.is_paused FROM match_participation mp JOIN matches m ON m.id = mp.match_id WHERE $statusFilter AND mp.registration_id IN ($ph) ORDER BY mp.match_id", $ip) as $p) {
            $rid = (int)$p['registration_id'];
            $key = $rid . ':' . $p['match_id'];
            if (!isset($halfByMatch[$key])) {
                $halfByMatch[$key] = true;
                $out[$rid]['apps']++;
            }
            if ($p['out_period'] === null) {
                if (in_array($p['status'], ['finalized', 'walkover'], true)) {
                    $out[$rid]['minutes_complete'] = false; // interval not closed (e.g. abandoned): flagged, not invented
                    continue;
                }
                $endS = MatchService::clockSeconds($p);
            } else {
                $endS = (int)$p['out_elapsed_s'];
            }
            $out[$rid]['minutes'] += max(0, intdiv($endS - (int)$p['in_elapsed_s'] + 30, 60));
        }
        return $out;
    }

    /** Golden Boot ranking: goals (incl. penalty goals in play), excludes own goals and shootouts. */
    public static function topScorers(int $categoryId, bool $finalizedOnly = false, int $limit = 20): array
    {
        $rows = array_filter(self::players($categoryId, null, $finalizedOnly), fn($r) => $r['goals'] > 0);
        usort($rows, fn($a, $b) => [$b['goals'], $b['assists'], $a['full_name']] <=> [$a['goals'], $a['assists'], $b['full_name']]);
        return array_slice(array_values($rows), 0, $limit);
    }

    /** Career statistics across editions for a public player profile. */
    public static function career(int $identityId): array
    {
        $db = DB::connection();
        $rows = [];
        foreach ($db->all("SELECT DISTINCT p.category_id, e.year FROM player_registrations p JOIN editions e ON e.id = p.edition_id WHERE p.identity_id = :i AND p.status IN ('approved','ineligible') ORDER BY e.year", ['i' => $identityId]) as $c) {
            foreach (self::players((int)$c['category_id'], null, true, $identityId) as $r) {
                $rows[] = $r + ['year' => $c['year']];
            }
        }
        return $rows;
    }

    /** Goalkeeper records to support the Admin's Golden Glove decision (no invented save stats). */
    public static function goalkeeperRecords(int $categoryId): array
    {
        $db = DB::connection();
        $rows = $db->all("SELECT s.registration_id, s.match_id, m.home_team_id, m.away_team_id, m.home_score, m.away_score, s.team_id, i.full_name, t.name AS team_name FROM match_player_states s JOIN matches m ON m.id = s.match_id JOIN player_registrations p ON p.id = s.registration_id JOIN identities i ON i.id = p.identity_id JOIN teams t ON t.id = s.team_id WHERE m.category_id = :c AND s.is_goalkeeper = 1 AND s.started = 1 AND m.status IN ('finalized','walkover')", ['c' => $categoryId]);
        $out = [];
        foreach ($rows as $r) {
            $rid = (int)$r['registration_id'];
            $conceded = (int)$r['team_id'] === (int)$r['home_team_id'] ? (int)$r['away_score'] : (int)$r['home_score'];
            $out[$rid] ??= ['registration_id' => $rid, 'name' => $r['full_name'], 'team' => $r['team_name'], 'starts' => 0, 'team_conceded' => 0];
            $out[$rid]['starts']++;
            $out[$rid]['team_conceded'] += $conceded;
        }
        usort($out, fn($a, $b) => [$b['starts'], $a['team_conceded']] <=> [$a['starts'], $b['team_conceded']]);
        return $out;
    }
}
