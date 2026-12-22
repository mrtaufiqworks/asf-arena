<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\RuleException;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\CertificateService;
use App\Services\EditionService;
use App\Services\PermissionService;
use App\Services\RulesService;
use App\Services\SchoolService;

/** Admin dashboard, editions/categories/windows/rules, and the school & venue directory. */
final class AdminController extends Controller
{
    public function dashboard(Request $r): Response
    {
        $db = DB::connection();
        $ed = EditionService::active();
        $e = $ed['id'] ?? 0;
        $k = [
            'captains' => (int)$db->val("SELECT COUNT(*) FROM users WHERE role = 'captain' AND status = 'pending_approval'"),
            'teams' => (int)$db->val("SELECT COUNT(*) FROM teams WHERE edition_id = :e AND status IN ('submitted','waitlisted')", ['e' => $e]),
            'payments' => (int)$db->val("SELECT COUNT(*) FROM payment_submissions ps JOIN teams t ON t.id = ps.team_id WHERE t.edition_id = :e AND ps.status = 'pending'", ['e' => $e]),
            'players' => (int)$db->val("SELECT COUNT(*) FROM player_registrations WHERE edition_id = :e AND status = 'submitted'", ['e' => $e]),
            'squads' => (int)$db->val("SELECT COUNT(*) FROM teams WHERE edition_id = :e AND squad_status = 'captain_confirmed'", ['e' => $e]),
            'amend' => (int)$db->val("SELECT COUNT(*) FROM player_amendments a JOIN teams t ON t.id = a.team_id WHERE t.edition_id = :e AND a.status = 'pending'", ['e' => $e]),
            'disputes' => (int)$db->val("SELECT COUNT(*) FROM matches WHERE edition_id = :e AND status IN ('disputed','interrupted','abandoned')", ['e' => $e]),
            'cases' => (int)$db->val("SELECT (SELECT COUNT(*) FROM appeals WHERE status = 'under_review') + (SELECT COUNT(*) FROM protests WHERE status IN ('under_review','pending_payment')) + (SELECT COUNT(*) FROM incidents WHERE status = 'open' AND edition_id = :e)", ['e' => $e]),
            'live' => (int)$db->val("SELECT COUNT(*) FROM matches WHERE edition_id = :e AND status IN ('first_half','half_time','second_half','penalty_shootout')", ['e' => $e]),
            'approved_teams' => (int)$db->val("SELECT COUNT(*) FROM teams WHERE edition_id = :e AND status = 'approved'", ['e' => $e]),
            'approved_players' => (int)$db->val("SELECT COUNT(*) FROM player_registrations WHERE edition_id = :e AND status = 'approved'", ['e' => $e]),
            'checked' => (int)$db->val('SELECT COUNT(*) FROM attendance WHERE edition_id = :e AND checkin_day = :d', ['e' => $e, 'd' => kl_today()]),
            'privacy' => (int)$db->val("SELECT COUNT(*) FROM data_requests WHERE status = 'open'"),
            'failed_jobs' => (int)$db->val("SELECT COUNT(*) FROM integration_outbox WHERE status = 'failed'") + (int)$db->val("SELECT COUNT(*) FROM delivery_queue WHERE status = 'failed'"),
            'sync_pending' => (int)$db->val("SELECT COUNT(*) FROM integration_outbox WHERE status = 'pending'"),
        ];
        $cats = $ed ? EditionService::categories((int)$ed['id']) : [];
        $slots = [];
        foreach ($cats as $c) {
            $slots[] = ['cat' => $c, 's' => \App\Services\TeamService::slots($c)];
        }
        $live = $ed ? PublicController::matchRows("m.edition_id = :e AND m.status IN ('first_half','half_time','second_half','penalty_shootout','interrupted','disputed')", ['e' => $e]) : [];
        return $this->view('admin/dashboard', ['title' => t('nav.dashboard'), 'ed' => $ed, 'k' => $k, 'slots' => $slots, 'live' => $live]);
    }

    // ------------------------------------------------------------ editions

