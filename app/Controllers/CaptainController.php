<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\RuleException;
use App\Services\AuditService;
use App\Services\CaseService;
use App\Services\CheckinService;
use App\Services\DisciplineService;
use App\Services\DocumentService;
use App\Services\EditionService;
use App\Services\MatchService;
use App\Services\OutboxService;
use App\Services\PaymentService;
use App\Services\PlayerService;
use App\Services\Policy;
use App\Services\ProtestService;
use App\Services\ReportService;
use App\Services\RulesService;
use App\Services\TeamService;
use App\Validators\PlayerRules;

/** Captain area — every query is scoped to the Captain's own team (Policy). */
final class CaptainController extends Controller
{
    private function team(): array
    {
        return Policy::captainTeam($this->user());
    }

    private function teamOrNull(): ?array
    {
        $u = $this->user();
        return TeamService::forCaptain((int)$u['id']);
    }

    private function schools(): array
    {
        $rows = DB::connection()->all('SELECT id, name, school_type FROM schools WHERE is_active = 1 ORDER BY name');
        $out = [];
        foreach ($rows as $s) {
            $out[$s['id']] = $s['name'];
        }
        return $out;
    }

    public function dashboard(Request $r): Response
    {
        $u = $this->user();
        $ed = EditionService::active();
        $team = $this->teamOrNull();
        $data = ['title' => t('nav.dashboard'), 'ed' => $ed, 'team' => $team, 'u' => $u];
        if ($team) {
            $db = DB::connection();
            $roster = PlayerService::teamRoster((int)$team['id']);
            $data['pay'] = PaymentService::summary($team);
            $data['roster_counts'] = ['total' => count($roster), 'approved' => count(array_filter($roster, fn($x) => $x['status'] === 'approved')), 'imports' => count(array_filter($roster, fn($x) => $x['classification'] === 'import' && $x['status'] !== 'removed')), 'pending' => count(array_filter($roster, fn($x) => in_array($x['status'], ['submitted', 'draft', 'rejected', 'ineligible'], true)))];
            $data['issues'] = PlayerService::squadIssues($team);
            $data['rules'] = RulesService::for((int)$team['edition_id'], (int)$team['category_id']);
            $data['checked'] = (int)$db->val('SELECT COUNT(*) FROM attendance WHERE team_id = :t AND checkin_day = :d', ['t' => $team['id'], 'd' => kl_today()]);
            $data['upcoming'] = \App\Controllers\PublicController::matchRows("(m.home_team_id = :t OR m.away_team_id = :t) AND m.status NOT IN ('finalized','walkover','cancelled')", ['t' => $team['id']], 'm.scheduled_at', 5);
            $data['lineups'] = $db->all("SELECT l.*, m.match_no FROM lineups l JOIN matches m ON m.id = l.match_id WHERE l.team_id = :t AND l.status = 'submitted'", ['t' => $team['id']]);
            $data['results'] = $db->all("SELECT m.* FROM matches m WHERE (m.home_team_id = :t OR m.away_team_id = :t) AND m.status = 'awaiting_result' AND NOT EXISTS (SELECT 1 FROM result_confirmations rc WHERE rc.match_id = m.id AND rc.team_id = :t AND rc.result_version = m.result_version)", ['t' => $team['id']]);
            $data['windows'] = [];
            foreach (EditionService::WINDOWS as $w) {
                $data['windows'][$w] = ['open' => EditionService::windowOpen((int)$team['edition_id'], $w, (int)$team['id']), 'row' => EditionService::window((int)$team['edition_id'], $w)];
            }
        } elseif ($ed) {
            $data['slots'] = [];
            foreach (EditionService::categories((int)$ed['id']) as $c) {
                $data['slots'][] = ['cat' => $c, 's' => TeamService::slots($c)];
            }
            $data['team_window_open'] = EditionService::windowOpen((int)$ed['id'], 'team');
        }
        return $this->view('captain/dashboard', $data);
    }

    // ------------------------------------------------------------ team registration

