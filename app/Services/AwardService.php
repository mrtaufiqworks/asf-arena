<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;

/**
 * Awards (per age category; individual awards are not split by division):
 *  team: Champion / Runner-up / Third Place for LEGEND, MASTER, AMATEUR (automatic from finals)
 *  individual: Golden Boot (automatic; tie at top -> Admin decides), Golden Glove (Admin, from records),
 *              MVP (Admin), Fair Play (automatic from disciplinary records; Admin reviews and publishes).
 * No Man of the Match / Best Defender / Midfielder / Forward / Captain / Team of the Tournament.
 */
final class AwardService
{
    public const TEAM_TYPES = ['champion', 'runner_up', 'third_place'];
    public const INDIVIDUAL = ['golden_boot', 'golden_glove', 'mvp', 'fair_play'];

    /** Recompute automatic awards as drafts (never overwrites a published award). */
    public static function compute(int $categoryId): array
    {
        $db = DB::connection();
        $cat = EditionService::category($categoryId);
        $rules = RulesService::for((int)$cat['edition_id'], $categoryId);
        $notes = [];
        foreach (array_keys($rules['knockout']) as $div) {
            $final = $db->one("SELECT * FROM matches WHERE category_id = :c AND division = :d AND bracket_code = 'FINAL' AND status IN ('finalized','walkover')", ['c' => $categoryId, 'd' => $div]);
            $third = $db->one("SELECT * FROM matches WHERE category_id = :c AND division = :d AND bracket_code = 'THIRD' AND status IN ('finalized','walkover')", ['c' => $categoryId, 'd' => $div]);
            if ($final) {
                self::upsert($cat, 'champion', $div, (int)$final['winner_team_id'], null, null, 'auto');
                self::upsert($cat, 'runner_up', $div, (int)$final['loser_team_id'], null, null, 'auto');
            }
            if ($third) {
                self::upsert($cat, 'third_place', $div, (int)$third['winner_team_id'], null, null, 'auto');
            }
        }
        $scorers = StatsService::topScorers($categoryId, true, 5);
        if ($scorers) {
            $top = $scorers[0]['goals'];
            $tied = array_filter($scorers, fn($s) => $s['goals'] === $top);
            if (count($tied) === 1) {
                self::upsert($cat, 'golden_boot', null, null, (int)$scorers[0]['id'], $top . ' goals', 'auto');
            } else {
                $notes[] = 'award.golden_boot_tie';
            }
        }
        $fp = self::fairPlayTable($categoryId);
        if ($fp) {
            $best = $fp[0]['points'];
            $tied = array_filter($fp, fn($r) => $r['points'] === $best);
            if (count($tied) === 1) {
                self::upsert($cat, 'fair_play', null, (int)$fp[0]['team_id'], null, $best . ' pts', 'auto');
            } else {
                $notes[] = 'award.fair_play_tie';
            }
        }
        AuditService::log('award.computed', 'category', $categoryId, ['edition_id' => (int)$cat['edition_id'], 'after' => ['notes' => $notes]]);
        return $notes;
    }

    /** Fair Play table over all category matches (default weights documented in RulesService). */
    public static function fairPlayTable(int $categoryId): array
    {
        $db = DB::connection();
        $cat = EditionService::category($categoryId);
        $weights = RulesService::for((int)$cat['edition_id'], $categoryId)['fair_play_weights'];
        $teams = $db->all("SELECT id, name FROM teams WHERE category_id = :c AND status = 'approved'", ['c' => $categoryId]);
        $out = [];
        foreach ($teams as $t) {
            $ids = array_map('intval', array_column($db->all("SELECT id FROM matches WHERE (home_team_id = :t OR away_team_id = :t) AND status IN ('finalized') AND result_type <> 'walkover'", ['t' => $t['id']]), 'id'));
            if (!$ids) {
                continue;
            }
            $out[] = ['team_id' => (int)$t['id'], 'team' => $t['name'], 'matches' => count($ids), 'points' => DisciplineService::fairPlayPoints((int)$t['id'], $ids, $weights)];
        }
        usort($out, fn($a, $b) => [$a['points'], $b['matches']] <=> [$b['points'], $a['matches']]);
        return $out;
    }

