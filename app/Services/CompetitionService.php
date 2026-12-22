<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;

/**
 * Groups, round-robin fixtures, scheduling with overlap prevention, standings with
 * deterministic tie-breakers (Points → GD → GF → Head-to-Head (multi-team, re-applied)
 * → Fair Play → audited Drawing of Lots) and LEGEND/MASTER/AMATEUR knockout brackets.
 * Totals are derived from configuration, never hard-coded.
 */
final class CompetitionService
{
    // ---------------------------------------------------------------- groups

    public static function ensureGroups(int $categoryId): array
    {
        $db = DB::connection();
        $cat = EditionService::category($categoryId);
        $existing = $db->all('SELECT * FROM comp_groups WHERE category_id = :c ORDER BY sort_order', ['c' => $categoryId]);
        for ($i = count($existing); $i < (int)$cat['group_count']; $i++) {
            $db->insert('comp_groups', ['category_id' => $categoryId, 'code' => chr(65 + $i), 'sort_order' => $i]);
        }
        return $db->all('SELECT * FROM comp_groups WHERE category_id = :c ORDER BY sort_order', ['c' => $categoryId]);
    }

    private static function assertDrawEditable(int $categoryId): void
    {
        if (DB::connection()->val("SELECT 1 FROM matches WHERE category_id = :c AND stage = 'group' AND kickoff_at IS NOT NULL", ['c' => $categoryId])) {
            throw new RuleException('comp.group_stage_started');
        }
    }

