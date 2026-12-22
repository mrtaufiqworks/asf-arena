<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\MatchService;
use App\Services\PermissionService;
use App\Services\Policy;
use App\Services\ShootoutService;
use App\Services\SubstitutionService;

/**
 * JSON API for the Marshal match console. Every call re-checks operator
 * authorization for the specific match (BOLA protection). The server is
 * authoritative for timer, scores, quotas and player states.
 */
final class MatchApiController extends Controller
{
    private function match(Request $r): array
    {
        return Policy::requireMatchOperator($this->user(), $this->idParam($r));
    }

    private function clientOp(Request $r): ?string
    {
        $c = (string)($r->body['client_op_id'] ?? '');
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $c) ? $c : null;
    }

    private function state(int $matchId): Response
    {
        return $this->json(['ok' => true, 'state' => $this->buildState($matchId)]);
    }

    public function console(Request $r): Response
    {
        $m = $this->match($r);
        $since = $r->int('v');
        if ($since && $since === (int)$m['version']) {
            return $this->json(['ok' => true, 'unchanged' => true, 'version' => (int)$m['version'], 'server_ms' => now_ms()]);
        }
        return $this->state((int)$m['id']);
    }

    public function buildState(int $matchId): array
    {
        $db = DB::connection();
        $m = MatchService::find($matchId);
        $u = $this->user();
        $snap = MatchService::snapshot($matchId, false);
        $teams = [];
        foreach (['home', 'away'] as $side) {
            $tid = $m[$side . '_team_id'] ? (int)$m[$side . '_team_id'] : null;
            if (!$tid) {
                $teams[$side] = null;
                continue;
            }
            $team = $db->one('SELECT id, name, home_colour, away_colour, logo_path FROM teams WHERE id = :t', ['t' => $tid]);
            $col = ($m[$side . '_jersey_set'] ?? 'home') === 'away' ? 'jersey_away' : 'jersey_home';
            $states = [];
            foreach ($db->all('SELECT * FROM match_player_states WHERE match_id = :m AND team_id = :t', ['m' => $matchId, 't' => $tid]) as $s) {
                $states[(int)$s['registration_id']] = $s;
            }
            $roster = [];
            foreach ($db->all("SELECT p.*, i.full_name FROM player_registrations p JOIN identities i ON i.id = p.identity_id WHERE p.team_id = :t AND p.status = 'approved' ORDER BY p.$col", ['t' => $tid]) as $p) {
                $st = $states[(int)$p['id']] ?? null;
                $avail = MatchService::availability($m, $p);
                $roster[] = [
                    'id' => (int)$p['id'], 'name' => $p['full_name'], 'n' => (int)$p[$col], 'photo' => '/marshal/photo/' . (int)$p['id'],
                    'state' => $st['state'] ?? ($avail['ok'] ? 'available' : 'unavailable'), 'started' => (bool)($st['started'] ?? false),
                    'gk' => (bool)($st['is_goalkeeper'] ?? false), 'locked' => (bool)($st['first_half_locked'] ?? $avail['first_half_locked']),
                    'reason' => $avail['ok'] ? null : t($avail['reason']), 'import' => $p['classification'] === 'import', 'captain' => $p['designation'] === 'captain',
                ];
            }
            $l = MatchService::currentLineup($matchId, $tid);
            $teams[$side] = [
                'id' => $tid, 'name' => $team['name'], 'colours' => [$team['home_colour'], $team['away_colour']], 'jersey_set' => $m[$side . '_jersey_set'],
                'lineup' => $l ? ['id' => (int)$l['id'], 'version' => (int)$l['version'], 'status' => $l['status'], 'players' => $l['players'], 'gk' => (int)$l['goalkeeper_registration_id'], 'note' => $l['decision_note']] : null,
                'roster' => $roster, 'quota' => in_array($m['status'], ['first_half', 'half_time', 'second_half', 'interrupted', 'penalty_shootout', 'awaiting_result', 'full_time'], true) ? SubstitutionService::quota($matchId, $tid) : null,
                'confirmed' => (bool)$db->val("SELECT 1 FROM result_confirmations WHERE match_id = :m AND team_id = :t AND result_version = :v AND decision = 'confirm'", ['m' => $matchId, 't' => $tid, 'v' => $m['result_version']]),
            ];
        }
        $events = $db->all("SELECT e.id, e.seq, e.etype, e.team_id, e.registration_id, e.related_registration_id, e.minute_display, e.status, e.note, e.meta_json FROM match_events e WHERE e.match_id = :m ORDER BY e.seq DESC LIMIT 200", ['m' => $matchId]);
        $subs = $db->all("SELECT id, team_id, kind, opportunity_no, status FROM substitution_opportunities WHERE match_id = :m AND status = 'committed' ORDER BY id DESC", ['m' => $matchId]);
        return [
            'id' => (int)$m['id'], 'no' => (int)$m['match_no'], 'stage' => $m['stage'], 'status' => $m['status'], 'version' => (int)$m['version'],
            'period' => (int)$m['period'], 'paused' => (bool)$m['is_paused'], 'half' => (int)$m['half_duration_s'], 'clock' => $snap['clock'],
            'score' => [(int)$m['home_score'], (int)$m['away_score']], 'so' => [$m['so_home'], $m['so_away']], 'interruption' => $m['interruption_reason'],
            'teams' => $teams, 'suggest' => $m['home_team_id'] && $m['away_team_id'] ? MatchService::suggestJerseys($m) : null,
            'events' => array_map(fn($e) => ['id' => (int)$e['id'], 'seq' => (int)$e['seq'], 'type' => $e['etype'], 'team' => $e['team_id'] ? (int)$e['team_id'] : null, 'reg' => $e['registration_id'] ? (int)$e['registration_id'] : null, 'rel' => $e['related_registration_id'] ? (int)$e['related_registration_id'] : null, 'min' => $e['minute_display'], 'status' => $e['status'], 'opp' => (json_decode((string)$e['meta_json'], true)['opportunity'] ?? null)], $events),
            'subs' => $subs, 'shootout' => ShootoutService::state($matchId),
            'can_admin' => PermissionService::has($u, 'match.admin'), 'confirmations_complete' => MatchService::confirmationsComplete($m),
            'server_ms' => now_ms(),
        ];
    }

    public function prepare(Request $r): Response
    {
        $m = $this->match($r);
        $d = $this->validate($r, ['home_set' => 'required|in:home,away', 'away_set' => 'required|in:home,away']);
        MatchService::prepare((int)$m['id'], $d['home_set'], $d['away_set']);
        return $this->state((int)$m['id']);
    }

    public function lineup(Request $r): Response
    {
        $m = $this->match($r);
        $d = $this->validate($r, ['team_id' => 'required|int', 'starters' => 'required|ids', 'goalkeeper' => 'required|int']);
        MatchService::submitLineup((int)$m['id'], (int)$d['team_id'], $d['starters'], (int)$d['goalkeeper']);
        return $this->state((int)$m['id']);
    }

    public function lineupTeammate(Request $r): Response
    {
        $m = $this->match($r);
        $d = $this->validate($r, ['lineup_id' => 'required|int', 'teammate_id' => 'required|int', 'reason' => 'required|string|min:3|max:255']);
        $l = DB::connection()->one('SELECT * FROM lineups WHERE id = :l AND match_id = :m', ['l' => $d['lineup_id'], 'm' => $m['id']]) ?? throw new HttpException(404);
        MatchService::decideLineup((int)$l['id'], true, $d['reason'], (int)$d['teammate_id']);
        return $this->state((int)$m['id']);
    }

    public function control(Request $r): Response
    {
        $m = $this->match($r);
        $action = (string)($r->body['action'] ?? '');
        $id = (int)$m['id'];
        switch ($action) {
            case 'kickoff': MatchService::kickOff($id); break;
            case 'pause': MatchService::pause($id); break;
            case 'resume': MatchService::resume($id); break;
            case 'end_period': MatchService::endPeriod($id); break;
            case 'second_half': MatchService::startSecondHalf($id); break;
            case 'interrupt': MatchService::interrupt($id, $this->reason($r)); break;
            case 'resume_interruption':
                $mins = isset($r->body['half_minutes']) && $r->body['half_minutes'] !== '' ? (int)$r->body['half_minutes'] : null;
                MatchService::resumeAfterInterruption($id, $mins, $this->reason($r));
                break;
            case 'finalize': MatchService::finalize($id, isset($r->body['reason']) ? (string)$r->body['reason'] : null); break;
            default: throw new HttpException(400);
        }
        return $this->state($id);
    }

    public function event(Request $r): Response
    {
        $m = $this->match($r);
        $d = $this->validate($r, ['type' => 'required|in:goal,own_goal,penalty_goal,penalty_missed,yellow,second_yellow,red,injury,misconduct', 'team_id' => 'required|int', 'registration_id' => 'required|int', 'related_id' => 'nullable|int', 'note' => 'nullable|string|max:255', 'leaves_field' => 'bool']);
        $note = $d['type'] === 'injury' && $d['leaves_field'] ? 'leaves_field' : ($d['note'] ?: null);
        MatchService::recordEvent((int)$m['id'], $d['type'], (int)$d['team_id'], (int)$d['registration_id'], $d['related_id'] ?: null, $this->clientOp($r), $note);
        return $this->state((int)$m['id']);
    }

    public function voidEvent(Request $r): Response
    {
        $m = $this->match($r);
        $d = $this->validate($r, ['event_id' => 'required|int']);
        if (!DB::connection()->val('SELECT 1 FROM match_events WHERE id = :e AND match_id = :m', ['e' => $d['event_id'], 'm' => $m['id']])) {
            throw new HttpException(404);
        }
        MatchService::voidEvent((int)$d['event_id'], $this->reason($r));
        return $this->state((int)$m['id']);
    }

    public function substitution(Request $r): Response
    {
        $m = $this->match($r);
        $d = $this->validate($r, ['team_id' => 'required|int', 'kind' => 'required|in:normal,injury,fill', 'reason' => 'nullable|string|max:255']);
        $pairs = [];
        foreach ((array)($r->body['pairs'] ?? []) as $p) {
            if (!is_array($p) || !isset($p['in']) || !preg_match('/^\d{1,12}$/', (string)$p['in']) || (isset($p['out']) && $p['out'] !== null && !preg_match('/^\d{1,12}$/', (string)$p['out']))) {
                throw new HttpException(422);
            }
            $pairs[] = ['in' => (int)$p['in'], 'out' => isset($p['out']) && $p['out'] !== null ? (int)$p['out'] : null];
        }
        if (!$pairs || count($pairs) > 11) {
            throw new HttpException(422);
        }
        SubstitutionService::commit((int)$m['id'], (int)$d['team_id'], $d['kind'], $pairs, $d['reason'] ?: null, $this->clientOp($r));
        return $this->state((int)$m['id']);
    }

    public function revertSub(Request $r): Response
    {
        $m = $this->match($r);
        $d = $this->validate($r, ['opportunity_id' => 'required|int']);
        if (!DB::connection()->val('SELECT 1 FROM substitution_opportunities WHERE id = :o AND match_id = :m', ['o' => $d['opportunity_id'], 'm' => $m['id']])) {
            throw new HttpException(404);
        }
        SubstitutionService::revert((int)$d['opportunity_id'], $this->reason($r));
        return $this->state((int)$m['id']);
    }

    public function shootout(Request $r): Response
    {
        $m = $this->match($r);
        $action = (string)($r->body['action'] ?? '');
        if ($action === 'start') {
            $d = $this->validate($r, ['first_team_id' => 'required|int']);
            ShootoutService::start((int)$m['id'], (int)$d['first_team_id']);
        } elseif ($action === 'kick') {
            $d = $this->validate($r, ['team_id' => 'required|int', 'registration_id' => 'required|int', 'scored' => 'bool']);
            ShootoutService::kick((int)$m['id'], (int)$d['team_id'], (int)$d['registration_id'], (bool)$d['scored'], $this->clientOp($r));
        } elseif ($action === 'void_last') {
            ShootoutService::voidLastKick((int)$m['id'], $this->reason($r));
        } else {
            throw new HttpException(400);
        }
        return $this->state((int)$m['id']);
    }
}
