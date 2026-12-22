<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;
use App\Services\AwardService;
use App\Services\CaseService;
use App\Services\CompetitionService;
use App\Services\DisciplineService;
use App\Services\EditionService;
use App\Services\IdentityService;
use App\Services\MatchService;
use App\Services\PermissionService;
use App\Services\ProtestService;
use App\Services\StatsService;

/** Groups, fixtures, scheduling, knockout, match administration, discipline and awards. */
final class AdminCompetitionController extends Controller
{
    private function category(Request $r): ?array
    {
        $ed = $this->activeEdition();
        $cats = EditionService::categories((int)$ed['id']);
        $id = $r->int('cat');
        foreach ($cats as $c) {
            if ((int)$c['id'] === $id) {
                return $c;
            }
        }
        return $cats[0] ?? null;
    }

    public function competition(Request $r): Response
    {
        $ed = $this->activeEdition();
        $cat = $this->category($r);
        $groups = $standings = [];
        $unassigned = [];
        if ($cat) {
            $groups = CompetitionService::groupsWithTeams((int)$cat['id']);
            foreach ($groups as $g) {
                $standings[$g['id']] = CompetitionService::standings((int)$g['id']);
            }
            $unassigned = DB::connection()->all("SELECT id, name FROM teams WHERE category_id = :c AND status = 'approved' AND id NOT IN (SELECT team_id FROM group_memberships) ORDER BY name", ['c' => $cat['id']]);
        }
        return $this->view('admin/competition', ['title' => t('nav.competition'), 'cats' => EditionService::categories((int)$ed['id']), 'cat' => $cat, 'groups' => $groups, 'standings' => $standings, 'unassigned' => $unassigned, 'bracket' => $cat ? CompetitionService::bracket((int)$cat['id']) : []]);
    }

    public function competitionAction(Request $r): Response
    {
        $cat = $this->category($r) ?? throw new HttpException(404);
        $cid = (int)$cat['id'];
        switch ((string)($r->body['action'] ?? '')) {
            case 'ensure_groups': CompetitionService::ensureGroups($cid); break;
            case 'auto_draw': CompetitionService::ensureGroups($cid); CompetitionService::autoDraw($cid); break;
            case 'assign':
                $d = $this->validate($r, ['team_id' => 'required|int', 'group_id' => 'nullable|int']);
                CompetitionService::ensureGroups($cid);
                CompetitionService::assignTeam($cid, (int)$d['team_id'], $d['group_id'] ?: null);
                break;
            case 'fixtures': flash('info', t('comp.fixtures_created', ['n' => CompetitionService::generateGroupFixtures($cid)])); break;
            case 'knockout': flash('info', t('comp.knockout_created', ['n' => CompetitionService::generateKnockout($cid)])); break;
            case 'resolve': CompetitionService::resolveBracket($cid); break;
            case 'lots':
                $d = $this->validate($r, ['group_id' => 'required|int', 'team_ids' => 'required|ids']);
                CompetitionService::drawLots((int)$d['group_id'], $d['team_ids'], $this->reason($r));
                break;
            case 'deduct':
                $d = $this->validate($r, ['team_id' => 'required|int', 'points' => 'required|int|between:1,30']);
                CompetitionService::deductPoints((int)$d['team_id'], (int)$d['points'], $this->reason($r));
                break;
            default: throw new HttpException(400);
        }
        return $this->back($r, 'ui.done_ok');
    }

    // ------------------------------------------------------------ matches & schedule

