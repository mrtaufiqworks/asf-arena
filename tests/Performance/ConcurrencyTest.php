<?php
declare(strict_types=1);

namespace Tests\Performance;

use App\Core\DB;
use App\Core\Kernel;
use App\Core\Request;
use App\Core\Router;
use App\Services\CheckinService;
use App\Services\CompetitionService;
use App\Services\MatchService;
use App\Services\SubstitutionService;
use Tests\Fixtures as F;
use Tests\TestCase;

/**
 * Race-condition tests using real OS processes (pcntl_fork) against one shared
 * SQLite database file. SQLite serialises writers (BEGIN IMMEDIATE); production
 * MySQL uses row locks (SELECT … FOR UPDATE) for the same critical sections.
 * Timing figures are from the sandbox and are NOT production capacity numbers.
 */
final class ConcurrencyTest extends TestCase
{
    /** Run $fn in $n child processes simultaneously; returns child results. */
    private function race(int $n, callable $fn): array
    {
        if (!function_exists('pcntl_fork') || !function_exists('posix_kill')) {
            throw new \Tests\SkipTest('pcntl/posix not available on this platform (e.g. Windows); race tests need Linux/macOS');
        }
        $dir = sys_get_temp_dir() . '/asfrace-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $go = microtime(true) + 0.4;
        $pids = [];
        for ($i = 0; $i < $n; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                DB::setConnection(null); // own connection per process
                \App\Services\PermissionService::flush();
                while (microtime(true) < $go) {
                    usleep(500);
                }
                try {
                    $res = ['ok' => true, 'v' => $fn($i)];
                } catch (\Throwable $e) {
                    $res = ['ok' => false, 'v' => $e instanceof \App\Core\RuleException ? $e->key : get_class($e) . ': ' . $e->getMessage()];
                }
                file_put_contents("$dir/$i.json", json_encode($res));
                posix_kill(getmypid(), SIGKILL); // skip shutdown handlers / destructors of the parent state
            }
            $pids[] = $pid;
        }
        foreach ($pids as $p) {
            pcntl_waitpid($p, $status);
        }
        DB::setConnection(null);
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = json_decode((string)@file_get_contents("$dir/$i.json"), true) ?? ['ok' => false, 'v' => 'no result'];
            @unlink("$dir/$i.json");
        }
        @rmdir($dir);
        return $out;
    }

    private function liveMatch(): array
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $marshal = F::user('marshal');
        $a = F::approvedTeam($ed, $ed['c06'], F::school('SEK RACE A'), $admin);
        $b = F::approvedTeam($ed, $ed['c06'], F::school('SEK RACE B'), $admin);
        $idsA = F::lockedSquad($a, $admin, 15);
        $idsB = F::lockedSquad($b, $admin, 15);
        $db = DB::connection();
        $mid = $db->insert('matches', ['public_id' => ulid(), 'edition_id' => $ed['id'], 'category_id' => $ed['c06'], 'stage' => 'group', 'match_no' => 1, 'home_team_id' => $a['team']['id'], 'away_team_id' => $b['team']['id'], 'status' => 'scheduled', 'half_duration_s' => 900, 'scheduled_at' => gmdate('Y-m-d H:i:s', time() - 300), 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        F::actingAs($admin);
        CompetitionService::assignMarshal($mid, (int)$marshal['id']);
        F::checkInAll(array_merge($idsA, $idsB), $marshal);
        F::actingAs($marshal);
        MatchService::prepare($mid, 'home', 'home');
        $la = MatchService::submitLineup($mid, (int)$a['team']['id'], array_slice($idsA, 0, 11), $idsA[1]);
        $lb = MatchService::submitLineup($mid, (int)$b['team']['id'], array_slice($idsB, 0, 11), $idsB[1]);
        F::actingAs($a['captain']);
        MatchService::decideLineup($la, true, null);
        F::actingAs($b['captain']);
        MatchService::decideLineup($lb, true, null);
        F::actingAs($marshal);
        MatchService::kickOff($mid);
        return compact('ed', 'admin', 'marshal', 'a', 'b', 'idsA', 'idsB', 'mid');
    }

    public function testConcurrentManualCheckinCreatesOneAttendance(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $b = F::approvedTeam($ed, $ed['c06'], F::school('SEK RACE CI'), $admin);
        $ids = F::lockedSquad($b, $admin, 11);
        $res = $this->race(8, function () use ($admin, $ids) {
            F::actingAs($admin);
            CheckinService::manual($ids[3], 'race');
            return 'ok';
        });
        $ok = count(array_filter($res, fn($r) => $r['ok']));
        foreach ($res as $r) {
            $this->assertTrue($r['ok'] || $r['v'] === 'checkin.already', 'loser outcome: ' . $r['v']);
        }
        $this->assertSame(1, $ok, 'exactly one process wins: ' . json_encode($res));
        $this->assertSame(1, (int)DB::connection()->val('SELECT COUNT(*) FROM attendance WHERE registration_id = :r', ['r' => $ids[3]]));
    }

    public function testReplayedOfflineEventIsAppliedOnce(): void
    {
        $c = $this->liveMatch();
        $op = '6f1c2a10-0000-4000-8000-00000000abcd';
        $res = $this->race(6, function () use ($c, $op) {
            F::actingAs($c['marshal']);
            MatchService::recordEvent($c['mid'], 'goal', (int)$c['a']['team']['id'], $c['idsA'][5], null, $op);
            return 'sent';
        });
        $this->assertSame(6, count($res));
        $this->assertTrue(count(array_filter($res, fn($r) => $r['ok'])) >= 1, json_encode($res));
        $this->assertSame(1, (int)DB::connection()->val("SELECT COUNT(*) FROM match_events WHERE match_id = :m AND etype = 'goal'", ['m' => $c['mid']]), json_encode($res));
        $this->assertSame(1, (int)DB::connection()->val('SELECT home_score FROM matches WHERE id = :m', ['m' => $c['mid']]));
    }

    public function testConcurrentSubstitutionsRespectQuota(): void
    {
        $c = $this->liveMatch();
        $tid = (int)$c['a']['team']['id'];
        // Five different normal substitutions fired at once; only 2 opportunities exist.
        $res = $this->race(5, function (int $i) use ($c, $tid) {
            F::actingAs($c['marshal']);
            SubstitutionService::commit($c['mid'], $tid, 'normal', [['out' => $c['idsA'][2 + $i], 'in' => $c['idsA'][11 + ($i % 4)]]], null, null);
            return 'committed';
        });
        $db = DB::connection();
        $used = (int)$db->val("SELECT COUNT(*) FROM substitution_opportunities WHERE match_id = :m AND team_id = :t AND kind = 'normal' AND status = 'committed'", ['m' => $c['mid'], 't' => $tid]);
        $this->assertTrue($used >= 1 && $used <= 2, 'between 1 and 2 normal opportunities used: ' . $used . ' ' . json_encode($res));
        $this->assertSame($used, count(array_filter($res, fn($r) => $r['ok'])), 'every success is recorded');
        foreach ($res as $r) {
            $this->assertTrue($r['ok'] || str_contains((string)$r['v'], '.'), 'losers fail with a rule error, not a crash: ' . $r['v']);
        }
        $onField = (int)$db->val("SELECT COUNT(*) FROM match_player_states WHERE match_id = :m AND team_id = :t AND state = 'on_field'", ['m' => $c['mid'], 't' => $tid]);
        $this->assertSame(11, $onField, 'never more than 11 on the field');
        $dupIn = (int)$db->val("SELECT COUNT(*) FROM (SELECT i.in_registration_id FROM substitution_items i JOIN substitution_opportunities o ON o.id = i.opportunity_id WHERE o.match_id = :m AND o.status = 'committed' GROUP BY i.in_registration_id HAVING COUNT(*) > 1) x", ['m' => $c['mid']]);
        $this->assertSame(0, $dupIn, 'a bench player cannot enter twice');
    }

    public function testPublicLiveEndpointThroughput(): void
    {
        $c = $this->liveMatch();
        $r = new Router();
        (require ASF_BASE . '/routes/web.php')($r);
        $k = new Kernel($r);
        $t0 = microtime(true);
        $n = 200;
        for ($i = 0; $i < $n; $i++) {
            $res = $k->handle(new Request(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/api/public/live', 'HTTP_HOST' => 'test.example.com', 'REMOTE_ADDR' => '198.51.100.' . ($i % 200 + 1)], [], [], [], []));
            $this->assertSame(200, $res->status);
        }
        $ms = (microtime(true) - $t0) * 1000 / $n;
        $GLOBALS['ASF_PERF']['public_live_ms_per_request'] = round($ms, 2);
        $this->assertTrue($ms < 250, "average {$ms} ms per request in-process (sandbox)");
        $snap = json_decode($res->body, true);
        $this->assertSame(1, count($snap['matches']));
        $this->assertFalse(isset($snap['matches'][0]['id']), 'internal ids not exposed');
    }
}
