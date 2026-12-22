<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\AwardService;
use App\Services\CertificateService;
use App\Services\CompetitionService;
use App\Services\EditionService;
use App\Services\MatchService;
use App\Services\SettingsService;
use App\Services\StatsService;

/** Public portal: approved, non-confidential tournament information only. */
final class PublicController extends Controller
{
    private function ed(Request $r): ?array
    {
        return EditionService::current(isset($r->query['edition']) ? (string)$r->query['edition'] : null);
    }

    private function cat(Request $r, array $cats): ?array
    {
        $code = (string)($r->query['cat'] ?? '');
        foreach ($cats as $c) {
            if ($c['code'] === $code) {
                return $c;
            }
        }
        return $cats[0] ?? null;
    }

    public static function matchRows(string $where, array $params, string $order = 'm.scheduled_at, m.match_no', int $limit = 200): array
    {
        return DB::connection()->all("SELECT m.*, th.name AS home_name, ta.name AS away_name, th.logo_path AS home_logo, ta.logo_path AS away_logo, f.name AS field_name, g.code AS group_code, c.code AS cat_code FROM matches m JOIN categories c ON c.id = m.category_id LEFT JOIN teams th ON th.id = m.home_team_id LEFT JOIN teams ta ON ta.id = m.away_team_id LEFT JOIN fields f ON f.id = m.field_id LEFT JOIN comp_groups g ON g.id = m.group_id WHERE m.is_published = 1 AND $where ORDER BY $order LIMIT " . (int)$limit, $params);
    }

    public function home(Request $r): Response
    {
        $ed = $this->ed($r);
        $db = DB::connection();
        $live = $upcoming = $recent = $ann = [];
        if ($ed) {
            $live = self::matchRows("m.edition_id = :e AND m.status IN ('first_half','half_time','second_half','penalty_shootout','interrupted')", ['e' => $ed['id']]);
            $upcoming = self::matchRows("m.edition_id = :e AND m.status IN ('scheduled','preparation','awaiting_lineup','ready') AND m.scheduled_at IS NOT NULL", ['e' => $ed['id']], 'm.scheduled_at', 6);
            $recent = self::matchRows("m.edition_id = :e AND m.status IN ('finalized','walkover')", ['e' => $ed['id']], 'm.finalized_at DESC', 6);
            $ann = $db->all('SELECT * FROM announcements WHERE is_public = 1 AND published_at IS NOT NULL AND (edition_id IS NULL OR edition_id = :e) ORDER BY is_pinned DESC, published_at DESC LIMIT 3', ['e' => $ed['id']]);
        }
        $cats = $ed ? EditionService::categories((int)$ed['id']) : [];
        // Compact standings widget for the home hero (official tables, every group of each category).
        $mini = [];
        foreach ($cats as $c) {
            $groups = [];
            foreach ($db->all('SELECT id FROM comp_groups WHERE category_id = :c ORDER BY sort_order', ['c' => $c['id']]) as $g) {
                try {
                    $st = CompetitionService::standings((int)$g['id']);
                    if ($st['rows'] !== []) {   // groups exist before the draw; only show ones with teams
                        $groups[] = $st;
                    }
                } catch (\Throwable) {
                }
            }
            $mini[] = ['cat' => $c, 'groups' => $groups];
        }
        $feature = $live[0] ?? $upcoming[0] ?? $recent[0] ?? null;
        $hasStandings = (bool)array_filter($mini, fn($m) => $m['groups'] !== []);
        // Before the draw/fixtures exist the home page shows a welcome hero instead of empty match/standings boxes.
        $preseason = $feature === null && !$hasStandings;
        $windows = [];
        if ($ed) {
            foreach (['team', 'player'] as $w) {
                $windows[$w] = EditionService::window((int)$ed['id'], $w);
            }
        }
        return $this->publicView('public/home', ['title' => '', 'ed' => $ed, 'live' => $live, 'upcoming' => $upcoming, 'recent' => $recent, 'ann' => $ann, 'scripts' => ['live.js'], 'cats' => $cats, 'mini' => $mini, 'feature' => $feature, 'hasStandings' => $hasStandings, 'preseason' => $preseason, 'windows' => $windows, 'bodyClass' => 'home']);
    }