    /** Automatic draw (cryptographically random shuffle), audited with the resulting order. */
    public static function autoDraw(int $categoryId): void
    {
        self::assertDrawEditable($categoryId);
        $db = DB::connection();
        $cat = EditionService::category($categoryId);
        $teams = array_map('intval', array_column($db->all("SELECT id FROM teams WHERE category_id = :c AND status = 'approved' ORDER BY id", ['c' => $categoryId]), 'id'));
        $capacity = (int)$cat['group_count'] * (int)$cat['teams_per_group'];
        if (count($teams) > $capacity) {
            throw new RuleException('comp.too_many_teams');
        }
        for ($i = count($teams) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$teams[$i], $teams[$j]] = [$teams[$j], $teams[$i]];
        }
        $groups = self::ensureGroups($categoryId);
        $db->tx(function (DB $db) use ($groups, $teams, $categoryId, $cat) {
            $db->run('DELETE FROM group_memberships WHERE group_id IN (SELECT id FROM comp_groups WHERE category_id = :c)', ['c' => $categoryId]);
            foreach ($teams as $i => $tid) {
                $g = $groups[$i % count($groups)];
                $db->insert('group_memberships', ['group_id' => $g['id'], 'team_id' => $tid, 'draw_order' => intdiv($i, count($groups)) + 1]);
            }
        });
        AuditService::log('comp.auto_draw', 'category', $categoryId, ['edition_id' => (int)$cat['edition_id'], 'after' => ['order' => $teams]]);
    }

    public static function assignTeam(int $categoryId, int $teamId, ?int $groupId): void
    {
        self::assertDrawEditable($categoryId);
        $db = DB::connection();
        $cat = EditionService::category($categoryId);
        $team = $db->one("SELECT * FROM teams WHERE id = :t AND category_id = :c AND status = 'approved'", ['t' => $teamId, 'c' => $categoryId]) ?? throw new HttpException(404);
        $db->tx(function (DB $db) use ($team, $groupId, $categoryId, $cat) {
            $db->run('DELETE FROM group_memberships WHERE team_id = :t', ['t' => $team['id']]);
            if ($groupId) {
                $g = $db->lockOne('SELECT * FROM comp_groups WHERE id = :g AND category_id = :c', ['g' => $groupId, 'c' => $categoryId]) ?? throw new HttpException(404);
                $n = (int)$db->val('SELECT COUNT(*) FROM group_memberships WHERE group_id = :g', ['g' => $groupId]);
                if ($n >= (int)$cat['teams_per_group']) {
                    throw new RuleException('comp.group_full');
                }
                $db->insert('group_memberships', ['group_id' => $groupId, 'team_id' => $team['id'], 'draw_order' => $n + 1]);
            }
        });
        AuditService::log('comp.assign_team', 'team', $team['public_id'], ['edition_id' => (int)$cat['edition_id'], 'after' => ['group_id' => $groupId]]);
    }

    public static function groupsWithTeams(int $categoryId): array
    {
        $db = DB::connection();
        $out = [];
        foreach ($db->all('SELECT * FROM comp_groups WHERE category_id = :c ORDER BY sort_order', ['c' => $categoryId]) as $g) {
            $g['teams'] = $db->all('SELECT t.id, t.public_id, t.name, t.logo_path FROM group_memberships gm JOIN teams t ON t.id = gm.team_id WHERE gm.group_id = :g ORDER BY gm.draw_order', ['g' => $g['id']]);
            $out[] = $g;
        }
        return $out;
    }

    // ---------------------------------------------------------------- fixtures

    /** Circle-method round-robin per group. Existing unplayed group fixtures are replaced. */
    public static function generateGroupFixtures(int $categoryId): int
    {
        $db = DB::connection();
        $cat = EditionService::category($categoryId);
        self::assertDrawEditable($categoryId);
        $rules = RulesService::for((int)$cat['edition_id'], $categoryId);
        $half = RulesService::durationMinutes($rules, 'group') * 60;
        $created = 0;
        $db->tx(function (DB $db) use ($categoryId, $cat, $half, &$created) {
            $db->run("DELETE FROM matches WHERE category_id = :c AND stage = 'group' AND kickoff_at IS NULL AND id NOT IN (SELECT match_id FROM lineups) AND id NOT IN (SELECT match_id FROM marshal_assignments)", ['c' => $categoryId]);
            $no = (int)$db->val('SELECT COALESCE(MAX(match_no),0) FROM matches WHERE category_id = :c', ['c' => $categoryId]);
            $rounds = [];
            foreach (self::groupsWithTeams($categoryId) as $g) {
                $ids = array_map(fn($t) => (int)$t['id'], $g['teams']);
                foreach (self::roundRobin($ids) as $r => $pairs) {
                    foreach ($pairs as $p) {
                        $rounds[$r][] = [$g['id'], $p[0], $p[1]];
                    }
                }
            }
            ksort($rounds);
            foreach ($rounds as $pairs) {
                foreach ($pairs as [$gid, $h, $a]) {
                    if ($db->val("SELECT 1 FROM matches WHERE category_id = :c AND stage = 'group' AND ((home_team_id = :h AND away_team_id = :a) OR (home_team_id = :a AND away_team_id = :h))", ['c' => $categoryId, 'h' => $h, 'a' => $a])) {
                        continue;
                    }
                    $db->insert('matches', [
                        'public_id' => ulid(), 'edition_id' => $cat['edition_id'], 'category_id' => $categoryId, 'stage' => 'group', 'group_id' => $gid,
                        'match_no' => ++$no, 'home_team_id' => $h, 'away_team_id' => $a, 'status' => 'scheduled', 'half_duration_s' => $half,
                        'created_at' => now_utc(), 'updated_at' => now_utc(),
                    ]);
                    $created++;
                }
            }
        });
        AuditService::log('comp.fixtures_generated', 'category', $categoryId, ['edition_id' => (int)$cat['edition_id'], 'after' => ['created' => $created]]);
        return $created;
    }

    /** @return array<int,array<int,array{0:int,1:int}>> rounds of pairs */
    public static function roundRobin(array $teams): array
    {
        if (count($teams) < 2) {
            return [];
        }
        if (count($teams) % 2) {
            $teams[] = 0; // bye
        }
        $n = count($teams);
        $rounds = [];
        for ($r = 0; $r < $n - 1; $r++) {
            for ($i = 0; $i < $n / 2; $i++) {
                $h = $teams[$i];
                $a = $teams[$n - 1 - $i];
                if ($h && $a) {
                    $rounds[$r][] = ($r % 2 === 0) ? [$h, $a] : [$a, $h];
                }
            }
            $last = array_pop($teams);
            array_splice($teams, 1, 0, [$last]);
        }
        return $rounds;
    }

    /** Knockout fixtures for each configured division with source placeholders. */
    public static function generateKnockout(int $categoryId): int
    {
        $db = DB::connection();
        $cat = EditionService::category($categoryId);
        $rules = RulesService::for((int)$cat['edition_id'], $categoryId);
        $created = 0;
        $db->tx(function (DB $db) use ($categoryId, $cat, $rules, &$created) {
            if ($db->val("SELECT 1 FROM matches WHERE category_id = :c AND stage <> 'group' AND kickoff_at IS NOT NULL", ['c' => $categoryId])) {
                throw new RuleException('comp.knockout_started');
            }
            $db->run("DELETE FROM matches WHERE category_id = :c AND stage <> 'group' AND id NOT IN (SELECT match_id FROM lineups) AND id NOT IN (SELECT match_id FROM marshal_assignments)", ['c' => $categoryId]);
            $no = (int)$db->val('SELECT COALESCE(MAX(match_no),0) FROM matches WHERE category_id = :c', ['c' => $categoryId]);
            foreach ($rules['knockout'] as $division => $cfg) {
                foreach ($cfg['pairings'] as $code => [$hs, $as]) {
                    $stage = match (true) { str_starts_with($code, 'QF') => 'qf', str_starts_with($code, 'SF') => 'sf', $code === 'THIRD' => 'third', default => 'final' };
                    if ($db->val('SELECT 1 FROM matches WHERE category_id = :c AND division = :d AND bracket_code = :b', ['c' => $categoryId, 'd' => $division, 'b' => $code])) {
                        continue;
                    }
                    $db->insert('matches', [
                        'public_id' => ulid(), 'edition_id' => $cat['edition_id'], 'category_id' => $categoryId, 'stage' => $stage, 'division' => $division,
                        'bracket_code' => $code, 'match_no' => ++$no, 'home_source' => $hs, 'away_source' => $as, 'status' => 'scheduled',
                        'half_duration_s' => RulesService::durationMinutes($rules, $stage) * 60, 'created_at' => now_utc(), 'updated_at' => now_utc(),
                    ]);
                    $created++;
                }
            }
        });
        AuditService::log('comp.knockout_generated', 'category', $categoryId, ['edition_id' => (int)$cat['edition_id'], 'after' => ['created' => $created]]);
        self::resolveBracket($categoryId);
        return $created;
    }

    public static function setPairing(int $matchId, string $homeSource, string $awaySource, string $reason): void
    {
        foreach ([$homeSource, $awaySource] as $s) {
            if (!preg_match('/^([A-H][1-8]|[WL]:(QF[1-8]|SF[1-4]))$/', $s)) {
                throw new RuleException('comp.bad_source', [], 422);
            }
        }
        $m = MatchService::find($matchId);
        if ($m['stage'] === 'group' || !in_array($m['status'], MatchService::PRE, true)) {
            throw new RuleException('match.not_pre');
        }
        DB::connection()->update('matches', ['home_source' => $homeSource, 'away_source' => $awaySource, 'home_team_id' => null, 'away_team_id' => null, 'updated_at' => now_utc(), 'version' => (int)$m['version'] + 1], 'id = :id', ['id' => $matchId]);
        AuditService::log('comp.pairing_changed', 'match', $matchId, ['reason' => $reason, 'after' => [$homeSource, $awaySource]]);
        self::resolveBracket((int)$m['category_id']);
    }

    // ---------------------------------------------------------------- scheduling

    public static function endTime(array $m, string $startUtc): string
    {
        $rules = RulesService::for((int)$m['edition_id'], (int)$m['category_id']);
        $mins = 2 * intdiv((int)$m['half_duration_s'], 60) + (int)$rules['halftime_max_minutes'];
        return gmdate('Y-m-d H:i:s', strtotime($startUtc . ' UTC') + $mins * 60);
    }

    /** @return string[] warnings (non-blocking). Throws on team/field overlap. */
    public static function schedule(int $matchId, ?int $fieldId, string $startUtc, string $reason = ''): array
    {
        $db = DB::connection();
        $m = MatchService::find($matchId);
        if (!in_array($m['status'], array_merge(MatchService::PRE, ['postponed']), true)) {
            throw new RuleException('match.not_pre');
        }
        $end = self::endTime($m, $startUtc);
        if ($fieldId) {
            $field = $db->one('SELECT f.* FROM fields f JOIN venues v ON v.id = f.venue_id WHERE f.id = :f AND v.edition_id = :e', ['f' => $fieldId, 'e' => $m['edition_id']]) ?? throw new HttpException(422);
            if ($db->val("SELECT 1 FROM matches WHERE field_id = :f AND id <> :id AND status NOT IN ('cancelled','postponed') AND scheduled_at < :end AND scheduled_end_at > :start", ['f' => $fieldId, 'id' => $matchId, 'end' => $end, 'start' => $startUtc])) {
                throw new RuleException('schedule.field_overlap', [], 409);
            }
        }
        foreach (array_filter([$m['home_team_id'], $m['away_team_id']]) as $tid) {
            if ($db->val("SELECT 1 FROM matches WHERE (home_team_id = :t OR away_team_id = :t) AND id <> :id AND status NOT IN ('cancelled','postponed') AND scheduled_at < :end AND scheduled_end_at > :start", ['t' => $tid, 'id' => $matchId, 'end' => $end, 'start' => $startUtc])) {
                throw new RuleException('schedule.team_overlap', [], 409);
            }
        }
        $warnings = [];
        foreach ($db->all('SELECT user_id FROM marshal_assignments WHERE match_id = :m', ['m' => $matchId]) as $a) {
            if ($db->val("SELECT 1 FROM marshal_assignments ma JOIN matches x ON x.id = ma.match_id WHERE ma.user_id = :u AND x.id <> :id AND x.scheduled_at < :end AND x.scheduled_end_at > :start", ['u' => $a['user_id'], 'id' => $matchId, 'end' => $end, 'start' => $startUtc])) {
                $warnings[] = 'schedule.marshal_overlap_warning';
            }
        }
        $changed = $m['scheduled_at'] !== null && ($m['scheduled_at'] !== $startUtc || (int)$m['field_id'] !== (int)$fieldId);
        $db->update('matches', ['field_id' => $fieldId, 'scheduled_at' => $startUtc, 'scheduled_end_at' => $end, 'status' => $m['status'] === 'postponed' ? 'scheduled' : $m['status'], 'version' => (int)$m['version'] + 1, 'updated_at' => now_utc()], 'id = :id', ['id' => $matchId]);
        AuditService::log('comp.scheduled', 'match', $matchId, ['edition_id' => (int)$m['edition_id'], 'reason' => $reason, 'before' => ['at' => $m['scheduled_at'], 'field' => $m['field_id']], 'after' => ['at' => $startUtc, 'field' => $fieldId]]);
        if ($changed) {
            foreach (array_filter([$m['home_team_id'], $m['away_team_id']]) as $tid) {
                NotificationService::notifyTeamCaptain((int)$tid, 'fixture_changed', ['no' => (string)$m['match_no']], '/captain/matches', 'fx' . $matchId . $startUtc . $fieldId);
            }
            foreach ($db->all('SELECT user_id FROM marshal_assignments WHERE match_id = :m', ['m' => $matchId]) as $a) {
                NotificationService::notify((int)$a['user_id'], 'schedule_changed', ['no' => (string)$m['match_no']], '/marshal', 'fxm' . $matchId . $startUtc . $a['user_id']);
            }
        }
        return array_values(array_unique($warnings));
    }

    /** Greedy automatic scheduling across fields; avoids team and field overlaps. */
    public static function autoSchedule(int $editionId, string $startUtc, array $fieldIds, int $slotMinutes, ?string $dayEndKl = null): int
    {
        $db = DB::connection();
        $matches = $db->all("SELECT * FROM matches WHERE edition_id = :e AND scheduled_at IS NULL AND status = 'scheduled' ORDER BY CASE stage WHEN 'group' THEN 0 WHEN 'qf' THEN 1 WHEN 'sf' THEN 2 WHEN 'third' THEN 3 ELSE 4 END, match_no", ['e' => $editionId]);
        if (!$fieldIds || !$matches) {
            return 0;
        }
        $t = strtotime($startUtc . ' UTC');
        $count = 0;
        $guard = 0;
        while ($matches && $guard++ < 500) {
            $busy = [];
            foreach ($fieldIds as $fid) {
                foreach ($matches as $i => $m) {
                    $teams = array_filter([$m['home_team_id'], $m['away_team_id']]);
                    if (array_intersect($teams, $busy)) {
                        continue;
                    }
                    try {
                        self::schedule((int)$m['id'], (int)$fid, gmdate('Y-m-d H:i:s', $t));
                        $busy = array_merge($busy, $teams);
                        unset($matches[$i]);
                        $count++;
                        break;
                    } catch (RuleException) {
                        continue;
                    }
                }
            }
            $t += $slotMinutes * 60;
        }
        return $count;
    }

    public static function assignMarshal(int $matchId, int $userId): void
    {
        $db = DB::connection();
        $u = $db->one("SELECT * FROM users WHERE id = :id AND role IN ('marshal','admin','super_admin') AND status = 'active'", ['id' => $userId]) ?? throw new HttpException(422);
        $m = MatchService::find($matchId);
        try {
            $db->insert('marshal_assignments', ['match_id' => $matchId, 'user_id' => $userId, 'assigned_by' => AuthService::require()['id'], 'created_at' => now_utc()]);
        } catch (\PDOException $e) {
            if (!DB::isUniqueViolation($e)) {
                throw $e;
            }
            return;
        }
        AuditService::log('match.marshal_assigned', 'match', $matchId, ['edition_id' => (int)$m['edition_id'], 'after' => ['user' => $u['public_id']]]);
        NotificationService::notify($userId, 'marshal_assigned', ['no' => (string)$m['match_no']], '/marshal', 'ma' . $matchId . $userId);
    }

    public static function unassignMarshal(int $matchId, int $userId): void
    {
        DB::connection()->run('DELETE FROM marshal_assignments WHERE match_id = :m AND user_id = :u', ['m' => $matchId, 'u' => $userId]);
        AuditService::log('match.marshal_unassigned', 'match', $matchId);
    }

    // ---------------------------------------------------------------- standings

    /** Official standings (finalized results only) — or provisional including live/awaiting matches. */
    public static function standings(int $groupId, bool $provisional = false): array
    {
        $db = DB::connection();
        $g = $db->one('SELECT g.*, c.edition_id FROM comp_groups g JOIN categories c ON c.id = g.category_id WHERE g.id = :g', ['g' => $groupId]) ?? throw new HttpException(404);
        $rules = RulesService::for((int)$g['edition_id'], (int)$g['category_id']);
        $teams = $db->all('SELECT t.id, t.public_id, t.name, t.logo_path FROM group_memberships gm JOIN teams t ON t.id = gm.team_id WHERE gm.group_id = :g ORDER BY gm.draw_order', ['g' => $groupId]);
        $statuses = $provisional ? "'finalized','walkover','awaiting_result','disputed','first_half','half_time','second_half','full_time','interrupted'" : "'finalized','walkover'";
        $matches = $db->all("SELECT * FROM matches WHERE group_id = :g AND stage = 'group' AND status IN ($statuses)", ['g' => $groupId]);
        $table = [];
        foreach ($teams as $t) {
            $table[(int)$t['id']] = ['team' => $t, 'p' => 0, 'w' => 0, 'd' => 0, 'l' => 0, 'gf' => 0, 'ga' => 0, 'gd' => 0, 'pts' => 0, 'ded' => 0, 'fp' => 0, 'tied' => false];
        }
        $pts = $rules['points'];
        foreach ($matches as $m) {
            [$h, $a] = [(int)$m['home_team_id'], (int)$m['away_team_id']];
            if (!isset($table[$h], $table[$a])) {
                continue;
            }
            $hs = (int)$m['home_score'];
            $as = (int)$m['away_score'];
            $table[$h]['p']++;
            $table[$a]['p']++;
            if ($m['result_type'] === 'both_absent') {
                $table[$h]['l']++;
                $table[$a]['l']++;
                continue;
            }
            $table[$h]['gf'] += $hs;
            $table[$h]['ga'] += $as;
            $table[$a]['gf'] += $as;
            $table[$a]['ga'] += $hs;
            if ($hs > $as) {
                $table[$h]['w']++; $table[$a]['l']++; $table[$h]['pts'] += $pts['win']; $table[$a]['pts'] += $pts['loss'];
            } elseif ($as > $hs) {
                $table[$a]['w']++; $table[$h]['l']++; $table[$a]['pts'] += $pts['win']; $table[$h]['pts'] += $pts['loss'];
            } else {
                $table[$h]['d']++; $table[$a]['d']++; $table[$h]['pts'] += $pts['draw']; $table[$a]['pts'] += $pts['draw'];
            }
        }
        $matchIds = array_map(fn($m) => (int)$m['id'], $matches);
        foreach ($table as $tid => &$row) {
            $row['gd'] = $row['gf'] - $row['ga'];
            $row['ded'] = (int)$db->val('SELECT COALESCE(SUM(points),0) FROM point_deductions WHERE team_id = :t AND category_id = :c AND voided_at IS NULL', ['t' => $tid, 'c' => $g['category_id']]);
            $row['pts'] -= $row['ded'];
            $row['fp'] = DisciplineService::fairPlayPoints($tid, $matchIds, $rules['fair_play_weights']);
        }
        unset($row);
        $ordered = self::rank(array_values($table), $matches, $groupId);
        $complete = !$provisional && (int)$db->val("SELECT COUNT(*) FROM matches WHERE group_id = :g AND stage = 'group' AND status NOT IN ('finalized','walkover','cancelled')", ['g' => $groupId]) === 0 && $matches;
        foreach ($ordered as $i => &$r) {
            $r['pos'] = $i + 1;
        }
        unset($r);
        return ['group' => $g, 'rows' => $ordered, 'complete' => (bool)$complete, 'unresolved_tie' => (bool)array_filter($ordered, fn($r) => $r['tied'])];
    }

    /** Deterministic ranking with tie-breakers. */
    public static function rank(array $rows, array $matches, int $groupId): array
    {
        usort($rows, fn($a, $b) => [$b['pts'], $b['gd'], $b['gf']] <=> [$a['pts'], $a['gd'], $a['gf']]);
        $out = [];
        foreach (self::chunks($rows, fn($r) => [$r['pts'], $r['gd'], $r['gf']]) as $chunk) {
            $out = array_merge($out, count($chunk) > 1 ? self::breakTie($chunk, $matches, $groupId) : $chunk);
        }
        return $out;
    }

    private static function chunks(array $sorted, callable $key): array
    {
        $chunks = [];
        $prev = null;
        foreach ($sorted as $r) {
            $k = $key($r);
            if ($prev !== null && $k === $prev) {
                $chunks[count($chunks) - 1][] = $r;
            } else {
                $chunks[] = [$r];
            }
            $prev = $k;
        }
        return $chunks;
    }

    private static function breakTie(array $tied, array $matches, int $groupId, int $depth = 0): array
    {
        $ids = array_map(fn($r) => (int)$r['team']['id'], $tied);
        // Head-to-head mini-league among the tied teams only.
        $h2h = array_fill_keys($ids, ['pts' => 0, 'gd' => 0, 'gf' => 0]);
        foreach ($matches as $m) {
            $h = (int)$m['home_team_id'];
            $a = (int)$m['away_team_id'];
            if (!in_array($h, $ids, true) || !in_array($a, $ids, true) || $m['result_type'] === 'both_absent') {
                continue;
            }
            $hs = (int)$m['home_score'];
            $as = (int)$m['away_score'];
            $h2h[$h]['gf'] += $hs; $h2h[$a]['gf'] += $as;
            $h2h[$h]['gd'] += $hs - $as; $h2h[$a]['gd'] += $as - $hs;
            $h2h[$h]['pts'] += $hs > $as ? 3 : ($hs === $as ? 1 : 0);
            $h2h[$a]['pts'] += $as > $hs ? 3 : ($hs === $as ? 1 : 0);
        }
        usort($tied, fn($x, $y) => [$h2h[(int)$y['team']['id']]['pts'], $h2h[(int)$y['team']['id']]['gd'], $h2h[(int)$y['team']['id']]['gf']] <=> [$h2h[(int)$x['team']['id']]['pts'], $h2h[(int)$x['team']['id']]['gd'], $h2h[(int)$x['team']['id']]['gf']]);
        $sub = self::chunks($tied, fn($r) => [$h2h[(int)$r['team']['id']]['pts'], $h2h[(int)$r['team']['id']]['gd'], $h2h[(int)$r['team']['id']]['gf']]);
        $out = [];
        foreach ($sub as $chunk) {
            if (count($chunk) === 1) {
                $out[] = $chunk[0];
                continue;
            }
            if (count($chunk) < count($tied) && $depth < 5) {
                // Re-apply head-to-head to the smaller still-tied subset.
                $out = array_merge($out, self::breakTie($chunk, $matches, $groupId, $depth + 1));
                continue;
            }
            // Fair play (fewer disciplinary points ranks higher).
            usort($chunk, fn($x, $y) => $x['fp'] <=> $y['fp']);
            foreach (self::chunks($chunk, fn($r) => $r['fp']) as $fpChunk) {
                if (count($fpChunk) === 1) {
                    $out[] = $fpChunk[0];
                    continue;
                }
                $out = array_merge($out, self::applyLots($fpChunk, $groupId));
            }
        }
        return $out;
    }

    private static function lotsKey(array $ids): string
    {
        sort($ids);
        return implode(',', $ids);
    }

    private static function applyLots(array $chunk, int $groupId): array
    {
        $ids = array_map(fn($r) => (int)$r['team']['id'], $chunk);
        $draw = DB::connection()->one('SELECT order_json FROM lots_draws WHERE group_id = :g AND team_ids_key = :k', ['g' => $groupId, 'k' => self::lotsKey($ids)]);
        if ($draw) {
            $order = json_decode($draw['order_json'], true);
            usort($chunk, fn($x, $y) => array_search((int)$x['team']['id'], $order, true) <=> array_search((int)$y['team']['id'], $order, true));
            return $chunk;
        }
        foreach ($chunk as &$r) {
            $r['tied'] = true;
        }
        unset($r);
        usort($chunk, fn($x, $y) => strcmp($x['team']['name'], $y['team']['name']));
        return $chunk;
    }

    /** Audited drawing of lots for a completely tied set of teams. */
    public static function drawLots(int $groupId, array $teamIds, string $reason): array
    {
        $order = array_values(array_map('intval', $teamIds));
        for ($i = count($order) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$order[$i], $order[$j]] = [$order[$j], $order[$i]];
        }
        DB::connection()->insert('lots_draws', ['group_id' => $groupId, 'team_ids_key' => self::lotsKey($order), 'order_json' => json_encode($order), 'reason' => $reason, 'created_by' => AuthService::require()['id'], 'created_at' => now_utc()]);
        AuditService::log('comp.lots_drawn', 'group', $groupId, ['reason' => $reason, 'after' => ['order' => $order]]);
        $g = DB::connection()->one('SELECT category_id FROM comp_groups WHERE id = :g', ['g' => $groupId]);
        self::resolveBracket((int)$g['category_id']);
        return $order;
    }

    public static function deductPoints(int $teamId, int $points, string $reason): void
    {
        $team = TeamService::find($teamId);
        DB::connection()->insert('point_deductions', ['category_id' => $team['category_id'], 'team_id' => $teamId, 'points' => $points, 'reason' => $reason, 'created_by' => AuthService::require()['id'], 'created_at' => now_utc()]);
        DB::connection()->insert('sanctions', ['edition_id' => $team['edition_id'], 'target_type' => 'team', 'target_id' => $teamId, 'stype' => 'point_deduction', 'reason' => $reason, 'created_by' => AuthService::require()['id'], 'created_at' => now_utc()]);
        AuditService::log('comp.points_deducted', 'team', $team['public_id'], ['edition_id' => (int)$team['edition_id'], 'reason' => $reason, 'after' => ['points' => $points]]);
        self::resolveBracket((int)$team['category_id']);
    }

    // ---------------------------------------------------------------- bracket resolution

    /** Resolve a source code to a team id (or null while unresolved). */
    public static function resolveSource(int $categoryId, ?string $division, string $src, array &$cache): ?int
    {
        $db = DB::connection();
        if (preg_match('/^([A-H])(\d)$/', $src, $m)) {
            if (!isset($cache['g' . $m[1]])) {
                $g = $db->one('SELECT id FROM comp_groups WHERE category_id = :c AND code = :code', ['c' => $categoryId, 'code' => $m[1]]);
                $cache['g' . $m[1]] = $g ? self::standings((int)$g['id']) : null;
            }
            $st = $cache['g' . $m[1]];
            if (!$st || !$st['complete']) {
                return null;
            }
            $row = $st['rows'][(int)$m[2] - 1] ?? null;
            return ($row && !$row['tied']) ? (int)$row['team']['id'] : null;
        }
        if (preg_match('/^([WL]):(\w+)$/', $src, $m)) {
            $x = $db->one("SELECT winner_team_id, loser_team_id, status FROM matches WHERE category_id = :c AND division = :d AND bracket_code = :b", ['c' => $categoryId, 'd' => $division, 'b' => $m[2]]);
            if (!$x || !in_array($x['status'], MatchService::DONE, true)) {
                return null;
            }
            return $m[1] === 'W' ? ($x['winner_team_id'] ? (int)$x['winner_team_id'] : null) : ($x['loser_team_id'] ? (int)$x['loser_team_id'] : null);
        }
        return null;
    }

    /** Fill knockout placeholders for matches not yet started; never alters started matches. */
    public static function resolveBracket(int $categoryId): void
    {
        $db = DB::connection();
        $cache = [];
        foreach ($db->all("SELECT * FROM matches WHERE category_id = :c AND stage <> 'group' ORDER BY match_no", ['c' => $categoryId]) as $m) {
            if (!in_array($m['status'], ['scheduled', 'preparation'], true) || $db->val('SELECT 1 FROM lineups WHERE match_id = :m', ['m' => $m['id']])) {
                continue;
            }
            $h = $m['home_source'] ? self::resolveSource($categoryId, $m['division'], $m['home_source'], $cache) : null;
            $a = $m['away_source'] ? self::resolveSource($categoryId, $m['division'], $m['away_source'], $cache) : null;
            if ($h !== ($m['home_team_id'] ? (int)$m['home_team_id'] : null) || $a !== ($m['away_team_id'] ? (int)$m['away_team_id'] : null)) {
                $db->update('matches', ['home_team_id' => $h, 'away_team_id' => $a, 'version' => (int)$m['version'] + 1, 'updated_at' => now_utc()], 'id = :id', ['id' => $m['id']]);
                foreach (array_filter([$h, $a]) as $tid) {
                    NotificationService::notifyTeamCaptain($tid, 'knockout_qualified', ['no' => (string)$m['match_no']], '/captain/matches', 'ko' . $m['id'] . $tid);
                }
            }
        }
    }

    /** Prevent silent corruption: a changed winner/loser must not contradict a started downstream match. */
    public static function guardDownstream(DB $db, array $m, ?int $winner, ?int $loser): void
    {
        if ($m['stage'] === 'group' || !$m['bracket_code']) {
            return;
        }
        foreach ($db->all('SELECT * FROM matches WHERE category_id = :c AND division = :d AND (home_source IN (:w, :l) OR away_source IN (:w, :l))', ['c' => $m['category_id'], 'd' => $m['division'], 'w' => 'W:' . $m['bracket_code'], 'l' => 'L:' . $m['bracket_code']]) as $d) {
            $started = !in_array($d['status'], ['scheduled', 'preparation'], true) || $db->val('SELECT 1 FROM lineups WHERE match_id = :m', ['m' => $d['id']]);
            if (!$started) {
                continue;
            }
            foreach (['home', 'away'] as $side) {
                $src = $d[$side . '_source'];
                $expected = $src === 'W:' . $m['bracket_code'] ? $winner : ($src === 'L:' . $m['bracket_code'] ? $loser : null);
                if (in_array($src, ['W:' . $m['bracket_code'], 'L:' . $m['bracket_code']], true) && (int)$d[$side . '_team_id'] !== (int)$expected) {
                    throw new RuleException('match.downstream_played', ['no' => $d['match_no']]);
                }
            }
        }
    }

    /** For a group result change: knockout matches already started must keep their qualified teams. */
    public static function assertGroupDependantsConsistent(int $categoryId): void
    {
        $db = DB::connection();
        $cache = [];
        foreach ($db->all("SELECT * FROM matches WHERE category_id = :c AND stage <> 'group' AND status NOT IN ('scheduled','preparation')", ['c' => $categoryId]) as $d) {
            foreach (['home', 'away'] as $side) {
                $src = (string)$d[$side . '_source'];
                if (preg_match('/^[A-H]\d$/', $src)) {
                    $now = self::resolveSource($categoryId, $d['division'], $src, $cache);
                    if ($now !== null && $now !== (int)$d[$side . '_team_id']) {
                        throw new RuleException('match.downstream_played', ['no' => $d['match_no']]);
                    }
                }
            }
        }
    }

    /** Bracket for public display (placeholders shown before Group Stage completes). */
    public static function bracket(int $categoryId): array
    {
        $db = DB::connection();
        $rows = $db->all("SELECT m.*, th.name AS home_name, ta.name AS away_name, th.logo_path AS home_logo, ta.logo_path AS away_logo FROM matches m LEFT JOIN teams th ON th.id = m.home_team_id LEFT JOIN teams ta ON ta.id = m.away_team_id WHERE m.category_id = :c AND m.stage <> 'group' ORDER BY m.match_no", ['c' => $categoryId]);
        $out = [];
        foreach ($rows as $r) {
            $out[$r['division']][$r['stage']][] = $r;
        }
        return $out;
    }
}
