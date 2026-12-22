<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Integrations\Vault;
use App\Services\CheckinService;
use Tests\Fixtures as F;
use Tests\TestCase;

/** QR → location → MyKad check-in (rotation, expiry, replay, radius, device, daily rules). */
final class CheckinTest extends TestCase
{
    private array $ed;
    private array $admin;
    private array $regs;
    private int $session;

    private function setUpSquadAndSession(): void
    {
        $this->ed = F::edition();
        $this->admin = F::user('admin');
        $b = F::approvedTeam($this->ed, $this->ed['c06'], F::school('SEK CHECKIN'), $this->admin);
        $this->regs = F::lockedSquad($b, $this->admin, 11);
        F::actingAs($this->admin);
        $this->session = CheckinService::open((int)$this->ed['venue'], gmdate('Y-m-d H:i:s', time() + 7200));
    }

    private function mykadOf(int $regId): string
    {
        $ref = DB::connection()->val('SELECT i.vault_ref FROM player_registrations p JOIN identities i ON i.id = p.identity_id WHERE p.id = :r', ['r' => $regId]);
        return (string)Vault::get('identity', (string)$ref)['mykad'];
    }

    private function scanAndLocate(string $device, ?int $now = null): string
    {
        $s = CheckinService::session($this->session);
        $tok = CheckinService::currentToken($s, $now);
        $scan = CheckinService::scan($tok['token'], $device, '198.51.100.20', $now);
        CheckinService::locate($scan['scan_token'], 3.0740, 101.5185, 25, $device);
        return $scan['scan_token'];
    }

    public function testHappyPathAndAlreadyCheckedIn(): void
    {
        $this->setUpSquadAndSession();
        $st = $this->scanAndLocate('device-1');
        $r = CheckinService::submit($st, $this->mykadOf($this->regs[1]), 'device-1', '198.51.100.20');
        $this->assertSame('ok', $r['status']);
        $this->assertNotNull(CheckinService::checkedIn($this->regs[1], kl_today()));
        // Same player again from the same phone on the same day → "already", no duplicate row.
        $st = $this->scanAndLocate('device-1');
        $this->assertSame('already', CheckinService::submit($st, $this->mykadOf($this->regs[1]), 'device-1', '198.51.100.20')['status']);
        $this->assertSame(1, (int)DB::connection()->val('SELECT COUNT(*) FROM attendance WHERE registration_id = :r', ['r' => $this->regs[1]]));
    }

    public function testQrTokenRotatesAndExpires(): void
    {
        $this->setUpSquadAndSession();
        $s = CheckinService::session($this->session);
        $t0 = 1_900_000_000;
        $a = CheckinService::currentToken($s, $t0);
        $b = CheckinService::currentToken($s, $t0 + 10);
        $this->assertTrue($a['token'] !== $b['token'], 'token changes every rotation (10 s)');
        $this->assertSame(10, $a['rotate']);
        // Previous slot accepted (scan at the boundary), older slots rejected.
        CheckinService::scan($a['token'], 'd', '198.51.100.1', $t0 + 10);
        $this->assertThrows(fn() => CheckinService::scan($a['token'], 'd', '198.51.100.1', $t0 + 25), 'checkin.qr_invalid');
        // Forged signature / future slot rejected.
        $forged = substr($b['token'], 0, -4) . 'abcd';
        $this->assertThrows(fn() => CheckinService::scan($forged, 'd', '198.51.100.1', $t0 + 10), 'checkin.qr_invalid');
        $future = CheckinService::currentToken($s, $t0 + 100);
        $this->assertThrows(fn() => CheckinService::scan($future['token'], 'd', '198.51.100.1', $t0 + 10), 'checkin.qr_invalid');
        $this->assertThrows(fn() => CheckinService::scan('garbage', 'd', '198.51.100.1'), 'checkin.qr_invalid');
    }

    public function testLocationRequiredAndRadiusEnforced(): void
    {
        $this->setUpSquadAndSession();
        $s = CheckinService::session($this->session);
        $scan = CheckinService::scan(CheckinService::currentToken($s)['token'], 'dev-far', '198.51.100.2');
        // About 2 km away from the venue.
        $this->assertThrows(fn() => CheckinService::locate($scan['scan_token'], 3.0920, 101.5183, 20, 'dev-far'), 'checkin.outside_radius');
        $this->assertThrows(fn() => CheckinService::submit($scan['scan_token'], $this->mykadOf($this->regs[2]), 'dev-far', '198.51.100.2'), 'checkin.location_required');
        // Imprecise fix rejected.
        $scan = CheckinService::scan(CheckinService::currentToken($s)['token'], 'dev-x', '198.51.100.2');
        $this->assertThrows(fn() => CheckinService::locate($scan['scan_token'], 3.0740, 101.5185, 2000, 'dev-x'), 'checkin.location_imprecise');
        // Location from a different device than the scan is refused.
        $scan = CheckinService::scan(CheckinService::currentToken($s)['token'], 'dev-a', '198.51.100.2');
        $this->assertThrows(fn() => CheckinService::locate($scan['scan_token'], 3.0740, 101.5185, 20, 'dev-b'), 'checkin.scan_expired');
    }