    public function teamForm(Request $r): Response
    {
        $u = $this->user();
        if ($this->teamOrNull()) {
            return Response::redirect('/captain/team');
        }
        $ed = $this->activeEdition();
        $identity = DB::connection()->one('SELECT birth_year FROM identities WHERE id = :i', ['i' => $u['identity_id']]);
        $cats = array_filter(EditionService::categories((int)$ed['id']), fn($c) => (int)$c['birth_year'] === (int)($identity['birth_year'] ?? 0));
        $hosts = DB::connection()->all("SELECT id, name FROM schools WHERE is_active = 1 AND school_type IN ('SBP','MRSM') ORDER BY name");
        $rules = RulesService::for((int)$ed['id']);
        return $this->view('captain/team_register', ['title' => t('team.register'), 'cats' => $cats, 'hosts' => array_column($hosts, 'name', 'id'), 'rules' => $rules, 'open' => EditionService::windowOpen((int)$ed['id'], 'team'), 'bank' => (string)setting('bank_details', ''), 'qr' => (string)setting('payment_qr_path', ''), 'idem' => random_token(16)]);
    }

    public function teamRegister(Request $r): Response
    {
        $u = $this->user();
        $d = $this->validate($r, [
            'category_id' => 'required|int', 'school_id' => 'required|int', 'name' => 'required|string|min:2|max:80',
            'home_colour' => 'required|colour', 'away_colour' => 'required|colour', 'manager_name' => 'required|name', 'manager_phone' => 'required|phone',
            'captain_jersey_home' => 'required|jersey', 'captain_jersey_away' => 'required|jersey', 'captain_spm_year' => 'required|year',
            'pay_kind' => 'required|in:deposit,full', 'pay_method' => 'required|in:bank,qr', 'pay_reference' => 'nullable|string|max:80',
            'idem' => 'required|regex:/^[A-Za-z0-9_-]{16,40}$/', 'declare_rules' => 'accepted', 'declare_payment' => 'accepted', 'declare_no_withdrawal' => 'accepted',
        ]);
        $cat = EditionService::category((int)$d['category_id']);
        if ((int)$cat['edition_id'] !== (int)$this->activeEdition()['id']) {
            throw new HttpException(422);
        }
        $logo = $this->upload($r, 'logo', 'logo');
        $evidence = $this->uploads($r, 'evidence', 'document', 5);
        TeamService::register($d, $logo, $evidence, $u);
        return $this->redirect('/captain', 'team.submitted');
    }

    public function teamShow(Request $r): Response
    {
        $team = $this->team();
        return $this->view('captain/team', ['title' => t('nav.my_team'), 'team' => $team, 'school' => \App\Services\SchoolService::name((int)$team['school_id']), 'phone' => TeamService::managerPhone($team), 'requests' => DB::connection()->all('SELECT * FROM captain_change_requests WHERE team_id = :t ORDER BY id DESC', ['t' => $team['id']])]);
    }

    public function teamUpdate(Request $r): Response
    {
        $team = $this->team();
        $d = $this->validate($r, ['manager_name' => 'required|name', 'manager_phone' => 'required|phone', 'home_colour' => 'required|colour', 'away_colour' => 'required|colour']);
        if (in_array($team['squad_status'], ['locked', 'approved'], true) && ($d['home_colour'] !== $team['home_colour'] || $d['away_colour'] !== $team['away_colour'])) {
            throw new RuleException('team.colours_locked');
        }
        TeamService::update((int)$team['id'], ['manager_name' => $d['manager_name'], 'home_colour' => $d['home_colour'], 'away_colour' => $d['away_colour']], 'captain update');
        TeamService::setManagerPhone((int)$team['id'], $d['manager_phone']);
        return $this->back($r, 'ui.saved');
    }

    public function captainChange(Request $r): Response
    {
        $team = $this->team();
        $d = $this->validate($r, ['new_email' => 'required|email', 'reason' => 'required|string|min:5|max:255']);
        TeamService::requestCaptainChange((int)$team['id'], $d['new_email'], $d['reason']);
        return $this->back($r, 'team.captain_change_sent');
    }

    // ------------------------------------------------------------ payments