    public function editions(Request $r): Response
    {
        $rows = DB::connection()->all('SELECT * FROM editions ORDER BY year DESC');
        return $this->view('admin/editions', ['title' => t('nav.editions'), 'rows' => $rows]);
    }

    public function editionCreate(Request $r): Response
    {
        $d = $this->validate($r, ['year' => 'required|year', 'name' => 'required|string|max:120', 'start_date' => 'nullable|date', 'end_date' => 'nullable|date', 'is_historical' => 'bool', 'copy_from' => 'nullable|int']);
        $u = $this->user();
        $id = $d['copy_from'] ? EditionService::duplicate((int)$d['copy_from'], (int)$d['year'], $d['name'], (int)$u['id']) : EditionService::create($d, (int)$u['id']);
        return $this->redirect('/admin/editions/' . $id, 'ui.saved');
    }

    public function edition(Request $r): Response
    {
        $e = EditionService::find($this->idParam($r));
        $db = DB::connection();
        $windows = [];
        foreach (EditionService::WINDOWS as $w) {
            $windows[$w] = EditionService::window((int)$e['id'], $w);
        }
        $rules = RulesService::for((int)$e['id']);
        return $this->view('admin/edition', [
            'title' => $e['name'], 'e' => $e, 'cats' => EditionService::categories((int)$e['id']), 'windows' => $windows, 'rules' => $rules,
            'versions' => $db->all('SELECT id, category_id, version, note, created_at FROM competition_rule_versions WHERE edition_id = :e ORDER BY id DESC LIMIT 20', ['e' => $e['id']]),
            'totals' => EditionService::structureTotals((int)$e['id']), 'certs' => (int)$db->val('SELECT COUNT(*) FROM certificates WHERE edition_id = :e', ['e' => $e['id']]),
            'policy' => RulesService::POLICY_DEFAULTS, 'editions' => $db->all('SELECT id, name FROM editions ORDER BY year DESC'),
        ]);
    }

    public function editionUpdate(Request $r): Response
    {
        $id = $this->idParam($r);
        $d = $this->validate($r, ['name' => 'required|string|max:120', 'start_date' => 'nullable|date', 'end_date' => 'nullable|date', 'is_published' => 'bool', 'is_historical' => 'bool']);
        $before = EditionService::find($id);
        DB::connection()->update('editions', ['name' => $d['name'], 'start_date' => $d['start_date'] ?: null, 'end_date' => $d['end_date'] ?: null, 'is_published' => (int)$d['is_published'], 'is_historical' => (int)$d['is_historical'], 'updated_at' => now_utc()], 'id = :id', ['id' => $id]);
        AuditService::log('edition.update', 'edition', $id, ['edition_id' => $id, 'before' => $before, 'after' => $d]);
        return $this->back($r, 'ui.saved');
    }

    public function editionAction(Request $r): Response
    {
        $id = $this->idParam($r);
        $u = $this->user();
        switch ((string)($r->body['action'] ?? '')) {
            case 'review_policies': EditionService::reviewPolicies($id, (int)$u['id']); break;
            case 'activate': EditionService::activate($id); break;
            case 'archive': EditionService::archive($id); break;
            case 'generate_certificates': CertificateService::generate($id); break;
            case 'publish_certificates': CertificateService::setPublished($id, true); break;
            case 'unpublish_certificates': CertificateService::setPublished($id, false); break;
            case 'reevaluate': \App\Services\EligibilityService::reevaluateEdition($id); break;
            default: throw new HttpException(400);
        }
        return $this->back($r, 'ui.done_ok');
    }