    public function matches(Request $r): Response
    {
        $ed = $this->activeEdition();
        $db = DB::connection();
        $w = 'm.edition_id = :e';
        $p = ['e' => $ed['id']];
        $status = (string)($r->query['status'] ?? '');
        if ($status === 'live') {
            $w .= " AND m.status IN ('first_half','half_time','second_half','penalty_shootout')";
        } elseif ($status === 'attention') {
            $w .= " AND m.status IN ('disputed','interrupted','abandoned','awaiting_result')";
        } elseif ($status === 'unscheduled') {
            $w .= ' AND m.scheduled_at IS NULL';
        }
        if ($r->int('cat')) {
            $w .= ' AND m.category_id = :c';
            $p['c'] = $r->int('cat');
        }
        $rows = PublicController::matchRows($w, $p, 'COALESCE(m.scheduled_at, \'9999\'), m.match_no', 500);
        $assign = [];
        foreach ($db->all('SELECT ma.match_id, u.display_name FROM marshal_assignments ma JOIN users u ON u.id = ma.user_id JOIN matches m ON m.id = ma.match_id WHERE m.edition_id = :e', ['e' => $ed['id']]) as $a) {
            $assign[$a['match_id']][] = $a['display_name'];
        }
        $fields = [];
        foreach ($db->all('SELECT f.id, f.name, v.name AS venue FROM fields f JOIN venues v ON v.id = f.venue_id WHERE v.edition_id = :e AND f.is_active = 1 ORDER BY v.name, f.code', ['e' => $ed['id']]) as $f) {
            $fields[] = ['id' => $f['id'], 'label' => $f['venue'] . ' · ' . $f['name']];
        }
        $marshals = $db->all("SELECT id, display_name FROM users WHERE role IN ('marshal','admin','super_admin') AND status = 'active' ORDER BY role, display_name");
        return $this->view('admin/matches', ['title' => t('nav.matches'), 'rows' => $rows, 'assign' => $assign, 'fields' => array_column($fields, 'label', 'id'), 'marshals' => array_column($marshals, 'display_name', 'id'), 'status' => $status, 'cats' => EditionService::categories((int)$ed['id']), 'cat' => $r->int('cat')]);
    }

    public function schedule(Request $r): Response
    {
        $d = $this->validate($r, ['field_id' => 'nullable|int', 'scheduled_at' => 'required|datetime', 'reason' => 'nullable|string|max:255']);
        $warn = CompetitionService::schedule($this->idParam($r), $d['field_id'] ?: null, $d['scheduled_at'], (string)$d['reason']);
        foreach ($warn as $w) {
            flash('info', t($w));
        }
        return $this->back($r, 'ui.saved');
    }

    public function autoSchedule(Request $r): Response
    {
        $ed = $this->activeEdition();
        $d = $this->validate($r, ['start_at' => 'required|datetime', 'slot_minutes' => 'required|int|between:20,180', 'field_ids' => 'required|ids']);
        $n = CompetitionService::autoSchedule((int)$ed['id'], $d['start_at'], $d['field_ids'], (int)$d['slot_minutes']);
        flash('info', t('comp.scheduled_n', ['n' => $n]));
        return $this->back($r);
    }

    public function assignMarshal(Request $r): Response
    {
        $d = $this->validate($r, ['user_id' => 'required|int', 'remove' => 'bool']);
        if ($d['remove']) {
            CompetitionService::unassignMarshal($this->idParam($r), (int)$d['user_id']);
        } else {
            CompetitionService::assignMarshal($this->idParam($r), (int)$d['user_id']);
        }
        return $this->back($r, 'ui.saved');
    }

    public function match(Request $r): Response
    {
        $m = MatchService::find($this->idParam($r));
        $db = DB::connection();
        return $this->view('admin/match', [
            'title' => t('ui.match') . ' #' . $m['match_no'], 'm' => $m, 'snap' => MatchService::snapshot((int)$m['id']),
            'conf' => $db->all('SELECT rc.*, t.name AS team, u.display_name FROM result_confirmations rc JOIN teams t ON t.id = rc.team_id JOIN users u ON u.id = rc.user_id WHERE rc.match_id = :m ORDER BY rc.id', ['m' => $m['id']]),
            'protests' => $db->all('SELECT p.*, t.name AS team FROM protests p JOIN teams t ON t.id = p.team_id WHERE p.match_id = :m', ['m' => $m['id']]),
            'incidents' => $db->all('SELECT * FROM incidents WHERE match_id = :m', ['m' => $m['id']]),
            'marshals' => $db->all('SELECT u.id, u.display_name FROM marshal_assignments ma JOIN users u ON u.id = ma.user_id WHERE ma.match_id = :m', ['m' => $m['id']]),
            'events' => $db->all('SELECT e.*, i.full_name FROM match_events e LEFT JOIN player_registrations p ON p.id = e.registration_id LEFT JOIN identities i ON i.id = p.identity_id WHERE e.match_id = :m ORDER BY e.seq', ['m' => $m['id']]),
        ]);
    }