    public function payments(Request $r): Response
    {
        $team = $this->team();
        $db = DB::connection();
        return $this->view('captain/payments', [
            'title' => t('nav.payments'), 'team' => $team, 'sum' => PaymentService::summary($team),
            'subs' => $db->all('SELECT ps.*, r.id AS receipt_id, r.receipt_no FROM payment_submissions ps LEFT JOIN receipts r ON r.submission_id = ps.id WHERE ps.team_id = :t ORDER BY ps.id DESC', ['t' => $team['id']]),
            'fines' => $db->all('SELECT * FROM financial_penalties WHERE team_id = :t ORDER BY id DESC', ['t' => $team['id']]),
            'ledger' => $db->all('SELECT * FROM ledger_entries WHERE team_id = :t ORDER BY id', ['t' => $team['id']]),
            'bank' => (string)setting('bank_details', ''), 'qr' => (string)setting('payment_qr_path', ''), 'idem' => random_token(16),
        ]);
    }

    public function paymentSubmit(Request $r): Response
    {
        $u = $this->user();
        $team = $this->team();
        $d = $this->validate($r, ['kind' => 'required|in:deposit,full,balance,fine', 'amount' => 'required|money', 'method' => 'required|in:bank,qr', 'reference' => 'nullable|string|max:80', 'fine_id' => 'nullable|int', 'idem' => 'required|regex:/^[A-Za-z0-9_-]{16,40}$/']);
        $evidence = $this->uploads($r, 'evidence', 'document', 5);
        $relatedType = null;
        $relatedId = null;
        if ($d['kind'] === 'fine') {
            $fine = DB::connection()->one("SELECT * FROM financial_penalties WHERE id = :f AND team_id = :t AND status = 'outstanding'", ['f' => (int)$d['fine_id'], 't' => $team['id']]) ?? throw new HttpException(404);
            $relatedType = 'fine';
            $relatedId = (int)$fine['id'];
        }
        DB::connection()->tx(fn(DB $db) => PaymentService::submit($db, (int)$team['id'], $d['kind'], (int)$d['amount'], $d['method'], $d['reference'], $evidence, (int)$u['id'], $d['idem'], $relatedType, $relatedId));
        OutboxService::flushPending();
        return $this->back($r, 'payment.submitted');
    }

    public function receipt(Request $r): Response
    {
        $team = $this->team();
        $rc = DB::connection()->one('SELECT * FROM receipts WHERE id = :id AND team_id = :t', ['id' => $this->idParam($r), 't' => $team['id']]) ?? throw new HttpException(404);
        return Response::download(ReportService::receipt($rc), 'receipt-' . $rc['receipt_no'] . '.pdf', 'application/pdf', true);
    }

    // ------------------------------------------------------------ squad & players

    public function squad(Request $r): Response
    {
        $team = $this->team();
        $db = DB::connection();
        $e = (int)$team['edition_id'];
        $newInvite = $_SESSION['new_invite'] ?? null;
        unset($_SESSION['new_invite']);
        return $this->view('captain/squad', [
            'title' => t('nav.squad'), 'team' => $team, 'roster' => PlayerService::teamRoster((int)$team['id']),
            'issues' => PlayerService::squadIssues($team), 'rules' => RulesService::for($e, (int)$team['category_id']),
            'invites' => $db->all('SELECT * FROM player_invitations WHERE team_id = :t ORDER BY id DESC LIMIT 30', ['t' => $team['id']]),
            'amendments' => $db->all('SELECT * FROM player_amendments WHERE team_id = :t ORDER BY id DESC LIMIT 30', ['t' => $team['id']]),
            'canAdd' => $this->canAdd($team), 'finalOpen' => EditionService::windowOpen($e, 'final_squad', (int)$team['id']),
            'playerOpen' => EditionService::windowOpen($e, 'player', (int)$team['id']), 'newInvite' => $newInvite,
        ]);
    }

    private function canAdd(array $team): bool
    {
        try {
            PlayerService::assertCanAddPlayers($team);
            return true;
        } catch (RuleException) {
            return false;
        }
    }

    public function playerForm(Request $r): Response
    {
        $team = $this->team();
        PlayerService::assertCanAddPlayers($team);
        return $this->view('captain/player_form', ['title' => t('player.add'), 'team' => $team, 'schools' => $this->schools(), 'action' => '/captain/players', 'mode' => 'new', 'reg' => null]);
    }