    public function categorySave(Request $r): Response
    {
        $e = EditionService::find($this->idParam($r));
        $d = $this->validate($r, ['category_id' => 'nullable|int', 'code' => 'required|regex:/^[A-Z0-9]{2,20}$/', 'name' => 'required|string|max:80', 'birth_year' => 'required|year', 'max_teams' => 'required|int|between:2,64', 'group_count' => 'required|int|between:1,8', 'teams_per_group' => 'required|int|between:2,8', 'sort_order' => 'nullable|int']);
        if ($d['group_count'] * $d['teams_per_group'] < $d['max_teams']) {
            throw new RuleException('cat.groups_too_small', [], 422);
        }
        $db = DB::connection();
        $row = ['code' => $d['code'], 'name' => $d['name'], 'birth_year' => $d['birth_year'], 'max_teams' => $d['max_teams'], 'group_count' => $d['group_count'], 'teams_per_group' => $d['teams_per_group'], 'sort_order' => (int)($d['sort_order'] ?: 0)];
        if ($d['category_id']) {
            $cat = $db->one('SELECT * FROM categories WHERE id = :c AND edition_id = :e', ['c' => $d['category_id'], 'e' => $e['id']]) ?? throw new HttpException(404);
            if ((int)$cat['birth_year'] !== (int)$d['birth_year'] && $db->val("SELECT 1 FROM player_registrations WHERE category_id = :c AND status NOT IN ('removed','withdrawn')", ['c' => $cat['id']])) {
                throw new RuleException('cat.birth_year_locked');
            }
            $db->update('categories', $row, 'id = :id', ['id' => $cat['id']]);
        } else {
            $db->insert('categories', $row + ['edition_id' => $e['id']]);
        }
        AuditService::log('category.save', 'edition', $e['id'], ['edition_id' => (int)$e['id'], 'after' => $row]);
        return $this->back($r, 'ui.saved');
    }

    public function windowsSave(Request $r): Response
    {
        $e = EditionService::find($this->idParam($r));
        $db = DB::connection();
        foreach (EditionService::WINDOWS as $w) {
            $s = kl_to_utc((string)($r->body[$w . '_start'] ?? ''));
            $t = kl_to_utc((string)($r->body[$w . '_end'] ?? ''));
            if (!$s || !$t) {
                continue;
            }
            if ($t <= $s) {
                throw new RuleException('window.end_before_start', [], 422);
            }
            $db->tx(function (DB $db) use ($e, $w, $s, $t) {
                if ($db->val('SELECT 1 FROM registration_windows WHERE edition_id = :e AND wtype = :w', ['e' => $e['id'], 'w' => $w])) {
                    $db->update('registration_windows', ['starts_at' => $s, 'ends_at' => $t], 'edition_id = :e AND wtype = :w', ['e' => $e['id'], 'w' => $w]);
                } else {
                    $db->insert('registration_windows', ['edition_id' => $e['id'], 'wtype' => $w, 'starts_at' => $s, 'ends_at' => $t]);
                }
            });
        }
        AuditService::log('window.save', 'edition', $e['id'], ['edition_id' => (int)$e['id']]);
        return $this->back($r, 'ui.saved');
    }