    private static function upsert(array $cat, string $type, ?string $division, ?int $teamId, ?int $regId, ?string $value, string $by): void
    {
        $db = DB::connection();
        $existing = $db->one('SELECT * FROM awards WHERE category_id = :c AND atype = :t AND ' . ($division === null ? 'division IS NULL' : 'division = :d'), array_filter(['c' => $cat['id'], 't' => $type, 'd' => $division], fn($v) => $v !== null));
        if ($existing && $existing['status'] === 'published') {
            return;
        }
        $row = ['team_id' => $teamId, 'registration_id' => $regId, 'value_text' => $value, 'status' => 'draft', 'note' => $by, 'updated_at' => now_utc()];
        if ($existing) {
            $db->update('awards', $row, 'id = :id', ['id' => $existing['id']]);
        } else {
            $db->insert('awards', $row + ['edition_id' => $cat['edition_id'], 'category_id' => $cat['id'], 'atype' => $type, 'division' => $division]);
        }
    }

    /** Admin decision (Golden Glove, MVP, tie-breaks for Golden Boot / Fair Play). */
    public static function decide(int $categoryId, string $type, ?string $division, ?int $teamId, ?int $regId, string $note): void
    {
        if (!in_array($type, array_merge(self::TEAM_TYPES, self::INDIVIDUAL), true)) {
            throw new HttpException(400);
        }
        $cat = EditionService::category($categoryId);
        $db = DB::connection();
        if ($regId && !$db->val("SELECT 1 FROM player_registrations WHERE id = :r AND category_id = :c AND status = 'approved'", ['r' => $regId, 'c' => $categoryId])) {
            throw new RuleException('award.invalid_player', [], 422);
        }
        if ($teamId && !$db->val('SELECT 1 FROM teams WHERE id = :t AND category_id = :c', ['t' => $teamId, 'c' => $categoryId])) {
            throw new RuleException('award.invalid_team', [], 422);
        }
        $existing = $db->one('SELECT * FROM awards WHERE category_id = :c AND atype = :t AND ' . ($division === null ? 'division IS NULL' : 'division = :d'), array_filter(['c' => $categoryId, 't' => $type, 'd' => $division], fn($v) => $v !== null));
        $row = ['team_id' => $teamId, 'registration_id' => $regId, 'status' => 'draft', 'note' => mb_substr($note, 0, 255), 'decided_by' => AuthService::require()['id'], 'updated_at' => now_utc()];
        if ($existing) {
            $db->update('awards', $row, 'id = :id', ['id' => $existing['id']]);
        } else {
            $db->insert('awards', $row + ['edition_id' => $cat['edition_id'], 'category_id' => $categoryId, 'atype' => $type, 'division' => $division]);
        }
        AuditService::log('award.decided', 'category', $categoryId, ['edition_id' => (int)$cat['edition_id'], 'reason' => $note, 'after' => ['type' => $type, 'division' => $division, 'team' => $teamId, 'reg' => $regId]]);
    }

    public static function publish(int $awardId, bool $publish): void
    {
        $db = DB::connection();
        $a = $db->one('SELECT * FROM awards WHERE id = :id', ['id' => $awardId]) ?? throw new HttpException(404);
        if ($publish && !$a['team_id'] && !$a['registration_id']) {
            throw new RuleException('award.incomplete');
        }
        $db->update('awards', ['status' => $publish ? 'published' : 'draft', 'updated_at' => now_utc()], 'id = :id', ['id' => $awardId]);
        AuditService::log($publish ? 'award.published' : 'award.unpublished', 'award', $awardId, ['edition_id' => (int)$a['edition_id']]);
    }

    public static function list(int $categoryId, bool $publishedOnly): array
    {
        return DB::connection()->all('SELECT a.*, t.name AS team_name, t.logo_path, i.full_name AS player_name, pt.name AS player_team FROM awards a LEFT JOIN teams t ON t.id = a.team_id LEFT JOIN player_registrations p ON p.id = a.registration_id LEFT JOIN identities i ON i.id = p.identity_id LEFT JOIN teams pt ON pt.id = p.team_id WHERE a.category_id = :c' . ($publishedOnly ? " AND a.status = 'published'" : '') . ' ORDER BY a.division, a.atype', ['c' => $categoryId]);
    }
}