    public function playerCreate(Request $r): Response
    {
        $u = $this->user();
        $team = $this->team();
        $d = $this->validate($r, PlayerRules::FULL);
        PlayerRules::checkSchool($d);
        $files = ['spm_cert' => $this->upload($r, 'spm_cert', 'document'), 'photo' => $this->upload($r, 'photo', 'image'), 'mykad_copy' => $this->upload($r, 'mykad_copy', 'document', false)];
        PlayerService::register($team, $d, $files, 'captain', (int)$u['id']);
        return $this->redirect('/captain/squad', 'player.submitted');
    }

    public function playerShow(Request $r): Response
    {
        $u = $this->user();
        $reg = Policy::captainRegistration($u, $this->idParam($r));
        $reveal = isset($r->query['reveal']);
        $private = null;
        if ($reveal) {
            \App\Services\AuthService::requireStepUp();
            $private = PlayerService::privateDetails($reg);
            AuditService::log('player.pii_viewed', 'player_registration', $reg['public_id'], ['edition_id' => (int)$reg['edition_id'], 'reason' => 'captain own team']);
        }
        $identity = DB::connection()->one('SELECT full_name FROM identities WHERE id = :i', ['i' => $reg['identity_id']]);
        return $this->view('captain/player_show', ['title' => $identity['full_name'], 'reg' => $reg, 'name' => $identity['full_name'], 'private' => $private, 'school' => \App\Services\SchoolService::name($reg['original_school_id'] ? (int)$reg['original_school_id'] : null, $reg['original_school_text'])]);
    }

    public function playerEditForm(Request $r): Response
    {
        $u = $this->user();
        $reg = Policy::captainRegistration($u, $this->idParam($r));
        if (!in_array($reg['status'], ['rejected', 'draft'], true)) {
            throw new RuleException('player.not_editable');
        }
        $mode = $reg['status'] === 'draft' ? 'self' : 'edit';
        return $this->view('captain/player_form', ['title' => t($mode === 'self' ? 'player.complete_self' : 'player.correct'), 'team' => $this->team(), 'schools' => $this->schools(), 'action' => '/captain/players/' . $reg['id'] . '/edit', 'mode' => $mode, 'reg' => $reg]);
    }

    public function playerEdit(Request $r): Response
    {
        $u = $this->user();
        $reg = Policy::captainRegistration($u, $this->idParam($r));
        $files = ['spm_cert' => $this->upload($r, 'spm_cert', 'document', $reg['status'] === 'draft'), 'photo' => $this->upload($r, 'photo', 'image', $reg['status'] === 'draft'), 'mykad_copy' => $this->upload($r, 'mykad_copy', 'document', false)];
        if ($reg['status'] === 'draft') {
            $d = $this->validate($r, PlayerRules::captainSelf());
            PlayerService::completeDraft((int)$reg['id'], $d, array_filter($files), (int)$u['id']);
        } else {
            $d = $this->validate($r, PlayerRules::resubmit());
            PlayerRules::checkSchool($d);
            PlayerService::resubmit((int)$reg['id'], $d, array_filter($files), (int)$u['id']);
        }
        return $this->redirect('/captain/squad', 'player.submitted');
    }

    public function playerRemove(Request $r): Response
    {
        $u = $this->user();
        $reg = Policy::captainRegistration($u, $this->idParam($r));
        PlayerService::remove((int)$reg['id'], $this->reason($r), false);
        return $this->back($r, 'player.removed');
    }

    public function inviteCreate(Request $r): Response
    {
        $u = $this->user();
        $team = $this->team();
        $d = $this->validate($r, ['label' => 'nullable|string|max:80']);
        $token = PlayerService::createInvitation($team, (string)$d['label'], (int)$u['id']);
        $_SESSION['new_invite'] = Config::appUrl() . '/join/' . $token; // shown once
        return $this->back($r, 'invite.created');
    }

    public function inviteRevoke(Request $r): Response
    {
        $team = $this->team();
        PlayerService::revokeInvitation($this->idParam($r), (int)$team['id']);
        unset($_SESSION['new_invite']);
        return $this->back($r, 'invite.revoked');
    }

    public function squadConfirm(Request $r): Response
    {
        PlayerService::captainConfirmSquad($this->team());
        return $this->back($r, 'squad.confirmed');
    }

