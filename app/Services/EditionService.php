<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;

final class EditionService
{
    public const WINDOWS = ['team', 'player', 'amendment', 'final_squad'];

    /** Edition chosen for public browsing (?edition=YEAR) or the active/latest published one. */
    public static function current(?string $yearParam = null): ?array
    {
        $db = DB::connection();
        if ($yearParam !== null && preg_match('/^\d{4}$/', $yearParam)) {
            $e = $db->one('SELECT * FROM editions WHERE year = :y AND is_published = 1', ['y' => (int)$yearParam]);
            if ($e) {
                $_SESSION['edition_year'] = (int)$yearParam;
                return $e;
            }
        }
        if (!empty($_SESSION['edition_year'])) {
            $e = $db->one('SELECT * FROM editions WHERE year = :y AND is_published = 1', ['y' => (int)$_SESSION['edition_year']]);
            if ($e) {
                return $e;
            }
        }
        return self::active() ?? $db->one('SELECT * FROM editions WHERE is_published = 1 ORDER BY year DESC LIMIT 1');
    }

    public static function active(): ?array
    {
        return DB::connection()->one("SELECT * FROM editions WHERE status = 'active' ORDER BY year DESC LIMIT 1");
    }

    public static function requireActive(): array
    {
        return self::active() ?? throw new RuleException('edition.none_active', [], 409);
    }

    public static function find(int $id): array
    {
        return DB::connection()->one('SELECT * FROM editions WHERE id = :id', ['id' => $id]) ?? throw new HttpException(404);
    }

    public static function published(): array
    {
        return DB::connection()->all('SELECT * FROM editions WHERE is_published = 1 ORDER BY year DESC');
    }

    public static function categories(int $editionId): array
    {
        return DB::connection()->all('SELECT * FROM categories WHERE edition_id = :e ORDER BY sort_order, code', ['e' => $editionId]);
    }

    public static function category(int $id): array
    {
        return DB::connection()->one('SELECT * FROM categories WHERE id = :id', ['id' => $id]) ?? throw new HttpException(404);
    }

    public static function window(int $editionId, string $type): ?array
    {
        return DB::connection()->one('SELECT * FROM registration_windows WHERE edition_id = :e AND wtype = :t', ['e' => $editionId, 't' => $type]);
    }

    /** Whether a registration window is open now, optionally honouring a per-team reopen override. */
    public static function windowOpen(int $editionId, string $type, ?int $teamId = null): bool
    {
        $now = now_utc();
        $w = self::window($editionId, $type);
        if ($w && $w['starts_at'] <= $now && $w['ends_at'] >= $now) {
            return true;
        }
        if ($teamId) {
            return (bool)DB::connection()->val('SELECT 1 FROM team_window_overrides WHERE team_id = :t AND wtype = :w AND open_until >= :n', ['t' => $teamId, 'w' => $type, 'n' => $now]);
        }
        return false;
    }

    public static function requireWindow(int $editionId, string $type, ?int $teamId = null): void
    {
        if (!self::windowOpen($editionId, $type, $teamId)) {
            throw new RuleException('window.closed_' . $type, [], 409);
        }
    }

    public static function create(array $d, int $userId): int
    {
        $db = DB::connection();
        $id = $db->tx(function (DB $db) use ($d) {
            if ($db->val('SELECT 1 FROM editions WHERE year = :y', ['y' => $d['year']])) {
                throw new RuleException('edition.year_exists');
            }
            return $db->insert('editions', [
                'public_id' => ulid(), 'year' => $d['year'], 'name' => $d['name'], 'status' => 'draft',
                'is_published' => 0, 'is_historical' => (int)($d['is_historical'] ?? 0),
                'start_date' => $d['start_date'] ?: null, 'end_date' => $d['end_date'] ?: null,
                'created_at' => now_utc(), 'updated_at' => now_utc(),
            ]);
        });
        AuditService::log('edition.create', 'edition', $id, ['edition_id' => $id, 'after' => $d]);
        return $id;
    }

