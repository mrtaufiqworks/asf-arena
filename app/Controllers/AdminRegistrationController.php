<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\RuleException;
use App\Services\AccountService;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\DocumentService;
use App\Services\EditionService;
use App\Services\PaymentService;
use App\Services\PermissionService;
use App\Services\PlayerService;
use App\Services\RetentionService;
use App\Services\SchoolService;
use App\Services\TeamService;
use App\Validators\PlayerRules;

/** Captains, teams, players, documents, amendments and payments (Admin). */
final class AdminRegistrationController extends Controller
{
    public function captains(Request $r): Response
    {
        $status = in_array($r->query['status'] ?? '', ['pending_approval', 'pending_verification', 'active', 'rejected', 'suspended'], true) ? $r->query['status'] : 'pending_approval';
        $rows = DB::connection()->all("SELECT u.*, i.birth_year FROM users u LEFT JOIN identities i ON i.id = u.identity_id WHERE u.role = 'captain' AND u.status = :s ORDER BY u.created_at DESC LIMIT 300", ['s' => $status]);
        return $this->view('admin/captains', ['title' => t('nav.captains'), 'rows' => $rows, 'status' => $status]);
    }

    public function captainDecide(Request $r): Response
    {
        $d = $this->validate($r, ['decision' => 'required|in:approve,reject', 'reason' => 'nullable|string|max:255']);
        if ($d['decision'] === 'reject' && !$d['reason']) {
            throw new \App\Core\ValidationException(['reason' => ['val.reason_required']]);
        }
        AccountService::decideCaptain($this->idParam($r), $d['decision'] === 'approve', $d['reason'] ?: null);
        return $this->back($r, 'ui.done_ok');
    }

    public function captainPhoto(Request $r): Response
    {
        AuthService::requireStepUp();
        $u = DB::connection()->one("SELECT * FROM users WHERE id = :id AND role = 'captain'", ['id' => $this->idParam($r)]) ?? throw new HttpException(404);
        if (!$u['photo_document_id']) {
            throw new HttpException(404);
        }
        $doc = DocumentService::fetch((int)$u['photo_document_id'], 'captain approval');
        return Response::download($doc['data'], 'captain.jpg', $doc['mime'], true);
    }

    // ------------------------------------------------------------ teams

    public function teams(Request $r): Response
    {
        $ed = $this->activeEdition();
        $p = ['e' => $ed['id']];
        $w = 't.edition_id = :e';
        if (in_array($r->query['status'] ?? '', ['submitted', 'approved', 'waitlisted', 'rejected', 'withdrawn', 'cancelled', 'disqualified'], true)) {
            $w .= ' AND t.status = :s';
            $p['s'] = $r->query['status'];
        }
        if (in_array($r->query['squad'] ?? '', ['open', 'captain_confirmed', 'locked'], true)) {
            $w .= ' AND t.squad_status = :q';
            $p['q'] = $r->query['squad'];
        }
        $rows = DB::connection()->all("SELECT t.*, c.code AS cat, s.name AS school, (SELECT COUNT(*) FROM player_registrations p WHERE p.team_id = t.id AND p.status = 'approved') AS players FROM teams t JOIN categories c ON c.id = t.category_id JOIN schools s ON s.id = t.school_id WHERE $w ORDER BY c.sort_order, t.registration_seq", $p);
        foreach ($rows as &$row) {
            $row['pay'] = PaymentService::summary($row);
        }
        return $this->view('admin/teams', ['title' => t('nav.teams'), 'rows' => $rows, 'filters' => ['status' => $r->query['status'] ?? '', 'squad' => $r->query['squad'] ?? '']]);
    }