    public function amendment(Request $r): Response
    {
        $u = $this->user();
        $team = $this->team();
        $d = $this->validate($r, ['type' => 'required|in:jersey,contact,position,add_player,remove_player', 'registration_id' => 'nullable|int', 'reason' => 'required|string|min:3|max:255', 'home' => 'nullable|jersey', 'away' => 'nullable|jersey', 'primary' => 'nullable|in:GK,DF,MF,FW', 'secondary' => 'nullable|in:GK,DF,MF,FW', 'phone' => 'nullable|phone', 'email' => 'nullable|email', 'emergency_name' => 'nullable|name', 'emergency_phone' => 'nullable|phone']);
        $payload = match ($d['type']) {
            'jersey' => ['home' => $d['home'], 'away' => $d['away']],
            'position' => ['primary' => $d['primary'], 'secondary' => $d['secondary']],
            'contact' => array_filter(['phone' => $d['phone'], 'email' => $d['email'], 'emergency_name' => $d['emergency_name'], 'emergency_phone' => $d['emergency_phone']]),
            default => [],
        };
        if ($d['type'] === 'jersey' && ($d['home'] === '' || $d['away'] === '' || $d['home'] === null || $d['away'] === null)) {
            throw new \App\Core\ValidationException(['home' => ['val.required']]);
        }
        PlayerService::requestAmendment($team, $d['registration_id'] ?: null, $d['type'], $payload, $d['reason'], (int)$u['id']);
        return $this->back($r, 'amendment.sent');
    }

    // ------------------------------------------------------------ attendance & matches

    public function attendance(Request $r): Response
    {
        $team = $this->team();
        return $this->view('captain/attendance', ['title' => t('nav.attendance'), 'rows' => CheckinService::teamStatus((int)$team['id'], kl_today()), 'scripts' => ['captain.js']]);
    }

    public function attendanceApi(Request $r): Response
    {
        $team = $this->team();
        $rows = CheckinService::teamStatus((int)$team['id'], kl_today());
        return $this->json(['day' => kl_today(), 'rows' => array_map(fn($x) => ['id' => (int)$x['id'], 'jersey' => (int)$x['jersey_home'], 'name' => $x['full_name'], 'checked' => $x['checked_at'] !== null, 'at' => $x['checked_at'] ? kl($x['checked_at'], 'H:i') : null], $rows)]);
    }

    public function matches(Request $r): Response
    {
        $team = $this->team();
        $rows = \App\Controllers\PublicController::matchRows('(m.home_team_id = :t OR m.away_team_id = :t)', ['t' => $team['id']]);
        return $this->view('captain/matches', ['title' => t('nav.matches'), 'rows' => $rows]);
    }

    public function match(Request $r): Response
    {
        [$m, $team] = Policy::captainMatchTeam($this->user(), $this->idParam($r));
        $lineup = MatchService::currentLineup((int)$m['id'], (int)$team['id']);
        $names = [];
        if ($lineup) {
            [$ph, $p] = DB::in($lineup['players'] ?: [0], 'r');
            $col = MatchService::teamSide($m, (int)$team['id']) === 'home' ? ($m['home_jersey_set'] === 'away' ? 'jersey_away' : 'jersey_home') : ($m['away_jersey_set'] === 'away' ? 'jersey_away' : 'jersey_home');
            $names = DB::connection()->all("SELECT p.id, p.$col AS jersey, i.full_name FROM player_registrations p JOIN identities i ON i.id = p.identity_id WHERE p.id IN ($ph) ORDER BY p.$col", $p);
        }
        $confirmed = DB::connection()->one('SELECT * FROM result_confirmations WHERE match_id = :m AND team_id = :t AND result_version = :v', ['m' => $m['id'], 't' => $team['id'], 'v' => $m['result_version']]);
        $rules = RulesService::for((int)$m['edition_id'], (int)$m['category_id']);
        $completed = $m['ended_at'] ?? $m['finalized_at'];
        $protestOpen = $completed && strtotime($completed . ' UTC') + 60 * (int)$rules['protest_deadline_minutes'] > time();
        $protest = DB::connection()->one('SELECT * FROM protests WHERE match_id = :m AND team_id = :t', ['m' => $m['id'], 't' => $team['id']]);
        return $this->view('captain/match', ['title' => t('ui.match') . ' #' . $m['match_no'], 'm' => $m, 'team' => $team, 'snap' => MatchService::snapshot((int)$m['id']), 'lineup' => $lineup, 'names' => $names, 'confirmed' => $confirmed, 'protestOpen' => $protestOpen && !$protest, 'protest' => $protest, 'rules' => $rules, 'idem' => random_token(16)]);
    }