    public function matchAction(Request $r): Response
    {
        $id = $this->idParam($r);
        $m = MatchService::find($id);
        $a = (string)($r->body['action'] ?? '');
        switch ($a) {
            case 'walkover':
                $d = $this->validate($r, ['absent' => 'required|in:home,away,both']);
                MatchService::walkover($id, $d['absent'] === 'both' ? null : (int)$m[$d['absent'] . '_team_id'], $d['absent'] === 'both', $this->reason($r));
                break;
            case 'decision':
                $d = $this->validate($r, ['home_score' => 'required|int|between:0,99', 'away_score' => 'required|int|between:0,99', 'winner' => 'nullable|in:home,away']);
                MatchService::adminDecision($id, (int)$d['home_score'], (int)$d['away_score'], $d['winner'] ? (int)$m[$d['winner'] . '_team_id'] : null, $this->reason($r));
                break;
            case 'finalize': MatchService::finalize($id, $this->reason($r)); break;
            case 'reopen':
                AuthService::requireStepUp();
                MatchService::reopen($id, $this->reason($r));
                break;
            case 'exception_confirm':
                $d = $this->validate($r, ['side' => 'required|in:home,away']);
                MatchService::confirmResult($id, (int)$m[$d['side'] . '_team_id'], 'confirm', $this->reason($r), true);
                break;
            case 'return_to_awaiting':
                \App\Core\DB::connection()->update('matches', ['status' => 'awaiting_result', 'result_version' => (int)$m['result_version'] + 1, 'version' => (int)$m['version'] + 1, 'updated_at' => now_utc()], "id = :id AND status = 'disputed'", ['id' => $id]);
                \App\Services\AuditService::log('match.dispute_returned', 'match', $id, ['reason' => $this->reason($r)]);
                break;
            case 'abandon': MatchService::abandon($id, $this->reason($r)); break;
            case 'postponed':
            case 'cancelled':
            case 'scheduled': MatchService::setStatus($id, $a, $this->reason($r)); break;
            case 'pairing':
                $d = $this->validate($r, ['home_source' => 'required|string|max:10', 'away_source' => 'required|string|max:10']);
                CompetitionService::setPairing($id, $d['home_source'], $d['away_source'], $this->reason($r));
                break;
            case 'publish':
                \App\Core\DB::connection()->update('matches', ['is_published' => (int)!$m['is_published'], 'version' => (int)$m['version'] + 1, 'updated_at' => now_utc()], 'id = :id', ['id' => $id]);
                break;
            default: throw new HttpException(400);
        }
        return $this->back($r, 'ui.done_ok');
    }

    // ------------------------------------------------------------ discipline & cases

    public function discipline(Request $r): Response
    {
        $ed = $this->activeEdition();
        $db = DB::connection();
        return $this->view('admin/discipline', [
            'title' => t('nav.discipline'),
            'susp' => $db->all("SELECT s.*, i.full_name, t.name AS team FROM suspensions s JOIN player_registrations p ON p.id = s.registration_id JOIN identities i ON i.id = p.identity_id JOIN teams t ON t.id = s.team_id WHERE s.edition_id = :e AND s.status IN ('active','served','overturned') ORDER BY s.status = 'active' DESC, s.id DESC LIMIT 300", ['e' => $ed['id']]),
            'appeals' => $db->all("SELECT a.*, t.name AS team, i.full_name FROM appeals a JOIN teams t ON t.id = a.team_id JOIN suspensions s ON s.id = a.suspension_id JOIN player_registrations p ON p.id = s.registration_id JOIN identities i ON i.id = p.identity_id WHERE t.edition_id = :e ORDER BY a.status = 'under_review' DESC, a.id DESC", ['e' => $ed['id']]),
            'protests' => $db->all("SELECT p.*, t.name AS team, m.match_no FROM protests p JOIN teams t ON t.id = p.team_id JOIN matches m ON m.id = p.match_id WHERE m.edition_id = :e ORDER BY p.id DESC", ['e' => $ed['id']]),
            'incidents' => $db->all("SELECT i.*, m.match_no, u.display_name FROM incidents i LEFT JOIN matches m ON m.id = i.match_id JOIN users u ON u.id = i.reported_by WHERE i.edition_id = :e ORDER BY i.status = 'open' DESC, i.id DESC", ['e' => $ed['id']]),
            'blacklists' => $db->all("SELECT b.*, i.full_name, s.name AS school FROM blacklists b LEFT JOIN identities i ON i.id = b.identity_id LEFT JOIN schools s ON s.id = b.school_id ORDER BY b.id DESC LIMIT 100"),
            'evidence' => $db->all("SELECT ce.*, d.mime FROM case_evidence ce JOIN documents d ON d.id = ce.document_id WHERE d.deleted_at IS NULL"),
            'players' => $db->all("SELECT p.id, p.jersey_home, i.full_name, t.name AS team FROM player_registrations p JOIN identities i ON i.id = p.identity_id JOIN teams t ON t.id = p.team_id WHERE p.edition_id = :e AND p.status IN ('approved','ineligible') ORDER BY t.name, p.jersey_home", ['e' => $ed['id']]),
        ]);
    }