    public function page(Request $r): Response
    {
        $slug = trim($r->path, '/');
        $map = ['about' => 'about', 'tournament' => 'tournament', 'rules' => 'rules', 'faq' => 'faq', 'contact' => 'contact', 'privacy' => 'privacy', 'terms' => 'terms'];
        $key = $map[$slug] ?? throw new HttpException(404);
        $ed = $this->ed($r);
        $body = (string)SettingsService::get($key . '_' . (locale() === 'en' ? 'en' : 'ms'), '');
        $extra = [];
        if ($key === 'tournament' && $ed) {
            $extra['cats'] = EditionService::categories((int)$ed['id']);
            $extra['totals'] = EditionService::structureTotals((int)$ed['id']);
            $extra['venues'] = DB::connection()->all('SELECT * FROM venues WHERE edition_id = :e', ['e' => $ed['id']]);
            $extra['windows'] = DB::connection()->all('SELECT * FROM registration_windows WHERE edition_id = :e', ['e' => $ed['id']]);
        }
        return $this->publicView('public/page', ['title' => t('nav.' . $key), 'key' => $key, 'body' => $body, 'ed' => $ed] + $extra);
    }

    public function announcements(Request $r): Response
    {
        $ed = $this->ed($r);
        $rows = DB::connection()->all('SELECT * FROM announcements WHERE is_public = 1 AND published_at IS NOT NULL AND (edition_id IS NULL OR edition_id = :e) ORDER BY is_pinned DESC, published_at DESC LIMIT 50', ['e' => $ed['id'] ?? 0]);
        return $this->publicView('public/announcements', ['title' => t('nav.announcements'), 'rows' => $rows]);
    }

    public function matches(Request $r): Response
    {
        $ed = $this->ed($r);
        if (!$ed) {
            return $this->publicView('public/none', ['title' => t('nav.matches')]);
        }
        $cats = EditionService::categories((int)$ed['id']);
        $where = 'm.edition_id = :e';
        $p = ['e' => $ed['id']];
        $catCode = (string)($r->query['cat'] ?? '');
        foreach ($cats as $c) {
            if ($c['code'] === $catCode) {
                $where .= ' AND m.category_id = :c';
                $p['c'] = $c['id'];
            }
        }
        $status = (string)($r->query['status'] ?? '');
        if ($status === 'live') {
            $where .= " AND m.status IN ('first_half','half_time','second_half','penalty_shootout','interrupted')";
        } elseif ($status === 'upcoming') {
            $where .= " AND m.status IN ('scheduled','preparation','awaiting_lineup','ready','postponed')";
        } elseif ($status === 'results') {
            $where .= " AND m.status IN ('finalized','walkover','awaiting_result','disputed')";
        }
        $date = (string)($r->query['date'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $from = kl_to_utc($date . ' 00:00');
            $to = kl_to_utc($date . ' 23:59');
            if ($from && $to) {
                $where .= ' AND m.scheduled_at BETWEEN :f AND :t';
                $p['f'] = $from;
                $p['t'] = $to;
            }
        }
        $q = trim((string)($r->query['q'] ?? ''));
        if ($q !== '' && mb_strlen($q) <= 60) {
            $where .= ' AND (th.name LIKE :q OR ta.name LIKE :q)';
            $p['q'] = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($q)) . '%';
        }
        $rows = self::matchRows($where, $p);
        $days = [];
        foreach ($rows as $m) {
            $days[$m['scheduled_at'] ? kl($m['scheduled_at'], 'Y-m-d') : 'tbd'][] = $m;
        }
        return $this->publicView('public/matches', ['title' => t('nav.matches'), 'ed' => $ed, 'cats' => $cats, 'days' => $days, 'filters' => ['cat' => $catCode, 'status' => $status, 'date' => $date, 'q' => $q], 'scripts' => ['live.js']]);
    }

    public function live(Request $r): Response
    {
        $ed = $this->ed($r);
        $rows = $ed ? self::matchRows("m.edition_id = :e AND m.status IN ('first_half','half_time','second_half','penalty_shootout','interrupted','awaiting_result','full_time')", ['e' => $ed['id']]) : [];
        return $this->publicView('public/live', ['title' => t('nav.live'), 'rows' => $rows, 'ed' => $ed, 'scripts' => ['live.js']]);
    }