    public function team(Request $r): Response
    {
        $team = TeamService::find($this->idParam($r));
        $db = DB::connection();
        return $this->view('admin/team', [
            'title' => $team['name'], 'team' => $team, 'school' => SchoolService::name((int)$team['school_id']),
            'cat' => EditionService::category((int)$team['category_id']), 'pay' => PaymentService::summary($team),
            'roster' => PlayerService::teamRoster((int)$team['id']), 'issues' => PlayerService::squadIssues($team),
            'subs' => $db->all('SELECT ps.*, r.receipt_no FROM payment_submissions ps LEFT JOIN receipts r ON r.submission_id = ps.id WHERE ps.team_id = :t ORDER BY ps.id DESC', ['t' => $team['id']]),
            'fines' => $db->all('SELECT * FROM financial_penalties WHERE team_id = :t ORDER BY id DESC', ['t' => $team['id']]),
            'captain' => $team['captain_user_id'] ? $db->one('SELECT id, display_name, status FROM users WHERE id = :u', ['u' => $team['captain_user_id']]) : null,
            'ccr' => $db->all("SELECT c.*, u.display_name FROM captain_change_requests c JOIN users u ON u.id = c.new_user_id WHERE c.team_id = :t ORDER BY c.id DESC", ['t' => $team['id']]),
            'overrides' => $db->all('SELECT * FROM team_window_overrides WHERE team_id = :t ORDER BY id DESC', ['t' => $team['id']]),
        ]);
    }

    public function teamAction(Request $r): Response
    {
        $id = $this->idParam($r);
        $a = (string)($r->body['action'] ?? '');
        switch ($a) {
            case 'approve': TeamService::approve($id); break;
            case 'reject': TeamService::reject($id, $this->reason($r)); break;
            case 'withdrawn':
            case 'cancelled':
            case 'disqualified': TeamService::terminate($id, $a, $this->reason($r)); break;
            case 'approve_squad': PlayerService::approveSquad($id); break;
            case 'return_squad': PlayerService::rejectSquad($id, $this->reason($r)); break;
            case 'reopen':
                $d = $this->validate($r, ['wtype' => 'required|in:team,player,amendment,final_squad', 'until' => 'required|datetime']);
                TeamService::reopenWindow($id, $d['wtype'], $d['until'], $this->reason($r));
                break;
            case 'fine':
                if (!PermissionService::has($this->user(), 'payment.verify')) {
                    throw new HttpException(403);
                }
                $d = $this->validate($r, ['amount' => 'required|money']);
                PaymentService::addFine($id, (int)$d['amount'], $this->reason($r));
                break;
            case 'update':
                $d = $this->validate($r, ['name' => 'required|string|max:80', 'home_colour' => 'required|colour', 'away_colour' => 'required|colour', 'manager_name' => 'required|name', 'balance_deadline' => 'nullable|datetime']);
                TeamService::update($id, $d, $this->reason($r));
                break;
            case 'logo':
                $team = TeamService::find($id);
                $accepted = $this->upload($r, 'logo', 'logo');
                $path = DocumentService::publishImage('logos', $accepted);
                DB::connection()->update('teams', ['logo_path' => $path, 'updated_at' => now_utc()], 'id = :id', ['id' => $id]);
                DocumentService::unpublishImage($team['logo_path']);
                AuditService::log('team.logo_changed', 'team', $team['public_id'], ['reason' => $this->reason($r)]);
                break;
            case 'captain_change':
                $d = $this->validate($r, ['request_id' => 'required|int', 'decision' => 'required|in:approve,reject']);
                TeamService::decideCaptainChange((int)$d['request_id'], $d['decision'] === 'approve', $this->reason($r));
                break;
            default:
                throw new HttpException(400);
        }
        return $this->back($r, 'ui.done_ok');
    }

    /** Manual team registration by Admin (on behalf of an approved Captain account). */
    public function teamNewForm(Request $r): Response
    {
        $ed = $this->activeEdition();
        $db = DB::connection();
        $captains = $db->all("SELECT u.id, u.display_name, i.birth_year FROM users u JOIN identities i ON i.id = u.identity_id WHERE u.role = 'captain' AND u.status = 'active' AND u.id NOT IN (SELECT captain_user_id FROM teams WHERE edition_id = :e AND captain_key IS NOT NULL) ORDER BY u.display_name", ['e' => $ed['id']]);
        return $this->view('admin/team_new', ['title' => t('team.manual_register'), 'cats' => EditionService::categories((int)$ed['id']), 'captains' => $captains, 'hosts' => array_column($db->all("SELECT id, name FROM schools WHERE is_active = 1 AND school_type IN ('SBP','MRSM') ORDER BY name"), 'name', 'id'), 'idem' => random_token(16)]);
    }