    public function disciplineAction(Request $r): Response
    {
        $a = (string)($r->body['action'] ?? '');
        switch ($a) {
            case 'suspend':
                $d = $this->validate($r, ['registration_id' => 'required|int', 'matches' => 'required|int|between:1,50', 'incident_id' => 'nullable|int']);
                DisciplineService::adminSuspend((int)$d['registration_id'], (int)$d['matches'], $this->reason($r), $d['incident_id'] ?: null);
                break;
            case 'overturn':
                $d = $this->validate($r, ['suspension_id' => 'required|int']);
                DisciplineService::overturn((int)$d['suspension_id'], $this->reason($r));
                break;
            case 'appeal':
                $d = $this->validate($r, ['id' => 'required|int', 'decision' => 'required|in:upheld,rejected']);
                CaseService::decideAppeal((int)$d['id'], $d['decision'] === 'upheld', $this->reason($r));
                break;
            case 'protest':
                $d = $this->validate($r, ['id' => 'required|int', 'decision' => 'required|in:upheld,rejected']);
                ProtestService::decide((int)$d['id'], $d['decision'] === 'upheld', $this->reason($r));
                break;
            case 'incident_close':
                $d = $this->validate($r, ['id' => 'required|int']);
                CaseService::closeIncident((int)$d['id'], $this->reason($r));
                break;
            case 'blacklist':
                $d = $this->validate($r, ['registration_id' => 'nullable|int', 'school_id' => 'nullable|int', 'ends_at' => 'required|datetime']);
                $identity = $d['registration_id'] ? (int)\App\Services\PlayerService::find((int)$d['registration_id'])['identity_id'] : null;
                DisciplineService::blacklist($identity, $d['school_id'] ?: null, $this->reason($r), $d['ends_at']);
                break;
            case 'blacklist_revoke':
                $d = $this->validate($r, ['id' => 'required|int']);
                DisciplineService::revokeBlacklist((int)$d['id'], $this->reason($r));
                break;
            default: throw new HttpException(400);
        }
        return $this->back($r, 'ui.done_ok');
    }

    // ------------------------------------------------------------ awards

    public function awards(Request $r): Response
    {
        $ed = $this->activeEdition();
        $cat = $this->category($r);
        $db = DB::connection();
        return $this->view('admin/awards', [
            'title' => t('nav.awards'), 'cats' => EditionService::categories((int)$ed['id']), 'cat' => $cat,
            'awards' => $cat ? AwardService::list((int)$cat['id'], false) : [],
            'scorers' => $cat ? StatsService::topScorers((int)$cat['id'], true, 10) : [],
            'gk' => $cat ? StatsService::goalkeeperRecords((int)$cat['id']) : [],
            'fair' => $cat ? AwardService::fairPlayTable((int)$cat['id']) : [],
            'players' => $cat ? $db->all("SELECT p.id, p.jersey_home, i.full_name, t.name AS team FROM player_registrations p JOIN identities i ON i.id = p.identity_id JOIN teams t ON t.id = p.team_id WHERE p.category_id = :c AND p.status = 'approved' ORDER BY t.name, p.jersey_home", ['c' => $cat['id']]) : [],
            'teams' => $cat ? $db->all("SELECT id, name FROM teams WHERE category_id = :c AND status = 'approved' ORDER BY name", ['c' => $cat['id']]) : [],
        ]);
    }

    public function awardsAction(Request $r): Response
    {
        $cat = $this->category($r) ?? throw new HttpException(404);
        switch ((string)($r->body['action'] ?? '')) {
            case 'compute':
                foreach (AwardService::compute((int)$cat['id']) as $note) {
                    flash('info', t($note));
                }
                break;
            case 'decide':
                $d = $this->validate($r, ['atype' => 'required|in:champion,runner_up,third_place,golden_boot,golden_glove,mvp,fair_play', 'division' => 'nullable|in:legend,master,amateur', 'team_id' => 'nullable|int', 'registration_id' => 'nullable|int']);
                AwardService::decide((int)$cat['id'], $d['atype'], $d['division'] ?: null, $d['team_id'] ?: null, $d['registration_id'] ?: null, $this->reason($r));
                break;
            case 'publish':
            case 'unpublish':
                $d = $this->validate($r, ['award_id' => 'required|int']);
                AwardService::publish((int)$d['award_id'], $r->body['action'] === 'publish');
                break;
            default: throw new HttpException(400);
        }
        return $this->back($r, 'ui.done_ok');
    }
}