    public function match(Request $r): Response
    {
        $m = DB::connection()->one('SELECT * FROM matches WHERE public_id = :p AND is_published = 1', ['p' => $r->params['pid']]) ?? throw new HttpException(404);
        $snap = MatchService::snapshot((int)$m['id']);
        $so = \App\Services\ShootoutService::state((int)$m['id']);
        $field = $m['field_id'] ? DB::connection()->one('SELECT f.name, v.name AS venue FROM fields f JOIN venues v ON v.id = f.venue_id WHERE f.id = :f', ['f' => $m['field_id']]) : null;
        return $this->publicView('public/match', ['title' => $snap['home']['name'] . ' v ' . $snap['away']['name'], 'm' => $m, 'snap' => $snap, 'so' => $so, 'field' => $field, 'scripts' => ['live.js']]);
    }

    public function standings(Request $r): Response
    {
        $ed = $this->ed($r);
        $cats = $ed ? EditionService::categories((int)$ed['id']) : [];
        $cat = $this->cat($r, $cats);
        $groups = [];
        if ($cat) {
            foreach (DB::connection()->all('SELECT id FROM comp_groups WHERE category_id = :c ORDER BY sort_order', ['c' => $cat['id']]) as $g) {
                $groups[] = ['official' => CompetitionService::standings((int)$g['id']), 'live' => CompetitionService::standings((int)$g['id'], true)];
            }
        }
        return $this->publicView('public/standings', ['title' => t('nav.standings'), 'cats' => $cats, 'cat' => $cat, 'groups' => $groups, 'provisional' => ($r->query['view'] ?? '') === 'live']);
    }

    public function bracket(Request $r): Response
    {
        $ed = $this->ed($r);
        $cats = $ed ? EditionService::categories((int)$ed['id']) : [];
        $cat = $this->cat($r, $cats);
        return $this->publicView('public/bracket', ['title' => t('nav.bracket'), 'cats' => $cats, 'cat' => $cat, 'bracket' => $cat ? CompetitionService::bracket((int)$cat['id']) : []]);
    }