    public function teamNew(Request $r): Response
    {
        $u = $this->user();
        $d = $this->validate($r, [
            'captain_user_id' => 'required|int', 'category_id' => 'required|int', 'school_id' => 'required|int', 'name' => 'required|string|max:80',
            'home_colour' => 'required|colour', 'away_colour' => 'required|colour', 'manager_name' => 'required|name', 'manager_phone' => 'required|phone',
            'captain_jersey_home' => 'required|jersey', 'captain_jersey_away' => 'required|jersey', 'captain_spm_year' => 'required|year',
            'pay_kind' => 'required|in:deposit,full', 'pay_method' => 'required|in:bank,qr', 'pay_reference' => 'nullable|string|max:80', 'idem' => 'required|regex:/^[A-Za-z0-9_-]{16,40}$/',
        ]);
        $captain = DB::connection()->one("SELECT * FROM users WHERE id = :id AND role = 'captain' AND status = 'active'", ['id' => $d['captain_user_id']]) ?? throw new HttpException(422);
        $evidence = $this->uploads($r, 'evidence', 'document', 5, false);
        $id = TeamService::register($d, $this->upload($r, 'logo', 'logo'), $evidence, $captain, 'admin', (int)$u['id']);
        return $this->redirect('/admin/teams/' . $id, 'team.submitted');
    }

    // ------------------------------------------------------------ players