    public function lineupDecision(Request $r): Response
    {
        $d = $this->validate($r, ['decision' => 'required|in:confirm,reject', 'note' => 'nullable|string|max:255']);
        MatchService::decideLineup($this->idParam($r), $d['decision'] === 'confirm', $d['note'] ?: null);
        return $this->back($r, $d['decision'] === 'confirm' ? 'lineup.confirmed' : 'lineup.rejected');
    }

    public function resultDecision(Request $r): Response
    {
        [$m, $team] = Policy::captainMatchTeam($this->user(), $this->idParam($r));
        $d = $this->validate($r, ['decision' => 'required|in:confirm,dispute', 'reason' => 'nullable|string|max:255']);
        MatchService::confirmResult((int)$m['id'], (int)$team['id'], $d['decision'], $d['reason'] ?: null);
        return $this->back($r, $d['decision'] === 'confirm' ? 'result.confirmed' : 'result.disputed');
    }

    public function protest(Request $r): Response
    {
        $u = $this->user();
        [$m, $team] = Policy::captainMatchTeam($u, $this->idParam($r));
        $d = $this->validate($r, ['reason' => 'required|string|min:10|max:2000', 'method' => 'required|in:bank,qr', 'reference' => 'nullable|string|max:80', 'idem' => 'required|regex:/^[A-Za-z0-9_-]{16,40}$/']);
        $fee = $this->uploads($r, 'fee_evidence', 'document', 3);
        $evidence = array_merge($this->uploads($r, 'evidence', 'document', 5, false), $this->uploads($r, 'video', 'video', 1, false));
        ProtestService::submit($team, (int)$m['id'], $d['reason'], $d['method'], $d['reference'], $fee, $evidence, (int)$u['id'], $d['idem']);
        return $this->back($r, 'protest.submitted');
    }

    public function discipline(Request $r): Response
    {
        $team = $this->team();
        $db = DB::connection();
        return $this->view('captain/discipline', ['title' => t('nav.discipline'), 'd' => DisciplineService::teamDiscipline((int)$team['id']), 'appeals' => $db->all('SELECT * FROM appeals WHERE team_id = :t ORDER BY id DESC', ['t' => $team['id']]), 'protests' => $db->all('SELECT p.*, m.match_no FROM protests p JOIN matches m ON m.id = p.match_id WHERE p.team_id = :t ORDER BY p.id DESC', ['t' => $team['id']])]);
    }

    public function appeal(Request $r): Response
    {
        $u = $this->user();
        $team = $this->team();
        $d = $this->validate($r, ['suspension_id' => 'required|int', 'reason' => 'required|string|min:10|max:2000']);
        CaseService::appeal($team, (int)$d['suspension_id'], $d['reason'], (int)$u['id']);
        return $this->back($r, 'appeal.submitted');
    }

    public function reports(Request $r): Response
    {
        $this->team();
        return $this->view('captain/reports', ['title' => t('nav.reports'), 'codes' => ['players', 'alumni', 'imports', 'payments_deposit', 'payments_full', 'outstanding', 'attendance', 'first_eleven', 'substitutions', 'discipline', 'suspensions', 'fixtures', 'results', 'player_stats', 'standings']]);
    }

    public function report(Request $r): Response
    {
        $u = $this->user();
        $team = $this->team();
        $code = (string)$r->params['code'];
        $fmt = (string)($r->query['format'] ?? 'pdf');
        $scope = ReportService::scopeFor($u, $code);
        $rep = ReportService::build($code, (int)$team['edition_id'], in_array($code, ['standings', 'player_stats'], true) ? (int)$team['category_id'] : null, in_array($code, ['standings'], true) ? null : $scope);
        AuditService::log('report.export', 'report', $code, ['edition_id' => (int)$team['edition_id'], 'after' => ['format' => $fmt]]);
        return ReportService::render($rep, $fmt, EditionService::find((int)$team['edition_id'])['name']);
    }

    public function teamSheet(Request $r): Response
    {
        $team = $this->team();
        return Response::download(ReportService::teamSheet($team), 'team-sheet.pdf', 'application/pdf', true);
    }
}