    public function teams(Request $r): Response
    {
        $ed = $this->ed($r);
        $cats = $ed ? EditionService::categories((int)$ed['id']) : [];
        $q = trim((string)($r->query['q'] ?? ''));
        $teams = [];
        if ($ed) {
            $p = ['e' => $ed['id']];
            $w = "t.edition_id = :e AND t.status = 'approved'";
            if ($q !== '' && mb_strlen($q) <= 60) {
                $w .= ' AND (t.name LIKE :q OR s.name LIKE :q)';
                $p['q'] = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper($q)) . '%';
            }
            $teams = DB::connection()->all("SELECT t.id, t.public_id, t.name, t.logo_path, t.home_colour, t.away_colour, t.category_id, s.name AS school, c.code AS cat_code FROM teams t JOIN schools s ON s.id = t.school_id JOIN categories c ON c.id = t.category_id WHERE $w ORDER BY c.sort_order, t.name", $p);
        }
        $open = (string)($r->query['team'] ?? '');
        $roster = [];
        foreach ($teams as $t) {
            if ($t['public_id'] === $open) {
                $roster = DB::connection()->all("SELECT p.jersey_home, p.jersey_away, p.classification, p.designation, p.position_primary, p.publish_consent, p.public_photo_path, i.full_name, i.public_id AS ipid FROM player_registrations p JOIN identities i ON i.id = p.identity_id WHERE p.team_id = :t AND p.status = 'approved' ORDER BY p.jersey_home", ['t' => $t['id']]);
            }
        }
        return $this->publicView('public/teams', ['title' => t('nav.teams'), 'teams' => $teams, 'cats' => $cats, 'q' => $q, 'open' => $open, 'roster' => $roster]);
    }

    public function player(Request $r): Response
    {
        $db = DB::connection();
        $i = $db->one('SELECT * FROM identities WHERE public_id = :p', ['p' => $r->params['pid']]) ?? throw new HttpException(404);
        $latest = $db->one("SELECT p.*, t.name AS team_name, t.logo_path, e.year FROM player_registrations p JOIN teams t ON t.id = p.team_id JOIN editions e ON e.id = p.edition_id WHERE p.identity_id = :i AND p.status = 'approved' AND e.is_published = 1 ORDER BY e.year DESC LIMIT 1", ['i' => $i['id']]);
        if (!$latest || !(int)$latest['publish_consent']) {
            throw new HttpException(404); // publication consent respected
        }
        return $this->publicView('public/player', ['title' => $i['full_name'], 'identity' => $i, 'reg' => $latest, 'career' => StatsService::career((int)$i['id'])]);
    }

    public function stats(Request $r): Response
    {
        $ed = $this->ed($r);
        $cats = $ed ? EditionService::categories((int)$ed['id']) : [];
        $cat = $this->cat($r, $cats);
        $rows = $cat ? array_values(StatsService::players((int)$cat['id'], null, ($r->query['view'] ?? '') !== 'live')) : [];
        $q = trim((string)($r->query['q'] ?? ''));
        if ($q !== '') {
            $rows = array_values(array_filter($rows, fn($x) => str_contains($x['full_name'], mb_strtoupper($q)) || str_contains($x['team_name'], mb_strtoupper($q))));
        }
        $sort = in_array($r->query['sort'] ?? '', ['goals', 'assists', 'apps', 'minutes', 'yellow', 'red'], true) ? $r->query['sort'] : 'goals';
        usort($rows, fn($a, $b) => [$b[$sort], $a['full_name']] <=> [$a[$sort], $b['full_name']]);
        return $this->publicView('public/stats', ['title' => t('nav.stats'), 'cats' => $cats, 'cat' => $cat, 'rows' => array_slice($rows, 0, 200), 'sort' => $sort, 'q' => $q, 'provisional' => ($r->query['view'] ?? '') === 'live']);
    }

    public function topScorers(Request $r): Response
    {
        $ed = $this->ed($r);
        $cats = $ed ? EditionService::categories((int)$ed['id']) : [];
        $cat = $this->cat($r, $cats);
        return $this->publicView('public/top_scorers', ['title' => t('nav.top_scorers'), 'cats' => $cats, 'cat' => $cat, 'rows' => $cat ? StatsService::topScorers((int)$cat['id'], false, 30) : [], 'scripts' => ['live.js']]);
    }

    public function awards(Request $r): Response
    {
        $ed = $this->ed($r);
        $cats = $ed ? EditionService::categories((int)$ed['id']) : [];
        $out = [];
        foreach ($cats as $c) {
            $out[] = ['cat' => $c, 'awards' => AwardService::list((int)$c['id'], true)];
        }
        return $this->publicView('public/awards', ['title' => t('nav.awards'), 'data' => $out]);
    }

    public function hallOfFame(Request $r): Response
    {
        $rows = DB::connection()->all("SELECT a.atype, a.division, a.value_text, e.year, e.name AS edition, c.code AS cat, t.name AS team, t.logo_path, i.full_name AS player FROM awards a JOIN editions e ON e.id = a.edition_id JOIN categories c ON c.id = a.category_id LEFT JOIN teams t ON t.id = a.team_id LEFT JOIN player_registrations p ON p.id = a.registration_id LEFT JOIN identities i ON i.id = p.identity_id WHERE a.status = 'published' AND e.is_published = 1 AND a.atype IN ('champion','golden_boot','mvp','golden_glove') ORDER BY e.year DESC, c.sort_order, a.division");
        return $this->publicView('public/hall_of_fame', ['title' => t('nav.hall_of_fame'), 'rows' => $rows]);
    }

    public function editions(Request $r): Response
    {
        $rows = [];
        foreach (EditionService::published() as $e) {
            $rows[] = $e + ['cats' => EditionService::categories((int)$e['id']), 'teams' => (int)DB::connection()->val("SELECT COUNT(*) FROM teams WHERE edition_id = :e AND status = 'approved'", ['e' => $e['id']])];
        }
        return $this->publicView('public/editions', ['title' => t('nav.past_editions'), 'rows' => $rows]);
    }

    public function registerInfo(Request $r): Response
    {
        $ed = EditionService::active();
        $cats = $ed ? EditionService::categories((int)$ed['id']) : [];
        $slots = [];
        foreach ($cats as $c) {
            $slots[$c['id']] = \App\Services\TeamService::slots($c);
        }
        $rules = $ed ? \App\Services\RulesService::for((int)$ed['id']) : \App\Services\RulesService::DEFAULTS;
        return $this->publicView('public/register_info', ['title' => t('nav.register_team'), 'ed' => $ed, 'cats' => $cats, 'slots' => $slots, 'rules' => $rules, 'window' => $ed ? EditionService::window((int)$ed['id'], 'team') : null]);
    }

    public function verifyCertificate(Request $r): Response
    {
        $cert = CertificateService::verify((string)$r->params['code']);
        return $this->publicView('public/certificate_verify', ['title' => t('cert.verify_title'), 'cert' => $cert]);
    }

    // ----------------------------------------------------------------- public JSON (cacheable, no personal data)

    public function apiLive(Request $r): Response
    {
        $ed = EditionService::current(isset($r->query['edition']) ? (string)$r->query['edition'] : null);
        if (!$ed) {
            return $this->json(['matches' => []]);
        }
        $db = DB::connection();
        $stamp = (string)$db->val("SELECT MAX(updated_at) FROM matches WHERE edition_id = :e", ['e' => $ed['id']]);
        $etag = '"' . md5($stamp . '|' . $ed['id'] . '|' . intdiv(time(), 5)) . '"';
        if (($r->header('If-None-Match') ?? '') === $etag) {
            $res = new Response();
            $res->status = 304;
            $res->headers['ETag'] = $etag;
            $res->headers['Cache-Control'] = 'public, max-age=5';
            return $res;
        }
        $rows = $db->all("SELECT id FROM matches WHERE edition_id = :e AND is_published = 1 AND (status IN ('first_half','half_time','second_half','penalty_shootout','interrupted') OR (updated_at > :since))", ['e' => $ed['id'], 'since' => gmdate('Y-m-d H:i:s', time() - 1800)]);
        $out = [];
        foreach ($rows as $row) {
            $s = MatchService::snapshot((int)$row['id'], false);
            unset($s['id']);
            $out[] = $s;
        }
        $res = $this->json(['server_ms' => now_ms(), 'matches' => $out]);
        $res->headers['ETag'] = $etag;
        $res->headers['Cache-Control'] = 'public, max-age=5';
        return $res;
    }

    public function apiMatch(Request $r): Response
    {
        $m = DB::connection()->one('SELECT id, version, is_published FROM matches WHERE public_id = :p', ['p' => $r->params['pid']]);
        if (!$m || !(int)$m['is_published']) {
            throw new HttpException(404);
        }
        $etag = '"m' . $m['version'] . '-' . intdiv(time(), 5) . '"';
        if (($r->header('If-None-Match') ?? '') === $etag) {
            $res = new Response();
            $res->status = 304;
            $res->headers['ETag'] = $etag;
            return $res;
        }
        $s = MatchService::snapshot((int)$m['id']);
        unset($s['id']);
        $res = $this->json($s);
        $res->headers['ETag'] = $etag;
        $res->headers['Cache-Control'] = 'public, max-age=4';
        return $res;
    }

    /** Admin-configurable theme colours as a tiny stylesheet (keeps the strict CSP: no inline styles). */
    public function themeCss(Request $r): Response
    {
        $hex = fn(string $k, string $d) => preg_match('/^#[0-9A-Fa-f]{6}$/', (string)SettingsService::get($k, $d)) ? (string)SettingsService::get($k, $d) : $d;
        $primary = $hex('theme_primary', '#0A3AA8');
        $accent = $hex('theme_accent', '#FFC72C');
        $css = ":root{--brand:$primary;--accent:$accent}\n";
        $res = new Response();
        $res->body = $css;
        $res->headers['Content-Type'] = 'text/css; charset=utf-8';
        $res->headers['Cache-Control'] = 'public, max-age=300';
        return $res;
    }
}
