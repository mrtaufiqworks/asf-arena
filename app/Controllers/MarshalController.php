<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuditService;
use App\Services\CaseService;
use App\Services\CheckinService;
use App\Services\DocumentService;
use App\Services\EditionService;
use App\Services\MatchService;
use App\Services\OutboxService;
use App\Services\PermissionService;
use App\Services\Policy;
use App\Services\ReportService;

/** Marshal operations (also used by Admins with match.operate_any / checkin permissions). */
final class MarshalController extends Controller
{
    public function dashboard(Request $r): Response
    {
        $u = $this->user();
        $ed = EditionService::active();
        $db = DB::connection();
        $any = PermissionService::has($u, 'match.operate_any');
        $where = $any ? 'm.edition_id = :e' : 'm.edition_id = :e AND m.id IN (SELECT match_id FROM marshal_assignments WHERE user_id = :u)';
        $p = $any ? ['e' => $ed['id'] ?? 0] : ['e' => $ed['id'] ?? 0, 'u' => $u['id']];
        $show = (string)($r->query['show'] ?? 'today');
        if ($show === 'today') {
            $from = kl_to_utc(kl_today() . ' 00:00');
            $to = kl_to_utc(kl_today() . ' 23:59');
            $where .= " AND ((m.scheduled_at BETWEEN :f AND :t) OR m.status IN ('first_half','half_time','second_half','penalty_shootout','interrupted','awaiting_result','disputed','full_time'))";
            $p['f'] = $from;
            $p['t'] = $to;
        } elseif ($show === 'open') {
            $where .= " AND m.status NOT IN ('finalized','walkover','cancelled')";
        }
        $rows = PublicController::matchRows($where, $p, 'm.scheduled_at, m.match_no', 300);
        $sessions = $ed ? $db->all("SELECT s.*, v.name AS venue FROM checkin_sessions s JOIN venues v ON v.id = s.venue_id WHERE s.edition_id = :e AND s.status = 'open' AND s.checkin_day = :d", ['e' => $ed['id'], 'd' => kl_today()]) : [];
        return $this->view('marshal/dashboard', ['title' => t('nav.my_matches'), 'rows' => $rows, 'show' => $show, 'sessions' => $sessions, 'any' => $any]);
    }

    // ------------------------------------------------------------ check-in

    public function checkin(Request $r): Response
    {
        $ed = $this->activeEdition();
        $db = DB::connection();
        return $this->view('marshal/checkin', [
            'title' => t('nav.checkin'),
            'venues' => $db->all('SELECT id, name FROM venues WHERE edition_id = :e ORDER BY name', ['e' => $ed['id']]),
            'sessions' => $db->all("SELECT s.*, v.name AS venue FROM checkin_sessions s JOIN venues v ON v.id = s.venue_id WHERE s.edition_id = :e AND s.checkin_day = :d ORDER BY s.id DESC", ['e' => $ed['id'], 'd' => kl_today()]),
            'canManual' => PermissionService::has($this->user(), 'checkin.manual'),
            'teams' => $db->all("SELECT id, name FROM teams WHERE edition_id = :e AND status = 'approved' ORDER BY name", ['e' => $ed['id']]),
            'stats' => $db->one("SELECT COUNT(*) AS n, SUM(CASE WHEN method = 'manual' THEN 1 ELSE 0 END) AS manual FROM attendance WHERE edition_id = :e AND checkin_day = :d", ['e' => $ed['id'], 'd' => kl_today()]),
        ]);
    }

    public function openSession(Request $r): Response
    {
        $d = $this->validate($r, ['venue_id' => 'required|int', 'closes_at' => 'required|datetime']);
        $id = CheckinService::open((int)$d['venue_id'], $d['closes_at']);
        return Response::redirect('/marshal/checkin/' . $id . '/display');
    }

    public function closeSession(Request $r): Response
    {
        CheckinService::close($this->idParam($r));
        return $this->back($r, 'checkin.session_closed_ok');
    }

    public function display(Request $r): Response
    {
        $s = CheckinService::session($this->idParam($r));
        return $this->view('marshal/qr_display', ['title' => t('checkin.qr_title'), 's' => $s, 'venue' => DB::connection()->val('SELECT name FROM venues WHERE id = :v', ['v' => $s['venue_id']]), 'scripts' => ['vendor/qrcode.js', 'qr.js'], 'bodyClass' => 'qr-mode'], 'layouts/bare');
    }

    /** Polled by the QR display (authenticated staff only); never cached. */
    public function token(Request $r): Response
    {
        $s = CheckinService::session($this->idParam($r));
        if (!CheckinService::isOpen($s)) {
            return $this->json(['open' => false]);
        }
        $tok = CheckinService::currentToken($s);
        $n = (int)DB::connection()->val('SELECT COUNT(*) FROM attendance WHERE session_id = :s', ['s' => $s['id']]);
        return $this->json(['open' => true, 'url' => \App\Core\Config::appUrl() . '/c/' . $tok['token'], 'expires_in' => $tok['expires_in'], 'rotate' => $tok['rotate'], 'count' => $n]);
    }

