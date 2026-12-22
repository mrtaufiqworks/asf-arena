<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Versioned competition rules per edition (and optional per-category override).
 * Confirmed ASF rules are defaults; items listed in POLICY_DEFAULTS are
 * configurable technical/competition defaults that the Admin must review
 * before activating an edition (Assumptions & Configuration Register).
 */
final class RulesService
{
    public const DEFAULTS = [
        // Confirmed (Requirements Checklist + Soalan Susulan)
        'squad_min' => 11, 'squad_max' => 25, 'import_max' => 5,
        'lineup_min' => 9, 'lineup_max' => 11, 'min_players_continue' => 9,
        'fee_sen' => 180000, 'deposit_sen' => 90000, 'protest_fee_sen' => 80000, 'protest_deadline_minutes' => 60,
        'normal_sub_opportunities' => 2,
        'durations' => ['group' => 15, 'qf' => 15, 'sf' => 15, 'final' => 30, 'third' => 15],
        'halftime_min_minutes' => 2, 'halftime_max_minutes' => 5,
        'walkover_grace_minutes' => 5, 'walkover_score' => [3, 0],
        'points' => ['win' => 3, 'draw' => 1, 'loss' => 0],
        'tiebreakers' => ['points', 'goal_difference', 'goals_for', 'head_to_head', 'fair_play', 'lots'],
        'shootout_kicks' => ['qf' => 3, 'sf' => 5, 'final' => 5, 'third' => 5],
        'checkin_radius_m' => 300, 'qr_rotate_seconds' => 10, 'checkin_entry_seconds' => 60,
        'suspension' => ['consecutive_yellow' => 'first_half', 'second_yellow_matches' => 1, 'direct_red_matches' => 2, 'overlap' => 'heaviest'],
        'knockout' => [
            'legend' => ['ranks' => [1, 2], 'rounds' => ['qf', 'sf', 'third', 'final'], 'pairings' => [
                'QF1' => ['A1', 'B2'], 'QF2' => ['B1', 'A2'], 'QF3' => ['C1', 'D2'], 'QF4' => ['D1', 'C2'],
                'SF1' => ['W:QF1', 'W:QF2'], 'SF2' => ['W:QF3', 'W:QF4'], 'THIRD' => ['L:SF1', 'L:SF2'], 'FINAL' => ['W:SF1', 'W:SF2']]],
            'master' => ['ranks' => [3], 'rounds' => ['sf', 'third', 'final'], 'pairings' => [
                'SF1' => ['A3', 'B3'], 'SF2' => ['C3', 'D3'], 'THIRD' => ['L:SF1', 'L:SF2'], 'FINAL' => ['W:SF1', 'W:SF2']]],
            'amateur' => ['ranks' => [4], 'rounds' => ['sf', 'third', 'final'], 'pairings' => [
                'SF1' => ['A4', 'B4'], 'SF2' => ['C4', 'D4'], 'THIRD' => ['L:SF1', 'L:SF2'], 'FINAL' => ['W:SF1', 'W:SF2']]],
        ],
        // Configurable defaults (not confirmed tournament rules) — see POLICY_DEFAULTS
        'shootout_sudden_death' => true,
        'shootout_eligibility' => 'match_squad_excluding_sent_off_and_suspended',
        'third_place_duration' => 15,
        'fair_play_weights' => ['yellow' => 1, 'second_yellow' => 3, 'direct_red' => 4, 'yellow_then_direct_red' => 5],
        'below_minimum_action' => 'interrupt_for_admin_review',
        'slot_allocation' => 'verified_payment_then_submission_order',
        'walkovers_count_for_discipline' => false,
        'schedule_buffer_minutes' => 10,
    ];

    /** Unresolved items requiring Admin review before activation (Section 42). */
    public const POLICY_DEFAULTS = [
        'below_minimum_action' => 'policy.below_minimum',
        'shootout_sudden_death' => 'policy.sudden_death',
        'shootout_eligibility' => 'policy.shootout_eligibility',
        'fair_play_weights' => 'policy.fair_play',
        'slot_allocation' => 'policy.slot_allocation',
        'third_place_duration' => 'policy.third_place',
        'walkovers_count_for_discipline' => 'policy.walkover_discipline',
    ];

    private static array $cache = [];

    public static function for(int $editionId, ?int $categoryId = null): array
    {
        $ck = $editionId . ':' . ($categoryId ?? 0);
        if (isset(self::$cache[$ck])) {
            return self::$cache[$ck];
        }
        $db = DB::connection();
        $rules = self::DEFAULTS;
        $base = $db->one('SELECT rules_json FROM competition_rule_versions WHERE edition_id = :e AND category_id IS NULL ORDER BY version DESC LIMIT 1', ['e' => $editionId]);
        if ($base) {
            $rules = self::merge($rules, json_decode($base['rules_json'], true) ?: []);
        }
        if ($categoryId) {
            $cat = $db->one('SELECT rules_json FROM competition_rule_versions WHERE edition_id = :e AND category_id = :c ORDER BY version DESC LIMIT 1', ['e' => $editionId, 'c' => $categoryId]);
            if ($cat) {
                $rules = self::merge($rules, json_decode($cat['rules_json'], true) ?: []);
            }
        }
        return self::$cache[$ck] = $rules;
    }

    public static function merge(array $a, array $b): array
    {
        foreach ($b as $k => $v) {
            if (is_array($v) && isset($a[$k]) && is_array($a[$k]) && array_keys($v) !== range(0, count($v) - 1)) {
                $a[$k] = self::merge($a[$k], $v);
            } else {
                $a[$k] = $v;
            }
        }
        return $a;
    }

    /** Saves a NEW version; history is retained, existing matches keep their snapshot fields. */
    public static function saveVersion(int $editionId, ?int $categoryId, array $rules, ?int $userId, string $note): int
    {
        $db = DB::connection();
        $id = $db->tx(function (DB $db) use ($editionId, $categoryId, $rules, $userId, $note) {
            $v = (int)$db->val('SELECT COALESCE(MAX(version),0) FROM competition_rule_versions WHERE edition_id = :e AND ' . ($categoryId ? 'category_id = :c' : 'category_id IS NULL'), $categoryId ? ['e' => $editionId, 'c' => $categoryId] : ['e' => $editionId]);
            return $db->insert('competition_rule_versions', [
                'edition_id' => $editionId, 'category_id' => $categoryId, 'version' => $v + 1,
                'rules_json' => json_encode($rules, JSON_UNESCAPED_UNICODE), 'note' => mb_substr($note, 0, 255),
                'created_by' => $userId, 'created_at' => now_utc(),
            ]);
        });
        self::$cache = [];
        AuditService::log('rules.version_saved', 'edition', $editionId, ['edition_id' => $editionId, 'reason' => $note, 'after' => $rules]);
        return $id;
    }

    public static function durationMinutes(array $rules, string $stage): int
    {
        if ($stage === 'third') {
            return (int)($rules['durations']['third'] ?? $rules['third_place_duration'] ?? 15);
        }
        return (int)($rules['durations'][$stage] ?? 15);
    }

    public static function flush(): void { self::$cache = []; }
}