    public function testWrongMykadGenericErrorSingleUseScanAndSixtySecondWindow(): void
    {
        $this->setUpSquadAndSession();
        $st = $this->scanAndLocate('dev-1');
        $e = $this->assertThrows(fn() => CheckinService::submit($st, '990101-10-1111', 'dev-1', '198.51.100.3'));
        $this->assertSame('checkin.failed_generic', $e->key, 'unknown MyKad does not reveal whether the person exists');
        $this->assertThrows(fn() => CheckinService::submit($st, $this->mykadOf($this->regs[3]), 'dev-1', '198.51.100.3'), 'checkin.scan_expired');
        // Expired window
        $st = $this->scanAndLocate('dev-2');
        DB::connection()->run('UPDATE checkin_scans SET entry_deadline = :d', ['d' => gmdate('Y-m-d H:i:s', time() - 1)]);
        $this->assertThrows(fn() => CheckinService::submit($st, $this->mykadOf($this->regs[3]), 'dev-2', '198.51.100.3'), 'checkin.scan_expired');
    }

    public function testOneCheckinPerDevicePerDayButNoIpLimit(): void
    {
        $this->setUpSquadAndSession();
        // Same phone cannot check in a second player on the same day.
        $st = $this->scanAndLocate('shared-phone');
        CheckinService::submit($st, $this->mykadOf($this->regs[4]), 'shared-phone', '198.51.100.50');
        $st = $this->scanAndLocate('shared-phone');
        $e = $this->assertThrows(fn() => CheckinService::submit($st, $this->mykadOf($this->regs[5]), 'shared-phone', '198.51.100.50'));
        $this->assertSame('checkin.failed_generic', $e->key);
        // Many different phones behind the SAME public IP (venue Wi-Fi / mobile NAT) are allowed.
        foreach ([5, 6, 7] as $i) {
            $st = $this->scanAndLocate('phone-' . $i);
            $this->assertSame('ok', CheckinService::submit($st, $this->mykadOf($this->regs[$i]), 'phone-' . $i, '198.51.100.50')['status']);
        }
    }

    public function testDailyResetAllowsNextDayCheckin(): void
    {
        $this->setUpSquadAndSession();
        $db = DB::connection();
        $yesterday = gmdate('Y-m-d', strtotime(kl_today() . ' -1 day'));
        $db->insert('attendance', ['edition_id' => $this->ed['id'], 'checkin_day' => $yesterday, 'registration_id' => $this->regs[8], 'team_id' => $db->val('SELECT team_id FROM player_registrations WHERE id = :r', ['r' => $this->regs[8]]), 'method' => 'self', 'device_key' => CheckinService::deviceHash('dev-y'), 'created_at' => now_utc()]);
        $st = $this->scanAndLocate('dev-y');
        $this->assertSame('ok', CheckinService::submit($st, $this->mykadOf($this->regs[8]), 'dev-y', '198.51.100.9')['status'], 'yesterday\'s check-in does not block today');
    }

    public function testManualCheckinRequiresApprovedSquadAndIsAudited(): void
    {
        $this->setUpSquadAndSession();
        F::actingAs($this->admin);
        CheckinService::manual($this->regs[9], 'phone has no GPS');
        $this->assertThrows(fn() => CheckinService::manual($this->regs[9], 'again'), 'checkin.already');
        $row = DB::connection()->one("SELECT * FROM audit_logs WHERE action = 'checkin.manual' ORDER BY id DESC");
        $this->assertSame('phone has no GPS', $row['reason']);
        // Player from a team whose squad is not locked cannot be checked in.
        $b = F::approvedTeam($this->ed, $this->ed['c06'], F::school('SEK BELUM KUNCI'), $this->admin);
        $capReg = (int)DB::connection()->val('SELECT id FROM player_registrations WHERE team_id = :t', ['t' => $b['team']['id']]);
        F::actingAs($this->admin);
        $this->assertThrows(fn() => CheckinService::manual($capReg, 'test'), 'checkin.not_in_squad');
    }

    public function testClosedSessionRejectsScans(): void
    {
        $this->setUpSquadAndSession();
        $s = CheckinService::session($this->session);
        $tok = CheckinService::currentToken($s)['token'];
        CheckinService::close($this->session);
        $this->assertThrows(fn() => CheckinService::scan($tok, 'd', '198.51.100.1'), 'checkin.qr_invalid');
        $this->assertThrows(fn() => CheckinService::currentToken(CheckinService::session($this->session)), 'checkin.session_closed');
    }
}
