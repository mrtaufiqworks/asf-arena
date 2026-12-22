<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Services\CompetitionService;
use App\Services\MatchService;
use App\Services\PlayerService;
use App\Services\ShootoutService;
use App\Services\SubstitutionService;
use Tests\Fixtures as F;
use Tests\TestCase;

final class MatchEngineTest extends TestCase
{
    private array $ctx;

    /** Two locked squads, a group match, marshal assigned, everyone checked in. */
    private function setUpMatch(string $stage = 'group', int $players = 14): array
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $marshal = F::user('marshal');
        $sA = F::school('SBP HOME A');
        $sB = F::school('SBP AWAY B');
        $a = F::approvedTeam($ed, $ed['c06'], $sA, $admin);
        $b = F::approvedTeam($ed, $ed['c06'], $sB, $admin);
        $idsA = F::lockedSquad($a, $admin, $players);
        $idsB = F::lockedSquad($b, $admin, $players);
        $db = DB::connection();
        $mid = $db->insert('matches', ['public_id' => ulid(), 'edition_id' => $ed['id'], 'category_id' => $ed['c06'], 'stage' => $stage, 'division' => $stage === 'group' ? null : 'legend', 'bracket_code' => $stage === 'group' ? null : 'QF1', 'match_no' => 1, 'home_team_id' => $a['team']['id'], 'away_team_id' => $b['team']['id'], 'status' => 'scheduled', 'half_duration_s' => 900, 'scheduled_at' => gmdate('Y-m-d H:i:s', time() - 600), 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        F::actingAs($admin);
        CompetitionService::assignMarshal($mid, (int)$marshal['id']);
        F::checkInAll(array_merge($idsA, $idsB), $marshal);
        return $this->ctx = compact('ed', 'admin', 'marshal', 'a', 'b', 'idsA', 'idsB', 'mid');
    }

    private function startMatch(int $startersA = 11, int $startersB = 11): void
    {
        $c = $this->ctx;
        F::actingAs($c['marshal']);
        MatchService::prepare($c['mid'], 'home', 'home');
        $la = MatchService::submitLineup($c['mid'], (int)$c['a']['team']['id'], array_slice($c['idsA'], 0, $startersA), $c['idsA'][1]);
        $lb = MatchService::submitLineup($c['mid'], (int)$c['b']['team']['id'], array_slice($c['idsB'], 0, $startersB), $c['idsB'][1]);
        F::actingAs($c['a']['captain']);
        MatchService::decideLineup($la, true, null);
        F::actingAs($c['b']['captain']);
        MatchService::decideLineup($lb, true, null);
        F::actingAs($c['marshal']);
        MatchService::kickOff($c['mid']);
    }

    public function testLineupConfirmationRequiredAndRejectionFlow(): void
    {
        $c = $this->setUpMatch();
        F::actingAs($c['marshal']);
        $this->assertThrows(fn() => MatchService::submitLineup($c['mid'], (int)$c['a']['team']['id'], array_slice($c['idsA'], 0, 11), $c['idsA'][0]), 'match.jersey_not_selected');
        MatchService::prepare($c['mid'], 'home', 'home');
        $this->assertThrows(fn() => MatchService::submitLineup($c['mid'], (int)$c['a']['team']['id'], array_slice($c['idsA'], 0, 8), $c['idsA'][0]), 'lineup.size');
        $this->assertThrows(fn() => MatchService::submitLineup($c['mid'], (int)$c['a']['team']['id'], array_slice($c['idsA'], 0, 12), $c['idsA'][0]), 'lineup.size');
        $this->assertThrows(fn() => MatchService::submitLineup($c['mid'], (int)$c['a']['team']['id'], array_slice($c['idsA'], 0, 9), $c['idsA'][12]), 'lineup.goalkeeper_required');
        $l1 = MatchService::submitLineup($c['mid'], (int)$c['a']['team']['id'], array_slice($c['idsA'], 0, 9), $c['idsA'][0]);
        $this->assertThrows(fn() => MatchService::kickOff($c['mid']), 'match.lineup_unconfirmed');
        F::actingAs($c['b']['captain']);
        $this->assertThrows(fn() => MatchService::decideLineup($l1, true, null), null, \App\Core\HttpException::class);
        F::actingAs($c['a']['captain']);
        MatchService::decideLineup($l1, false, 'Wrong goalkeeper');
        F::actingAs($c['marshal']);
        $l2 = MatchService::submitLineup($c['mid'], (int)$c['a']['team']['id'], array_slice($c['idsA'], 0, 11), $c['idsA'][1]);
        // Captain absent: marshal records a teammate's confirmation with reason.
        $this->assertThrows(fn() => MatchService::decideLineup($l2, true, null), 'lineup.teammate_confirmation_required');
        MatchService::decideLineup($l2, true, 'Captain absent', $c['idsA'][3]);
        $this->assertSame('confirmed', DB::connection()->val('SELECT status FROM lineups WHERE id = :l', ['l' => $l2]));
    }

    public function testNotCheckedInPlayerCannotStart(): void
    {
        $c = $this->setUpMatch();
        DB::connection()->run('DELETE FROM attendance WHERE registration_id = :r', ['r' => $c['idsA'][4]]);
        F::actingAs($c['marshal']);
        MatchService::prepare($c['mid'], 'home', 'home');
        $this->assertThrows(fn() => MatchService::submitLineup($c['mid'], (int)$c['a']['team']['id'], array_slice($c['idsA'], 0, 11), $c['idsA'][0]), 'avail.not_checked_in');
    }

    public function testTimerServerAuthoritativePauseResume(): void
    {
        $c = $this->setUpMatch();
        $this->startMatch();
        $db = DB::connection();
        // Simulate 5 minutes elapsed by shifting the period start.
        $db->run('UPDATE matches SET period_started_ms = period_started_ms - 300000 WHERE id = :m', ['m' => $c['mid']]);
        $m = MatchService::find($c['mid']);
        $this->assertSame(300, intdiv(MatchService::elapsedMs($m), 1000));
        MatchService::pause($c['mid']);
        $m = MatchService::find($c['mid']);
        $e1 = MatchService::clockSeconds($m);
        usleep(1100000);
        $this->assertSame($e1, MatchService::clockSeconds(MatchService::find($c['mid'])), 'paused clock does not move');
        MatchService::resume($c['mid']);
        $db->run('UPDATE matches SET period_started_ms = period_started_ms - 1200000 WHERE id = :m', ['m' => $c['mid']]);
        $this->assertSame(900, MatchService::clockSeconds(MatchService::find($c['mid'])), 'no injury time: capped at 15:00');
        MatchService::endPeriod($c['mid']);
        $this->assertSame('half_time', MatchService::find($c['mid'])['status']);
        MatchService::startSecondHalf($c['mid']);
        $this->assertSame(900, MatchService::clockSeconds(MatchService::find($c['mid'])), 'second half counts up from 15:00');
    }

    public function testGoalsOwnGoalsAndCorrectionRecalculateScore(): void
    {
        $c = $this->setUpMatch();
        $this->startMatch();
        F::actingAs($c['marshal']);
        $ta = (int)$c['a']['team']['id'];
        $tb = (int)$c['b']['team']['id'];
        $g1 = MatchService::recordEvent($c['mid'], 'goal', $ta, $c['idsA'][5], $c['idsA'][6], 'op-1');
        $dup = MatchService::recordEvent($c['mid'], 'goal', $ta, $c['idsA'][5], $c['idsA'][6], 'op-1');
        $this->assertSame($g1['public_id'], $dup['public_id'], 'offline retry is idempotent');
        MatchService::recordEvent($c['mid'], 'own_goal', $tb, $c['idsB'][4], null, 'op-2');
        MatchService::recordEvent($c['mid'], 'penalty_missed', $tb, $c['idsB'][5], null, 'op-3');
        $m = MatchService::find($c['mid']);
        $this->assertSame(2, (int)$m['home_score']);
        $this->assertSame(0, (int)$m['away_score']);
        $this->assertThrows(fn() => MatchService::recordEvent($c['mid'], 'goal', $ta, $c['idsA'][12], null, 'op-4'), 'event.player_not_on_field');
        MatchService::voidEvent((int)$g1['id'], 'Wrong scorer');
        $this->assertSame(1, (int)MatchService::find($c['mid'])['home_score']);
        $this->assertSame('voided', DB::connection()->val('SELECT status FROM match_events WHERE id = :id', ['id' => $g1['id']]));
    }

    public function testSecondYellowSendsOffAndCannotBeReplaced(): void
    {
        $c = $this->setUpMatch();
        $this->startMatch();
        F::actingAs($c['marshal']);
        $ta = (int)$c['a']['team']['id'];
        MatchService::recordEvent($c['mid'], 'yellow', $ta, $c['idsA'][7], null, null);
        $e = MatchService::recordEvent($c['mid'], 'yellow', $ta, $c['idsA'][7], null, null);
        $this->assertSame('second_yellow', $e['etype'], 'second yellow auto-detected');
        $this->assertSame('sent_off', DB::connection()->val('SELECT state FROM match_player_states WHERE match_id = :m AND registration_id = :r', ['m' => $c['mid'], 'r' => $c['idsA'][7]]));
        $this->assertSame(10, MatchService::onFieldCount(DB::connection(), $c['mid'], $ta));
        $this->assertThrows(fn() => SubstitutionService::commit($c['mid'], $ta, 'normal', [['out' => $c['idsA'][7], 'in' => $c['idsA'][11]]], null, null), 'sub.cannot_replace_sent_off');
        // Bench red card does not reduce on-field count.
        MatchService::recordEvent($c['mid'], 'red', $ta, $c['idsA'][12], null, null);
        $this->assertSame(10, MatchService::onFieldCount(DB::connection(), $c['mid'], $ta));
    }

    public function testBelowMinimumPlayersInterruptsForAdminReviewNotWalkover(): void
    {
        $c = $this->setUpMatch();
        $this->startMatch(9, 11);
        F::actingAs($c['marshal']);
        $ta = (int)$c['a']['team']['id'];
        MatchService::recordEvent($c['mid'], 'red', $ta, $c['idsA'][2], null, null);
        $m = MatchService::find($c['mid']);
        $this->assertSame('interrupted', $m['status']);
        $this->assertSame('below_minimum_players', $m['interruption_reason']);
        $this->assertNull($m['result_type'], 'no automatic walkover');
    }

    public function testSubstitutionQuotaMultiplePlayersAndNoReentry(): void
    {
        $c = $this->setUpMatch('group', 18);
        $this->startMatch();
        F::actingAs($c['marshal']);
        $ta = (int)$c['a']['team']['id'];
        $A = $c['idsA'];
        // Opportunity 1: three replacements at once (atomic).
        SubstitutionService::commit($c['mid'], $ta, 'normal', [['out' => $A[2], 'in' => $A[11]], ['out' => $A[3], 'in' => $A[12]], ['out' => $A[4], 'in' => $A[13]]], null, 'c1');
        $this->assertSame(1, SubstitutionService::quota($c['mid'], $ta)['normal_used']);
        // Re-entry forbidden.
        $this->assertThrows(fn() => SubstitutionService::commit($c['mid'], $ta, 'normal', [['out' => $A[11], 'in' => $A[2]]], null, null), 'sub.no_reentry');
        // Substitute who entered may be substituted out (half-time sub consumes opportunity 2).
        MatchService::endPeriod($c['mid']);
        SubstitutionService::commit($c['mid'], $ta, 'normal', [['out' => $A[11], 'in' => $A[14]]], null, 'c2');
        MatchService::startSecondHalf($c['mid']);
        $this->assertThrows(fn() => SubstitutionService::commit($c['mid'], $ta, 'normal', [['out' => $A[5], 'in' => $A[15]]], null, null), 'sub.quota_exhausted');
        // Injury substitution still available, reason mandatory, unlimited.
        $this->assertThrows(fn() => SubstitutionService::commit($c['mid'], $ta, 'injury', [['out' => $A[5], 'in' => $A[15]]], null, null), 'sub.injury_reason_required');
        SubstitutionService::commit($c['mid'], $ta, 'injury', [['out' => $A[5], 'in' => $A[15]]], 'Hamstring', null);
        SubstitutionService::commit($c['mid'], $ta, 'injury', [['out' => $A[6], 'in' => $A[16]]], 'Ankle', null);
        // Previously substituted-out player cannot return as an injury replacement.
        $this->assertThrows(fn() => SubstitutionService::commit($c['mid'], $ta, 'injury', [['out' => $A[7], 'in' => $A[3]]], 'Knock', null), 'sub.no_reentry');
        // Injured player cannot return.
        $this->assertThrows(fn() => SubstitutionService::commit($c['mid'], $ta, 'injury', [['out' => $A[8], 'in' => $A[5]]], 'Knock', null), 'sub.no_reentry');
        $this->assertSame(11, MatchService::onFieldCount(DB::connection(), $c['mid'], $ta));
        // Other team's player cannot be introduced.
        $this->assertThrows(fn() => SubstitutionService::commit($c['mid'], $ta, 'injury', [['out' => $A[8], 'in' => $c['idsB'][12]]], 'x', null), 'sub.player_other_team');
        // Atomicity: one invalid pair rejects the whole opportunity.
        $before = (int)DB::connection()->val('SELECT COUNT(*) FROM substitution_items');
        $this->assertThrows(fn() => SubstitutionService::commit($c['mid'], $ta, 'injury', [['out' => $A[8], 'in' => $A[17]], ['out' => $A[9], 'in' => $A[2]]], 'x', null));
        $this->assertSame($before, (int)DB::connection()->val('SELECT COUNT(*) FROM substitution_items'));
        $this->assertSame('on_field', DB::connection()->val('SELECT state FROM match_player_states WHERE match_id = :m AND registration_id = :r', ['m' => $c['mid'], 'r' => $A[8]]));
    }

    public function testLateArrivalsFillVacanciesWithoutQuota(): void
    {
        $c = $this->setUpMatch('group', 14);
        $db = DB::connection();
        $late = [$c['idsA'][12], $c['idsA'][13]];
        foreach ($late as $r) {
            $db->run('DELETE FROM attendance WHERE registration_id = :r', ['r' => $r]);
        }
        $this->startMatch(9, 11);
        F::actingAs($c['marshal']);
        $ta = (int)$c['a']['team']['id'];
        // Bench player present at kick-off cannot use the vacancy exception.
        $this->assertThrows(fn() => SubstitutionService::commit($c['mid'], $ta, 'fill', [['out' => null, 'in' => $c['idsA'][10]]], null, null), 'sub.fill_late_arrivals_only');
        $db->run('UPDATE matches SET kickoff_at = :k WHERE id = :m', ['k' => gmdate('Y-m-d H:i:s', time() - 60), 'm' => $c['mid']]);
        F::checkInAll($late, $c['marshal']);
        SubstitutionService::commit($c['mid'], $ta, 'fill', [['out' => null, 'in' => $late[0]], ['out' => null, 'in' => $late[1]]], null, null);
        $q = SubstitutionService::quota($c['mid'], $ta);
        $this->assertSame(0, $q['normal_used']);
        $this->assertSame(11, $q['on_field']);
        $this->assertSame(0, $q['vacancies']);
    }

    public function testFirstHalfSuspendedOnBenchLockedUntilSecondHalf(): void
    {
        $c = $this->setUpMatch('group', 14);
        $db = DB::connection();
        $rid = $c['idsA'][12];
        $reg = PlayerService::find($rid);
        $db->insert('suspensions', ['edition_id' => $reg['edition_id'], 'category_id' => $reg['category_id'], 'team_id' => $reg['team_id'], 'registration_id' => $rid, 'stype' => 'first_half', 'matches_total' => 1, 'matches_served' => 0, 'source' => 'yellow_accum', 'status' => 'active', 'created_at' => now_utc()]);
        F::actingAs($c['marshal']);
        MatchService::prepare($c['mid'], 'home', 'home');
        $this->assertThrows(fn() => MatchService::submitLineup($c['mid'], (int)$c['a']['team']['id'], array_merge(array_slice($c['idsA'], 0, 10), [$rid]), $c['idsA'][0]), 'lineup.first_half_suspended_cannot_start');
        $this->startMatch();
        F::actingAs($c['marshal']);
        $ta = (int)$c['a']['team']['id'];
        $this->assertSame(1, (int)$db->val('SELECT first_half_locked FROM match_player_states WHERE match_id = :m AND registration_id = :r', ['m' => $c['mid'], 'r' => $rid]));
        $this->assertThrows(fn() => SubstitutionService::commit($c['mid'], $ta, 'normal', [['out' => $c['idsA'][3], 'in' => $rid]], null, null), 'sub.first_half_locked');
        MatchService::endPeriod($c['mid']);
        MatchService::startSecondHalf($c['mid']);
        SubstitutionService::commit($c['mid'], $ta, 'normal', [['out' => $c['idsA'][3], 'in' => $rid]], null, null);
        $this->assertSame(1, SubstitutionService::quota($c['mid'], $ta)['normal_used'], 'consumes normal quota');
    }

    public function testResultConfirmationDisputeAndFinalization(): void
    {
        $c = $this->setUpMatch();
        $this->startMatch();
        F::actingAs($c['marshal']);
        MatchService::recordEvent($c['mid'], 'goal', (int)$c['a']['team']['id'], $c['idsA'][5], null, null);
        MatchService::endPeriod($c['mid']);
        MatchService::startSecondHalf($c['mid']);
        MatchService::endPeriod($c['mid']);
        $this->assertSame('awaiting_result', MatchService::find($c['mid'])['status']);
        $this->assertThrows(fn() => MatchService::finalize($c['mid']), 'result.awaiting_captains');
        F::actingAs($c['a']['captain']);
        MatchService::confirmResult($c['mid'], (int)$c['a']['team']['id'], 'confirm', null);
        $this->assertThrows(fn() => MatchService::confirmResult($c['mid'], (int)$c['b']['team']['id'], 'confirm', null), null, \App\Core\HttpException::class);
        F::actingAs($c['b']['captain']);
        MatchService::confirmResult($c['mid'], (int)$c['b']['team']['id'], 'dispute', 'Goal was offside');
        $this->assertSame('disputed', MatchService::find($c['mid'])['status']);
        F::actingAs($c['marshal']);
        $this->assertThrows(fn() => MatchService::finalize($c['mid']), 'result.dispute_admin_only');
        F::actingAs($c['admin']);
        MatchService::finalize($c['mid'], 'Referee report confirms goal');
        $m = MatchService::find($c['mid']);
        $this->assertSame('finalized', $m['status']);
        $this->assertSame((int)$c['a']['team']['id'], (int)$m['winner_team_id']);
        // Finalized results are locked for ordinary editing.
        F::actingAs($c['marshal']);
        $this->assertThrows(fn() => MatchService::recordEvent($c['mid'], 'goal', (int)$c['a']['team']['id'], $c['idsA'][5], null, null), 'match.not_active');
        // Admin reopen requires fresh confirmations.
        F::actingAs($c['admin']);
        MatchService::reopen($c['mid'], 'Score correction');
        $m = MatchService::find($c['mid']);
        $this->assertSame('awaiting_result', $m['status']);
        $this->assertSame(2, (int)$m['result_version']);
        $this->assertFalse(MatchService::confirmationsComplete($m));
    }

    public function testInvalidStateTransitionsRejected(): void
    {
        $c = $this->setUpMatch();
        F::actingAs($c['marshal']);
        $this->assertThrows(fn() => MatchService::endPeriod($c['mid']));
        $this->assertThrows(fn() => MatchService::startSecondHalf($c['mid']));
        $this->assertThrows(fn() => MatchService::recordEvent($c['mid'], 'goal', (int)$c['a']['team']['id'], $c['idsA'][0], null, null), 'match.not_active');
    }

    public function testKnockoutDrawGoesToShootoutWithSuddenDeath(): void
    {
        $c = $this->setUpMatch('qf');
        $this->startMatch();
        F::actingAs($c['marshal']);
        MatchService::endPeriod($c['mid']);
        MatchService::startSecondHalf($c['mid']);
        MatchService::endPeriod($c['mid']);
        $this->assertSame('penalty_shootout', MatchService::find($c['mid'])['status']);
        $ta = (int)$c['a']['team']['id'];
        $tb = (int)$c['b']['team']['id'];
        ShootoutService::start($c['mid'], $ta);
        $this->assertThrows(fn() => ShootoutService::kick($c['mid'], $tb, $c['idsB'][0], true, null), 'shootout.wrong_order');
        // QF: 3 initial kicks each, all scored => sudden death.
        for ($i = 0; $i < 3; $i++) {
            ShootoutService::kick($c['mid'], $ta, $c['idsA'][$i], true, null);
            ShootoutService::kick($c['mid'], $tb, $c['idsB'][$i], true, null);
        }
        $this->assertSame('in_progress', ShootoutService::state($c['mid'])['status']);
        // Substituted/bench players are eligible takers.
        ShootoutService::kick($c['mid'], $ta, $c['idsA'][12], true, null);
        $this->assertSame('in_progress', ShootoutService::state($c['mid'])['status'], 'no premature winner');
        ShootoutService::kick($c['mid'], $tb, $c['idsB'][12], false, null);
        $st = ShootoutService::state($c['mid']);
        $this->assertSame('decided', $st['status']);
        $this->assertSame($ta, $st['winner_team_id']);
        $this->assertThrows(fn() => ShootoutService::kick($c['mid'], $ta, $c['idsA'][4], true, null), 'shootout.decided');
        $m = MatchService::find($c['mid']);
        $this->assertSame(4, (int)$m['so_home']);
        $this->assertSame(0, (int)$m['home_score'], 'shootout goals are separate from match goals');
    }

    public function testShootoutDecisionFunction(): void
    {
        $this->assertSame('a', ShootoutService::decide(5, true, 3, 3, 0, 3), 'unreachable lead ends early');
        $this->assertNull(ShootoutService::decide(5, true, 3, 3, 1, 2));
        $this->assertNull(ShootoutService::decide(5, true, 5, 5, 5, 5), 'tied after initial => sudden death');
        $this->assertNull(ShootoutService::decide(5, true, 6, 6, 5, 5), 'sudden death waits for both kicks');
        $this->assertSame('b', ShootoutService::decide(5, true, 5, 6, 6, 6));
        $this->assertSame('admin', ShootoutService::decide(3, false, 2, 3, 2, 3));
    }

    public function testWalkoverGraceAndScore(): void
    {
        $c = $this->setUpMatch();
        F::actingAs($c['admin']);
        DB::connection()->run('UPDATE matches SET scheduled_at = :s WHERE id = :m', ['s' => gmdate('Y-m-d H:i:s', time() - 60), 'm' => $c['mid']]);
        $this->assertThrows(fn() => MatchService::walkover($c['mid'], (int)$c['b']['team']['id'], false, 'Absent'), 'match.grace_not_elapsed');
        DB::connection()->run('UPDATE matches SET scheduled_at = :s WHERE id = :m', ['s' => gmdate('Y-m-d H:i:s', time() - 600), 'm' => $c['mid']]);
        MatchService::walkover($c['mid'], (int)$c['b']['team']['id'], false, 'Absent after grace');
        $m = MatchService::find($c['mid']);
        $this->assertSame('walkover', $m['status']);
        $this->assertSame(3, (int)$m['home_score']);
        $this->assertSame(0, (int)$m['away_score']);
    }

    public function testPublicSnapshotContainsNoPersonalData(): void
    {
        $c = $this->setUpMatch();
        $this->startMatch();
        F::actingAs($c['marshal']);
        MatchService::recordEvent($c['mid'], 'goal', (int)$c['a']['team']['id'], $c['idsA'][5], null, null);
        $json = json_encode(MatchService::snapshot($c['mid']));
        $this->assertNotContains('@example.test', $json);
        $this->assertNotContains('0123456789', $json);
        $this->assertNotContains('0198765432', $json);
        $this->assertFalse((bool)preg_match('/\d{6}14\d{4}/', $json), 'no MyKad');
        $this->assertNotContains('vault_ref', $json);
        $this->assertNotContains('identity_id', $json);
    }
}