    /** Copy categories (birth years shifted), rules, venues/fields and window offsets. */
    public static function duplicate(int $sourceId, int $year, string $name, int $userId): int
    {
        $db = DB::connection();
        $src = self::find($sourceId);
        $shift = $year - (int)$src['year'];
        $newId = $db->tx(function (DB $db) use ($src, $year, $name, $shift, $userId) {
            if ($db->val('SELECT 1 FROM editions WHERE year = :y', ['y' => $year])) {
                throw new RuleException('edition.year_exists');
            }
            $id = $db->insert('editions', [
                'public_id' => ulid(), 'year' => $year, 'name' => $name, 'status' => 'draft', 'is_published' => 0, 'is_historical' => 0,
                'start_date' => $src['start_date'] ? date('Y-m-d', strtotime($src['start_date'] . " +$shift year")) : null,
                'end_date' => $src['end_date'] ? date('Y-m-d', strtotime($src['end_date'] . " +$shift year")) : null,
                'created_at' => now_utc(), 'updated_at' => now_utc(),
            ]);
            foreach (self::categories((int)$src['id']) as $c) {
                $by = (int)$c['birth_year'] + $shift;
                $db->insert('categories', [
                    'edition_id' => $id, 'code' => 'ASF' . substr((string)$by, -2), 'name' => 'ASF ' . substr((string)$by, -2),
                    'birth_year' => $by, 'max_teams' => $c['max_teams'], 'group_count' => $c['group_count'],
                    'teams_per_group' => $c['teams_per_group'], 'sort_order' => $c['sort_order'],
                ]);
            }
            $rules = $db->one('SELECT rules_json FROM competition_rule_versions WHERE edition_id = :e AND category_id IS NULL ORDER BY version DESC LIMIT 1', ['e' => $src['id']]);
            if ($rules) {
                $db->insert('competition_rule_versions', ['edition_id' => $id, 'category_id' => null, 'version' => 1, 'rules_json' => $rules['rules_json'], 'note' => t('rules.copied_from', ['y' => $src['year']]), 'created_by' => $userId, 'created_at' => now_utc()]);
            }
            foreach ($db->all('SELECT * FROM venues WHERE edition_id = :e', ['e' => $src['id']]) as $v) {
                $vid = $db->insert('venues', ['edition_id' => $id, 'name' => $v['name'], 'address' => $v['address'], 'lat' => $v['lat'], 'lng' => $v['lng'], 'checkin_radius_m' => $v['checkin_radius_m']]);
                foreach ($db->all('SELECT * FROM fields WHERE venue_id = :v', ['v' => $v['id']]) as $f) {
                    $db->insert('fields', ['venue_id' => $vid, 'code' => $f['code'], 'name' => $f['name'], 'is_active' => $f['is_active']]);
                }
            }
            return $id;
        });
        AuditService::log('edition.duplicate', 'edition', $newId, ['edition_id' => $newId, 'reason' => 'from ' . $src['year']]);
        return $newId;
    }

    /** Activation requires the Admin to have reviewed the unresolved policy defaults. */
    public static function activate(int $id): void
    {
        $db = DB::connection();
        $e = self::find($id);
        if (!$e['policy_reviewed_at']) {
            throw new RuleException('edition.policy_review_required');
        }
        if (!self::categories($id)) {
            throw new RuleException('edition.no_categories');
        }
        $db->tx(function (DB $db) use ($id) {
            $db->run("UPDATE editions SET status = 'archived', updated_at = :n WHERE status = 'active' AND id <> :id", ['n' => now_utc(), 'id' => $id]);
            $db->update('editions', ['status' => 'active', 'is_published' => 1, 'updated_at' => now_utc()], 'id = :id', ['id' => $id]);
        });
        AuditService::log('edition.activate', 'edition', $id, ['edition_id' => $id]);
    }

    public static function archive(int $id): void
    {
        DB::connection()->update('editions', ['status' => 'archived', 'updated_at' => now_utc()], 'id = :id', ['id' => $id]);
        AuditService::log('edition.archive', 'edition', $id, ['edition_id' => $id]);
        RetentionService::scheduleForEdition($id);
    }

    public static function reviewPolicies(int $id, int $userId): void
    {
        DB::connection()->update('editions', ['policy_reviewed_at' => now_utc(), 'policy_reviewed_by' => $userId, 'updated_at' => now_utc()], 'id = :id', ['id' => $id]);
        AuditService::log('edition.policy_reviewed', 'edition', $id, ['edition_id' => $id, 'after' => RulesService::for($id)]);
    }

    /** Derived (not hard-coded) structure totals for display. */
    public static function structureTotals(int $editionId): array
    {
        $cats = self::categories($editionId);
        $teams = 0;
        $matches = 0;
        $players = 0;
        $champions = 0;
        foreach ($cats as $c) {
            $rules = RulesService::for($editionId, (int)$c['id']);
            $teams += (int)$c['max_teams'];
            $players += (int)$c['max_teams'] * (int)$rules['squad_max'];
            $g = (int)$c['group_count'];
            $n = (int)$c['teams_per_group'];
            $m = $g * intdiv($n * ($n - 1), 2);
            foreach ($rules['knockout'] as $div) {
                $m += count($div['pairings']);
                $champions++;
            }
            $matches += $m;
        }
        return ['teams' => $teams, 'matches' => $matches, 'players' => $players, 'champions' => $champions, 'categories' => count($cats)];
    }
}