    public function manualSearch(Request $r): Response
    {
        $ed = $this->activeEdition();
        $team = $r->int('team_id');
        $q = trim((string)($r->query['q'] ?? ''));
        $p = ['e' => $ed['id'], 'd' => kl_today()];
        $w = "p.edition_id = :e AND p.status = 'approved'";
        if ($team) {
            $w .= ' AND p.team_id = :t';
            $p['t'] = $team;
        }
        if ($q !== '') {
            if (preg_match('/^\d{1,2}$/', $q)) {
                $w .= ' AND (p.jersey_home = :j OR p.jersey_away = :j)';
                $p['j'] = (int)$q;
            } else {
                $w .= ' AND i.full_name LIKE :q';
                $p['q'] = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper(mb_substr($q, 0, 60))) . '%';
            }
        }
        if (!$team && $q === '') {
            return $this->json(['rows' => []]);
        }
        $rows = DB::connection()->all("SELECT p.id, p.jersey_home, p.jersey_away, p.public_photo_path, p.photo_document_id, p.eligibility_status, i.full_name, t.name AS team, a.created_at AS checked_at FROM player_registrations p JOIN identities i ON i.id = p.identity_id JOIN teams t ON t.id = p.team_id LEFT JOIN attendance a ON a.registration_id = p.id AND a.checkin_day = :d WHERE $w ORDER BY t.name, p.jersey_home LIMIT 40", $p);
        return $this->json(['rows' => array_map(fn($x) => ['id' => (int)$x['id'], 'name' => $x['full_name'], 'team' => $x['team'], 'home' => (int)$x['jersey_home'], 'away' => (int)$x['jersey_away'], 'photo' => '/marshal/photo/' . (int)$x['id'], 'eligibility' => $x['eligibility_status'], 'checked' => $x['checked_at'] !== null], $rows)]);
    }

    public function manual(Request $r): Response
    {
        $d = $this->validate($r, ['registration_id' => 'required|int']);
        CheckinService::manual((int)$d['registration_id'], $this->reason($r));
        return $r->wantsJson() ? $this->json(['ok' => true, 'message' => t('checkin.success')]) : $this->back($r, 'checkin.success');
    }

    /** Approved photograph for physical identity verification (staff with match/check-in permission). */
    public function photo(Request $r): Response
    {
        $u = $this->user();
        if (!PermissionService::has($u, 'checkin.operate') && !PermissionService::has($u, 'match.operate') && !PermissionService::has($u, 'player.verify')) {
            throw new HttpException(403);
        }
        $reg = DB::connection()->one('SELECT p.* FROM player_registrations p WHERE p.id = :id', ['id' => $this->idParam($r)]) ?? throw new HttpException(404);
        if (!$reg['photo_document_id']) {
            throw new HttpException(404);
        }
        $doc = DocumentService::fetch((int)$reg['photo_document_id'], 'identity verification');
        $res = Response::download($doc['data'], 'photo.jpg', $doc['mime'], true);
        $res->headers['Cache-Control'] = 'private, max-age=600';
        return $res;
    }

    // ------------------------------------------------------------ match console

    public function console(Request $r): Response
    {
        $m = Policy::requireMatchOperator($this->user(), $this->idParam($r));
        return $this->view('marshal/console', ['title' => t('ui.match') . ' #' . $m['match_no'], 'm' => $m, 'scripts' => ['marshal.js'], 'bodyClass' => 'console-mode']);
    }

    public function matchReport(Request $r): Response
    {
        $m = Policy::requireMatchOperator($this->user(), $this->idParam($r));
        AuditService::log('report.match_report', 'match', $m['id']);
        return Response::download(ReportService::matchReport($m), 'match-report-' . $m['match_no'] . '.pdf', 'application/pdf', true);
    }

    public function matchSheet(Request $r): Response
    {
        $m = Policy::requireMatchOperator($this->user(), $this->idParam($r));
        return Response::download(ReportService::matchSheet($m), 'match-sheet-' . $m['match_no'] . '.pdf', 'application/pdf', true);
    }

    // ------------------------------------------------------------ incidents

    public function incidents(Request $r): Response
    {
        $u = $this->user();
        $ed = $this->activeEdition();
        $db = DB::connection();
        $any = PermissionService::has($u, 'match.operate_any');
        $matches = $db->all('SELECT m.id, m.match_no FROM matches m WHERE m.edition_id = :e' . ($any ? '' : ' AND m.id IN (SELECT match_id FROM marshal_assignments WHERE user_id = :u)') . ' ORDER BY m.match_no', $any ? ['e' => $ed['id']] : ['e' => $ed['id'], 'u' => $u['id']]);
        $mine = $db->all('SELECT i.*, m.match_no FROM incidents i LEFT JOIN matches m ON m.id = i.match_id WHERE i.reported_by = :u ORDER BY i.id DESC LIMIT 50', ['u' => $u['id']]);
        return $this->view('marshal/incidents', ['title' => t('nav.incidents'), 'matches' => $matches, 'mine' => $mine]);
    }

    public function incidentCreate(Request $r): Response
    {
        $u = $this->user();
        $d = $this->validate($r, ['match_id' => 'nullable|int', 'itype' => 'required|in:fighting,impersonation,unauthorized_participation,misconduct,rule_violation,abandonment,other', 'description' => 'required|string|min:10|max:4000']);
        $evidence = array_merge($this->uploads($r, 'evidence', 'document', 5, false), $this->uploads($r, 'video', 'video', 1, false));
        CaseService::reportIncident($d['match_id'] ?: null, $d['itype'], $d['description'], $evidence, (int)$u['id']);
        return $this->back($r, 'incident.reported');
    }
}
