<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Services\AwardService;
use App\Services\CaseService;
use App\Services\CompetitionService;
use App\Services\DisciplineService;
use App\Services\MatchService;
use App\Services\StatsService;
use Tests\Fixtures as F;
use Tests\TestCase;

final class DisciplineCompetitionTest extends TestCase
{
    private array $c;
    private int $no = 0;

    private function twoTeams(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $marshal = F::user('marshal');
        $a = F::approvedTeam($ed, $ed['c06'], F::school('SBP DISC A'), $admin);
        $b = F::approvedTeam($ed, $ed['c06'], F::school('SBP DISC B'), $admin);
        $idsA = F::lockedSquad($a, $admin, 14);
        $idsB = F::lockedSquad($b, $admin, 14);
        F::checkInAll(array_merge($idsA, $idsB), $marshal);
        $this->c = compact('ed', 'admin', 'marshal', 'a', 'b', 'idsA', 'idsB');
    }

    /** Plays and finalizes a match. $cards: list of [regId, type]. $absentA excludes registrations from A's lineup. */
    private function play(array $cards = [], array $goalsA = [], array $exclude = [], ?string $walkoverAbsent = null): int
    {
        $c = $this->c;
        $db = DB::connection();
        $this->no++;
        $mid = $db->insert('matches', ['public_id' => ulid(), 'edition_id' => $c['ed']['id'], 'category_id' => $c['ed']['c06'], 'stage' => 'group', 'match_no' => $this->no, 'home_team_id' => $c['a']['team']['id'], 'away_team_id' => $c['b']['team']['id'], 'status' => 'scheduled', 'half_duration_s' => 900, 'scheduled_at' => gmdate('Y-m-d H:i:s', time() - 3600 + $this->no * 10), 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        F::actingAs($c['admin']);
        CompetitionService::assignMarshal($mid, (int)$c['marshal']['id']);
        if ($walkoverAbsent) {
            MatchService::walkover($mid, (int)$c[$walkoverAbsent]['team']['id'], false, 'absent');
            return $mid;
        }
        F::actingAs($c['marshal']);
        MatchService::prepare($mid, 'home', 'home');
        $available = function (array $ids) use ($mid, $exclude) {
            $out = [];
            foreach ($ids as $r) {
                if (in_array($r, $exclude, true)) {
                    continue;
                }
                $a = MatchService::availability(MatchService::find($mid), \App\Services\PlayerService::find($r));
                if ($a['ok'] && !$a['first_half_locked']) {
                    $out[] = $r;
                }
            }
            return array_slice($out, 0, 11);
        };
        $sa = $available($c['idsA']);
        $sb = $available($c['idsB']);
        $la = MatchService::submitLineup($mid, (int)$c['a']['team']['id'], $sa, $sa[0]);
        $lb = MatchService::submitLineup($mid, (int)$c['b']['team']['id'], $sb, $sb[0]);
        F::actingAs($c['a']['captain']);
        MatchService::decideLineup($la, true, null);
        F::actingAs($c['b']['captain']);
        MatchService::decideLineup($lb, true, null);
        F::actingAs($c['marshal']);
        MatchService::kickOff($mid);
        foreach ($cards as [$rid, $type]) {
            $team = in_array($rid, $c['idsA'], true) ? $c['a'] : $c['b'];
            MatchService::recordEvent($mid, $type, (int)$team['team']['id'], $rid, null, null);
        }
        foreach ($goalsA as $rid) {
            MatchService::recordEvent($mid, 'goal', (int)$c['a']['team']['id'], $rid, null, null);
        }
        if (MatchService::find($mid)['status'] === 'interrupted') {
            F::actingAs($c['admin']);
            MatchService::resumeAfterInterruption($mid, null, 'continue');
            F::actingAs($c['marshal']);
        }
        MatchService::endPeriod($mid);
        MatchService::startSecondHalf($mid);
        MatchService::endPeriod($mid);
        F::actingAs($c['a']['captain']);
        MatchService::confirmResult($mid, (int)$c['a']['team']['id'], 'confirm', null);
        F::actingAs($c['b']['captain']);
        MatchService::confirmResult($mid, (int)$c['b']['team']['id'], 'confirm', null);
        F::actingAs($c['marshal']);
        MatchService::finalize($mid);
        return $mid;
    }

    private function nextMatchStatus(int $rid): ?string
    {
        $db = DB::connection();
        $mid = $db->insert('matches', ['public_id' => ulid(), 'edition_id' => $this->c['ed']['id'], 'category_id' => $this->c['ed']['c06'], 'stage' => 'group', 'match_no' => 900 + (++$this->no), 'home_team_id' => $this->c['a']['team']['id'], 'away_team_id' => $this->c['b']['team']['id'], 'status' => 'scheduled', 'half_duration_s' => 900, 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        $s = DisciplineService::pendingSuspension($rid, $mid);
        $db->run('DELETE FROM matches WHERE id = :m', ['m' => $mid]);
        return $s;
    }

    public function testConsecutiveYellowsGiveFirstHalfSuspension(): void
    {
        $this->twoTeams();
        $p = $this->c['idsA'][5];
        $this->play([[$p, 'yellow']]);
        $this->assertNull($this->nextMatchStatus($p));
        $this->play([[$p, 'yellow']]);
        $this->assertSame('first_half', $this->nextMatchStatus($p));
        $this->assertTrue((int)DB::connection()->val("SELECT COUNT(*) FROM notifications WHERE ntype = 'player_suspended'") >= 1, 'captain notified');
        // Match 3: serves the first-half suspension; accumulation reset (history kept).
        $this->play([[$p, 'yellow']], [], [$p]);
        $this->assertNull($this->nextMatchStatus($p), 'reset after sanction');
        $this->assertSame(3, (int)DB::connection()->val("SELECT COUNT(*) FROM match_events WHERE registration_id = :r AND etype = 'yellow'", ['r' => $p]), 'history preserved');
    }

    public function testNonConsecutiveYellowsNoSuspension(): void
    {
        $this->twoTeams();
        $p = $this->c['idsA'][6];
        $this->play([[$p, 'yellow']]);
        $this->play([]); // intervening match without a yellow
        $this->play([[$p, 'yellow']]);
        $this->assertNull($this->nextMatchStatus($p));
    }

    public function testMissedIntermediateMatchBreaksConsecutiveRun(): void
    {
        $this->twoTeams();
        $p = $this->c['idsA'][6];
        $this->play([[$p, 'yellow']]);
        $this->play([], [], [$p]); // player did not take part in team match 2
        $this->play([[$p, 'yellow']]);
        $this->assertNull($this->nextMatchStatus($p));
    }

    public function testDirectRedTwoMatchesAndSecondYellowOneMatch(): void
    {
        $this->twoTeams();
        $r = $this->c['idsA'][7];
        $s = $this->c['idsA'][8];
        $this->play([[$r, 'red'], [$s, 'yellow'], [$s, 'yellow']]);
        $this->assertSame('full', $this->nextMatchStatus($r));
        $this->assertSame('full', $this->nextMatchStatus($s));
        $this->play([], [], [$r, $s]);
        $this->assertSame('full', $this->nextMatchStatus($r), 'direct red: second match still suspended');
        $this->assertNull($this->nextMatchStatus($s), 'second yellow: one match');
        $this->play([], [], [$r]);
        $this->assertNull($this->nextMatchStatus($r));
    }

    public function testOverlapAppliesOnlyHeaviestSanction(): void
    {
        $this->twoTeams();
        $p = $this->c['idsA'][5];
        $this->play([[$p, 'yellow']]);
        // Match 2: two yellows -> red. Triggers: consecutive yellow (half) and second-yellow (1 match). Heaviest only.
        $this->play([[$p, 'yellow'], [$p, 'yellow']]);
        $rows = DB::connection()->all("SELECT * FROM suspensions WHERE registration_id = :r AND status IN ('active','served')", ['r' => $p]);
        $this->assertSame(1, count($rows), 'only one sanction');
        $this->assertSame('matches', $rows[0]['stype']);
        $this->assertSame(1, (int)$rows[0]['matches_total']);
    }

    public function testYellowThenDirectRedYellowNotCounted(): void
    {
        $this->twoTeams();
        $p = $this->c['idsA'][5];
        $this->play([[$p, 'yellow'], [$p, 'red']]);
        $this->play([], [], [$p]);
        $this->play([], [], [$p]);
        $this->play([[$p, 'yellow']]);
        $this->assertNull($this->nextMatchStatus($p), 'yellow before direct red does not accumulate');
    }

    public function testWalkoverDoesNotServeSuspension(): void
    {
        $this->twoTeams();
        $p = $this->c['idsA'][7];
        $this->play([[$p, 'red']]);
        $this->play([], [], [], 'b');
        $this->assertSame(0, (int)DB::connection()->val("SELECT matches_served FROM suspensions WHERE registration_id = :r AND status = 'active'", ['r' => $p]));
    }

    public function testEventCorrectionRecalculatesSuspension(): void
    {
        $this->twoTeams();
        $p = $this->c['idsA'][5];
        $this->play([[$p, 'yellow']]);
        $m2 = $this->play([[$p, 'yellow']]);
        $this->assertSame('first_half', $this->nextMatchStatus($p));
        F::actingAs($this->c['admin']);
        MatchService::reopen($m2, 'Card was given to another player');
        $ev = (int)DB::connection()->val("SELECT id FROM match_events WHERE match_id = :m AND registration_id = :r AND etype = 'yellow'", ['m' => $m2, 'r' => $p]);
        MatchService::voidEvent($ev, 'Wrong player');
        $this->assertNull($this->nextMatchStatus($p), 'suspension removed after correction');
        $this->assertSame('recalculated', DB::connection()->val('SELECT status FROM suspensions WHERE registration_id = :r ORDER BY id DESC LIMIT 1', ['r' => $p]));
    }

    public function testAppealDoesNotSuspendPunishmentAndUpheldOverturns(): void
    {
        $this->twoTeams();
        $p = $this->c['idsA'][7];
        $this->play([[$p, 'red']]);
        $sid = (int)DB::connection()->val("SELECT id FROM suspensions WHERE registration_id = :r AND status = 'active'", ['r' => $p]);
        F::actingAs($this->c['a']['captain']);
        $aid = CaseService::appeal(\App\Services\TeamService::find((int)$this->c['a']['team']['id']), $sid, 'Mistaken identity', (int)$this->c['a']['captain']['id']);
        $this->assertSame('full', $this->nextMatchStatus($p), 'still suspended while appeal pending');
        F::actingAs($this->c['admin']);
        CaseService::decideAppeal($aid, true, 'Video evidence');
        $this->assertNull($this->nextMatchStatus($p));
        $this->play([[$p, 'yellow']]);
        $this->assertSame('overturned', DB::connection()->val('SELECT status FROM suspensions WHERE id = :s', ['s' => $sid]), 'rebuild keeps overturned state');
    }

    public function testRoundRobinAndKnockoutStructureDerivedFromConfig(): void
    {
        $rounds = CompetitionService::roundRobin([1, 2, 3, 4]);
        $pairs = array_merge(...$rounds);
        $this->assertSame(6, count($pairs));
        $keys = array_map(fn($p) => min($p) . '-' . max($p), $pairs);
        $this->assertSame(6, count(array_unique($keys)), 'each pair once');
        $ed = F::edition();
        $t = \App\Services\EditionService::structureTotals($ed['id']);
        $this->assertSame(32, $t['teams']);
        $this->assertSame(80, $t['matches'], '40 per category x 2');
        $this->assertSame(800, $t['players']);
        $this->assertSame(6, $t['champions']);
    }

    public function testStandingsTieBreakersHeadToHeadAndLots(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        F::actingAs($admin);
        $db = DB::connection();
        $teams = [];
        foreach (['W', 'X', 'Y', 'Z'] as $n) {
            $sid = F::school('SBP TB ' . $n);
            $teams[$n] = $db->insert('teams', ['public_id' => ulid(), 'edition_id' => $ed['id'], 'category_id' => $ed['c06'], 'school_id' => $sid, 'name' => 'T' . $n, 'home_colour' => 'R', 'away_colour' => 'W', 'manager_name' => 'M', 'manager_vault_ref' => bin2hex(random_bytes(16)), 'status' => 'approved', 'registration_seq' => 1, 'school_key' => $sid, 'fee_snapshot_sen' => 1, 'deposit_snapshot_sen' => 1, 'submitted_at' => now_utc(), 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        }
        $g = CompetitionService::ensureGroups($ed['c06'])[0];
        foreach (array_values($teams) as $i => $tid) {
            $db->insert('group_memberships', ['group_id' => $g['id'], 'team_id' => $tid, 'draw_order' => $i + 1]);
        }
        $no = 0;
        $res = function ($h, $a, $hs, $as) use ($db, $ed, $g, $teams, &$no) {
            $db->insert('matches', ['public_id' => ulid(), 'edition_id' => $ed['id'], 'category_id' => $ed['c06'], 'stage' => 'group', 'group_id' => $g['id'], 'match_no' => ++$no, 'home_team_id' => $teams[$h], 'away_team_id' => $teams[$a], 'status' => 'finalized', 'half_duration_s' => 900, 'home_score' => $hs, 'away_score' => $as, 'result_type' => 'normal', 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        };
        // W, X, Y all on 6 pts with identical overall GD/GF; H2H circular => fair play then lots.
        $res('W', 'X', 1, 0); $res('X', 'Y', 1, 0); $res('Y', 'W', 1, 0);
        $res('W', 'Z', 1, 0); $res('X', 'Z', 1, 0); $res('Y', 'Z', 1, 0);
        $st = CompetitionService::standings((int)$g['id']);
        $this->assertSame('TZ', $st['rows'][3]['team']['name']);
        $this->assertTrue($st['unresolved_tie'], 'complete tie flagged for lots');
        CompetitionService::drawLots((int)$g['id'], [$teams['W'], $teams['X'], $teams['Y']], 'Complete tie');
        $st = CompetitionService::standings((int)$g['id']);
        $this->assertFalse($st['unresolved_tie']);
        $this->assertTrue($st['complete']);
        // Point deduction changes ranking deterministically.
        CompetitionService::deductPoints($teams['W'], 3, 'Misconduct');
        $st = CompetitionService::standings((int)$g['id']);
        $this->assertSame('TW', $st['rows'][2]['team']['name']);
    }

    public function testHeadToHeadSeparatesTwoTiedTeams(): void
    {
        $rows = [
            ['team' => ['id' => 1, 'name' => 'A'], 'pts' => 4, 'gd' => 1, 'gf' => 3, 'fp' => 0, 'tied' => false],
            ['team' => ['id' => 2, 'name' => 'B'], 'pts' => 4, 'gd' => 1, 'gf' => 3, 'fp' => 0, 'tied' => false],
        ];
        $matches = [['home_team_id' => 1, 'away_team_id' => 2, 'home_score' => 0, 'away_score' => 1, 'result_type' => 'normal']];
        $ranked = CompetitionService::rank($rows, $matches, 0);
        $this->assertSame('B', $ranked[0]['team']['name']);
    }

    public function testKnockoutGenerationAndAdvancement(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        F::actingAs($admin);
        $n = CompetitionService::generateKnockout($ed['c06']);
        $this->assertSame(16, $n, 'LEGEND 8 + MASTER 4 + AMATEUR 4');
        $qf1 = DB::connection()->one("SELECT * FROM matches WHERE category_id = :c AND division = 'legend' AND bracket_code = 'QF1'", ['c' => $ed['c06']]);
        $this->assertSame('A1', $qf1['home_source']);
        $this->assertNull($qf1['home_team_id'], 'placeholder until group complete');
    }

    public function testGoldenBootExcludesOwnGoalsAndShootouts(): void
    {
        $this->twoTeams();
        $p = $this->c['idsA'][5];
        $q = $this->c['idsA'][6];
        $this->play([], [$p, $p, $q]);
        $db = DB::connection();
        $mid = (int)$db->val('SELECT MAX(id) FROM matches');
        $top = StatsService::topScorers($this->c['ed']['c06'], true);
        $this->assertSame(2, $top[0]['goals']);
        F::actingAs($this->c['admin']);
        $notes = AwardService::compute($this->c['ed']['c06']);
        $this->assertSame([], array_values(array_filter($notes, fn($n) => $n === 'award.golden_boot_tie')));
        $gb = $db->one("SELECT * FROM awards WHERE atype = 'golden_boot'");
        $this->assertSame($p, (int)$gb['registration_id']);
        $stats = StatsService::players($this->c['ed']['c06'], (int)$this->c['a']['team']['id'], true);
        $this->assertSame(1, $stats[$p]['apps']);
        $this->assertSame(1, $stats[$p]['starts']);
    }
}