    /** Structured rule editor: only known keys, typed; new immutable version each save. */
    public function rulesSave(Request $r): Response
    {
        $e = EditionService::find($this->idParam($r));
        $u = $this->user();
        $catId = $r->int('category_id') ?: null;
        $cur = RulesService::for((int)$e['id'], $catId);
        $num = fn(string $k, int $lo, int $hi) => max($lo, min($hi, (int)($r->body[$k] ?? $cur[$k])));
        $new = $cur;
        foreach (['squad_min' => [1, 40], 'squad_max' => [5, 40], 'import_max' => [0, 25], 'lineup_min' => [5, 11], 'lineup_max' => [7, 11], 'min_players_continue' => [5, 11], 'protest_deadline_minutes' => [5, 1440], 'normal_sub_opportunities' => [0, 10], 'halftime_min_minutes' => [0, 30], 'halftime_max_minutes' => [0, 30], 'walkover_grace_minutes' => [0, 60], 'checkin_radius_m' => [50, 5000], 'qr_rotate_seconds' => [5, 60], 'checkin_entry_seconds' => [30, 300], 'schedule_buffer_minutes' => [0, 120], 'third_place_duration' => [5, 45]] as $k => [$lo, $hi]) {
            $new[$k] = $num($k, $lo, $hi);
        }
        foreach (['fee_sen' => 'fee', 'deposit_sen' => 'deposit', 'protest_fee_sen' => 'protest_fee'] as $k => $field) {
            if (isset($r->body[$field]) && preg_match('/^\d{1,7}(\.\d{1,2})?$/', (string)$r->body[$field])) {
                $parts = explode('.', (string)$r->body[$field]);
                $new[$k] = (int)$parts[0] * 100 + (int)str_pad($parts[1] ?? '0', 2, '0');
            }
        }
        foreach (['group', 'qf', 'sf', 'final', 'third'] as $st) {
            if (isset($r->body['dur_' . $st])) {
                $new['durations'][$st] = max(5, min(60, (int)$r->body['dur_' . $st]));
            }
        }
        foreach (['qf', 'sf', 'final', 'third'] as $st) {
            if (isset($r->body['kicks_' . $st])) {
                $new['shootout_kicks'][$st] = max(1, min(10, (int)$r->body['kicks_' . $st]));
            }
        }
        foreach (['yellow', 'second_yellow', 'direct_red', 'yellow_then_direct_red'] as $w) {
            if (isset($r->body['fp_' . $w])) {
                $new['fair_play_weights'][$w] = max(0, min(20, (int)$r->body['fp_' . $w]));
            }
        }
        $new['shootout_sudden_death'] = !empty($r->body['shootout_sudden_death']);
        $new['walkovers_count_for_discipline'] = !empty($r->body['walkovers_count_for_discipline']);
        if ($new['deposit_sen'] > $new['fee_sen'] || $new['squad_min'] > $new['squad_max'] || $new['lineup_min'] > $new['lineup_max']) {
            throw new RuleException('rules.inconsistent', [], 422);
        }
        RulesService::saveVersion((int)$e['id'], $catId, $new, (int)$u['id'], $this->reason($r));
        return $this->back($r, 'ui.saved');
    }

    public function knockoutSave(Request $r): Response
    {
        $e = EditionService::find($this->idParam($r));
        $cur = RulesService::for((int)$e['id']);
        $json = json_decode((string)($r->body['knockout_json'] ?? ''), true);
        if (!is_array($json)) {
            throw new RuleException('rules.invalid_json', [], 422);
        }
        foreach ($json as $div => $cfg) {
            if (!in_array($div, ['legend', 'master', 'amateur'], true) || !isset($cfg['pairings']) || !is_array($cfg['pairings'])) {
                throw new RuleException('rules.invalid_json', [], 422);
            }
            foreach ($cfg['pairings'] as $code => $pair) {
                if (!preg_match('/^(QF[1-8]|SF[1-4]|THIRD|FINAL)$/', (string)$code) || !is_array($pair) || count($pair) !== 2) {
                    throw new RuleException('rules.invalid_json', [], 422);
                }
                foreach ($pair as $src) {
                    if (!preg_match('/^([A-H][1-8]|[WL]:(QF[1-8]|SF[1-4]))$/', (string)$src)) {
                        throw new RuleException('rules.invalid_json', [], 422);
                    }
                }
            }
        }
        $cur['knockout'] = $json;
        RulesService::saveVersion((int)$e['id'], null, $cur, (int)$this->user()['id'], $this->reason($r));
        return $this->back($r, 'ui.saved');
    }

    // ------------------------------------------------------------ directory: schools & venues

    public function directory(Request $r): Response
    {
        $db = DB::connection();
        $q = trim((string)($r->query['q'] ?? ''));
        $p = [];
        $w = '1=1';
        if ($q !== '') {
            $w = 'name_normalized LIKE :q';
            $p['q'] = '%' . str_replace(['%', '_'], ['\%', '\_'], SchoolService::normalize($q)) . '%';
        }
        $ed = EditionService::active();
        return $this->view('admin/directory', [
            'title' => t('nav.directory'), 'q' => $q,
            'schools' => $db->all("SELECT s.*, (SELECT GROUP_CONCAT(alias) FROM school_aliases a WHERE a.school_id = s.id) AS aliases FROM schools s WHERE $w ORDER BY name LIMIT 300", $p),
            'venues' => $ed ? $db->all('SELECT * FROM venues WHERE edition_id = :e ORDER BY name', ['e' => $ed['id']]) : [],
            'fields' => $ed ? $db->all('SELECT f.*, v.name AS venue FROM fields f JOIN venues v ON v.id = f.venue_id WHERE v.edition_id = :e ORDER BY v.name, f.code', ['e' => $ed['id']]) : [],
            'ed' => $ed, 'canSchool' => PermissionService::has($this->user(), 'school.manage'), 'canVenue' => PermissionService::has($this->user(), 'venue.manage'),
        ]);
    }