    public function players(Request $r): Response
    {
        $ed = $this->activeEdition();
        $p = ['e' => $ed['id']];
        $w = "p.edition_id = :e AND p.status NOT IN ('removed','withdrawn')";
        if (in_array($r->query['status'] ?? '', ['submitted', 'approved', 'rejected', 'ineligible', 'draft'], true)) {
            $w .= ' AND p.status = :s';
            $p['s'] = $r->query['status'];
        }
        if ($r->int('team')) {
            $w .= ' AND p.team_id = :t';
            $p['t'] = $r->int('team');
        }
        $q = trim((string)($r->query['q'] ?? ''));
        if ($q !== '') {
            $w .= ' AND (i.full_name LIKE :q OR t.name LIKE :q)';
            $p['q'] = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_strtoupper(mb_substr($q, 0, 60))) . '%';
        }
        $page = max(1, $r->int('page', 1));
        $total = (int)DB::connection()->val("SELECT COUNT(*) FROM player_registrations p JOIN identities i ON i.id = p.identity_id JOIN teams t ON t.id = p.team_id WHERE $w", $p);
        $rows = DB::connection()->all("SELECT p.*, i.full_name, t.name AS team, (SELECT sync_status FROM identities x WHERE x.id = p.identity_id) AS id_sync FROM player_registrations p JOIN identities i ON i.id = p.identity_id JOIN teams t ON t.id = p.team_id WHERE $w ORDER BY p.created_at DESC LIMIT 50 OFFSET " . (($page - 1) * 50), $p);
        return $this->view('admin/players', ['title' => t('nav.players'), 'rows' => $rows, 'q' => $q, 'status' => $r->query['status'] ?? '', 'page' => $page, 'total' => $total, 'teams' => DB::connection()->all("SELECT id, name FROM teams WHERE edition_id = :e AND status IN ('submitted','approved') ORDER BY name", ['e' => $ed['id']]), 'team' => $r->int('team')]);
    }

    public function player(Request $r): Response
    {
        $reg = PlayerService::find($this->idParam($r));
        $db = DB::connection();
        $private = null;
        if (isset($r->query['reveal'])) {
            if (!PermissionService::has($this->user(), 'player.reveal_pii')) {
                throw new HttpException(403);
            }
            AuthService::requireStepUp();
            $private = PlayerService::privateDetails($reg);
            AuditService::log('player.pii_viewed', 'player_registration', $reg['public_id'], ['edition_id' => (int)$reg['edition_id'], 'reason' => 'admin verification']);
        }
        $identity = $db->one('SELECT * FROM identities WHERE id = :i', ['i' => $reg['identity_id']]);
        return $this->view('admin/player', [
            'title' => $identity['full_name'], 'reg' => $reg, 'identity' => $identity, 'private' => $private,
            'team' => TeamService::find((int)$reg['team_id']), 'school' => SchoolService::name($reg['original_school_id'] ? (int)$reg['original_school_id'] : null, $reg['original_school_text']),
            'docs' => $db->all("SELECT * FROM documents WHERE owner_type = 'player_registration' AND owner_id = :r AND deleted_at IS NULL", ['r' => $reg['id']]),
            'other' => $db->all("SELECT p.id, p.status, e.year, t.name FROM player_registrations p JOIN editions e ON e.id = p.edition_id JOIN teams t ON t.id = p.team_id WHERE p.identity_id = :i AND p.id <> :r ORDER BY e.year DESC", ['i' => $reg['identity_id'], 'r' => $reg['id']]),
            'consents' => $db->all('SELECT * FROM consents WHERE identity_id = :i AND edition_id = :e ORDER BY id', ['i' => $reg['identity_id'], 'e' => $reg['edition_id']]),
        ]);
    }

    public function playerAction(Request $r): Response
    {
        $id = $this->idParam($r);
        switch ((string)($r->body['action'] ?? '')) {
            case 'approve': PlayerService::approve($id); break;
            case 'reject': PlayerService::reject($id, $this->reason($r)); break;
            case 'remove': PlayerService::remove($id, $this->reason($r), true); break;
            case 'disqualify': PlayerService::disqualify($id, $this->reason($r)); break;
            case 'reevaluate': \App\Services\EligibilityService::refresh($id); break;
            default: throw new HttpException(400);
        }
        return $this->back($r, 'ui.done_ok');
    }

    /** Admin registers a player on behalf of a team (any window; still validated by the engine). */
    public function playerNewForm(Request $r): Response
    {
        $team = TeamService::find($this->idParam($r));
        return $this->view('captain/player_form', ['title' => t('player.add') . ' — ' . $team['name'], 'team' => $team, 'schools' => array_column(DB::connection()->all('SELECT id, name FROM schools WHERE is_active = 1 ORDER BY name'), 'name', 'id'), 'action' => '/admin/teams/' . $team['id'] . '/players', 'cancel' => '/admin/teams/' . $team['id'], 'mode' => 'new', 'reg' => null]);
    }

    public function playerNew(Request $r): Response
    {
        $team = TeamService::find($this->idParam($r));
        $d = $this->validate($r, PlayerRules::FULL);
        PlayerRules::checkSchool($d);
        $files = ['spm_cert' => $this->upload($r, 'spm_cert', 'document'), 'photo' => $this->upload($r, 'photo', 'image'), 'mykad_copy' => $this->upload($r, 'mykad_copy', 'document', false)];
        PlayerService::register($team, $d, $files, 'admin', (int)$this->user()['id']);
        return $this->redirect('/admin/teams/' . $team['id'], 'player.submitted');
    }

    /** Confidential document viewer: Admin only, step-up, audited. */
    public function document(Request $r): Response
    {
        if (!PermissionService::has($this->user(), 'document.view_confidential')) {
            throw new HttpException(403);
        }
        AuthService::requireStepUp();
        $doc = DocumentService::fetch($this->idParam($r), 'admin review');
        $res = Response::download($doc['data'], $doc['name'], $doc['mime'], true);
        $res->headers['Content-Security-Policy'] = "default-src 'none'; img-src 'self' data:; media-src 'self'; frame-ancestors 'none'";
        return $res;
    }

    public function documentAction(Request $r): Response
    {
        $id = $this->idParam($r);
        $a = (string)($r->body['action'] ?? '');
        if ($a === 'delete') {
            if (!PermissionService::has($this->user(), 'document.delete')) {
                throw new HttpException(403);
            }
            AuthService::requireStepUp();
            $reason = $this->reason($r);
            DB::connection()->tx(fn(DB $db) => DocumentService::delete($db, $id, $reason));
            \App\Services\OutboxService::flushPending();
        } elseif ($a === 'hold' || $a === 'release') {
            RetentionService::hold($id, $a === 'hold', $this->reason($r));
        } else {
            throw new HttpException(400);
        }
        return $this->back($r, 'ui.done_ok');
    }

    public function amendments(Request $r): Response
    {
        $ed = $this->activeEdition();
        $rows = DB::connection()->all("SELECT a.*, t.name AS team, i.full_name FROM player_amendments a JOIN teams t ON t.id = a.team_id LEFT JOIN player_registrations p ON p.id = a.registration_id LEFT JOIN identities i ON i.id = p.identity_id WHERE t.edition_id = :e ORDER BY a.status = 'pending' DESC, a.id DESC LIMIT 200", ['e' => $ed['id']]);
        return $this->view('admin/amendments', ['title' => t('nav.amendments'), 'rows' => $rows]);
    }

    public function amendmentDecide(Request $r): Response
    {
        $d = $this->validate($r, ['decision' => 'required|in:approve,reject']);
        PlayerService::decideAmendment($this->idParam($r), $d['decision'] === 'approve', $this->reason($r));
        return $this->back($r, 'ui.done_ok');
    }

    // ------------------------------------------------------------ payments

    public function payments(Request $r): Response
    {
        $ed = $this->activeEdition();
        $status = in_array($r->query['status'] ?? '', ['pending', 'approved', 'rejected'], true) ? $r->query['status'] : 'pending';
        $db = DB::connection();
        $rows = $db->all('SELECT ps.*, t.name AS team, r.receipt_no FROM payment_submissions ps JOIN teams t ON t.id = ps.team_id LEFT JOIN receipts r ON r.submission_id = ps.id WHERE t.edition_id = :e AND ps.status = :s ORDER BY ps.submitted_at LIMIT 300', ['e' => $ed['id'], 's' => $status]);
        foreach ($rows as &$row) {
            $row['docs'] = $db->all('SELECT d.id, d.mime, d.sync_status FROM payment_evidence pe JOIN documents d ON d.id = pe.document_id WHERE pe.submission_id = :s AND d.deleted_at IS NULL', ['s' => $row['id']]);
        }
        $refunds = $db->all('SELECT rf.*, t.name AS team FROM refunds rf JOIN teams t ON t.id = rf.team_id WHERE t.edition_id = :e ORDER BY rf.id DESC', ['e' => $ed['id']]);
        return $this->view('admin/payments', ['title' => t('nav.payments'), 'rows' => $rows, 'status' => $status, 'refunds' => $refunds]);
    }

    public function paymentDecide(Request $r): Response
    {
        $d = $this->validate($r, ['decision' => 'required|in:approve,reject', 'reason' => 'nullable|string|max:255']);
        if ($d['decision'] === 'approve') {
            PaymentService::approve($this->idParam($r), $d['reason'] ?: null);
        } else {
            PaymentService::reject($this->idParam($r), $this->reason($r));
        }
        return $this->back($r, 'ui.done_ok');
    }

    public function fineWaive(Request $r): Response
    {
        PaymentService::waiveFine($this->idParam($r), $this->reason($r));
        return $this->back($r, 'ui.done_ok');
    }

    public function refundProcessed(Request $r): Response
    {
        PaymentService::markRefundProcessed($this->idParam($r), $this->reason($r));
        return $this->back($r, 'ui.done_ok');
    }

    public function receipt(Request $r): Response
    {
        $rc = DB::connection()->one('SELECT * FROM receipts WHERE submission_id = :s', ['s' => $this->idParam($r)]) ?? throw new HttpException(404);
        return Response::download(\App\Services\ReportService::receipt($rc), 'receipt-' . $rc['receipt_no'] . '.pdf', 'application/pdf', true);
    }
}