    public function schoolCreate(Request $r): Response
    {
        $d = $this->validate($r, ['name' => 'required|string|min:3|max:150', 'school_type' => 'required|in:SBP,MRSM,OTHER', 'state' => 'nullable|string|max:40']);
        SchoolService::create($d['name'], $d['school_type'], $d['state'] ?: null);
        return $this->back($r, 'ui.saved');
    }

    public function schoolAlias(Request $r): Response
    {
        $d = $this->validate($r, ['alias' => 'required|string|min:3|max:150']);
        SchoolService::addAlias($this->idParam($r), $d['alias']);
        return $this->back($r, 'ui.saved');
    }

    public function schoolToggle(Request $r): Response
    {
        $id = $this->idParam($r);
        DB::connection()->run('UPDATE schools SET is_active = 1 - is_active WHERE id = :id', ['id' => $id]);
        AuditService::log('school.toggle', 'school', $id);
        return $this->back($r, 'ui.saved');
    }

    public function venueSave(Request $r): Response
    {
        $ed = $this->activeEdition();
        $d = $this->validate($r, ['venue_id' => 'nullable|int', 'name' => 'required|string|max:120', 'address' => 'nullable|string|max:255', 'lat' => 'required|lat', 'lng' => 'required|lng', 'checkin_radius_m' => 'required|int|between:50,5000']);
        $db = DB::connection();
        $row = ['name' => $d['name'], 'address' => $d['address'] ?: null, 'lat' => (string)$d['lat'], 'lng' => (string)$d['lng'], 'checkin_radius_m' => $d['checkin_radius_m']];
        if ($d['venue_id']) {
            $db->update('venues', $row, 'id = :id AND edition_id = :e', ['id' => $d['venue_id'], 'e' => $ed['id']]);
        } else {
            $vid = $db->insert('venues', $row + ['edition_id' => $ed['id']]);
            $db->insert('fields', ['venue_id' => $vid, 'code' => 'P1', 'name' => 'Padang 1']);
            $db->insert('fields', ['venue_id' => $vid, 'code' => 'P2', 'name' => 'Padang 2']);
        }
        AuditService::log('venue.save', 'venue', $d['venue_id'] ?: null, ['edition_id' => (int)$ed['id'], 'after' => $row]);
        return $this->back($r, 'ui.saved');
    }

    public function fieldSave(Request $r): Response
    {
        $ed = $this->activeEdition();
        $d = $this->validate($r, ['venue_id' => 'required|int', 'code' => 'required|regex:/^[A-Z0-9]{1,10}$/', 'name' => 'required|string|max:80']);
        if (!DB::connection()->val('SELECT 1 FROM venues WHERE id = :v AND edition_id = :e', ['v' => $d['venue_id'], 'e' => $ed['id']])) {
            throw new HttpException(404);
        }
        try {
            DB::connection()->insert('fields', ['venue_id' => $d['venue_id'], 'code' => $d['code'], 'name' => $d['name']]);
        } catch (\PDOException $e) {
            if (DB::isUniqueViolation($e)) {
                throw new RuleException('field.duplicate', [], 409);
            }
            throw $e;
        }
        AuditService::log('field.create', 'venue', $d['venue_id']);
        return $this->back($r, 'ui.saved');
    }

    public function fieldToggle(Request $r): Response
    {
        DB::connection()->run('UPDATE fields SET is_active = 1 - is_active WHERE id = :id', ['id' => $this->idParam($r)]);
        return $this->back($r, 'ui.saved');
    }
}
