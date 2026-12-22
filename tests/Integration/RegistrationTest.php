<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\DB;
use App\Core\Env;
use App\Services\EligibilityService;
use App\Services\OutboxService;
use App\Services\PaymentService;
use App\Services\PlayerService;
use App\Services\TeamService;
use Tests\Fixtures as F;
use Tests\TestCase;

final class RegistrationTest extends TestCase
{
    public function testFullRegistrationToLockedSquad(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $school = F::school('SBP INTEGRASI GOMBAK');
        $b = F::approvedTeam($ed, $ed['c06'], $school, $admin);
        $this->assertSame('approved', $b['team']['status']);
        $ids = F::lockedSquad($b, $admin, 12);
        $team = TeamService::find((int)$b['team']['id']);
        $this->assertSame('locked', $team['squad_status']);
        $this->assertSame(12, (int)DB::connection()->val("SELECT COUNT(*) FROM player_registrations WHERE team_id = :t AND status = 'approved'", ['t' => $team['id']]));
        // Private data is in the vault, not in MySQL.
        $dump = json_encode(DB::connection()->all('SELECT * FROM player_registrations')) . json_encode(DB::connection()->all('SELECT * FROM identities'));
        $this->assertNotContains('0198765432', $dump, 'emergency phone must not be in MySQL');
        $this->assertNotContains('@example.test', $dump, 'email must not be in MySQL');
        $this->assertFalse((bool)preg_match('/\b0[67]\d{4}14\d{4}\b/', $dump), 'raw MyKad must not be in MySQL');
    }

    public function testDuplicateSchoolPerCategoryRejected(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $school = F::school('MRSM KUALA KLAWANG', 'MRSM');
        F::approvedTeam($ed, $ed['c06'], $school, $admin);
        $this->assertThrows(fn() => F::approvedTeam($ed, $ed['c06'], $school, $admin), 'team.school_already_registered');
        // Same school, different category is allowed.
        $b2 = F::approvedTeam($ed, $ed['c07'], $school, $admin);
        $this->assertSame('approved', $b2['team']['status']);
    }

    public function testCaptainWrongBirthYearRejected(): void
    {
        $ed = F::edition();
        $school = F::school('SBP X');
        $cap = F::captain(2005);
        F::actingAs($cap);
        $this->assertThrows(fn() => TeamService::register(['category_id' => $ed['c06'], 'school_id' => $school, 'name' => 'T', 'home_colour' => 'Red', 'away_colour' => 'White', 'manager_name' => 'M', 'manager_phone' => '0123456789', 'pay_kind' => 'deposit', 'pay_method' => 'bank', 'pay_reference' => 'r', 'idem' => 'x', 'captain_jersey_home' => 1, 'captain_jersey_away' => 1, 'captain_spm_year' => 2022], F::accepted('png', 'logo'), [F::accepted('jpg', 'document')], $cap), 'team.captain_wrong_year');
    }

    public function testNonHostSchoolCannotRegisterTeam(): void
    {
        $ed = F::edition();
        $smk = F::school('SMK BANDAR BARU', 'OTHER');
        $cap = F::captain(2006);
        F::actingAs($cap);
        $this->assertThrows(fn() => TeamService::register(['category_id' => $ed['c06'], 'school_id' => $smk, 'name' => 'T', 'home_colour' => 'Red', 'away_colour' => 'White', 'manager_name' => 'M', 'manager_phone' => '0123456789', 'pay_kind' => 'deposit', 'pay_method' => 'bank', 'pay_reference' => 'r', 'idem' => 'x', 'captain_jersey_home' => 1, 'captain_jersey_away' => 1, 'captain_spm_year' => 2023], F::accepted('png', 'logo'), [F::accepted('jpg', 'document')], $cap), 'team.school_not_eligible');
    }

    public function testCapacityWaitlist(): void
    {
        $ed = F::edition();
        DB::connection()->update('categories', ['max_teams' => 2], 'id = :id', ['id' => $ed['c06']]);
        $admin = F::user('admin');
        F::approvedTeam($ed, $ed['c06'], F::school('SBP A'), $admin);
        F::approvedTeam($ed, $ed['c06'], F::school('SBP B'), $admin);
        F::approvedTeam($ed, $ed['c06'], F::school('SBP C'), $admin);
        $third = DB::connection()->one("SELECT * FROM teams WHERE status = 'waitlisted'");
        $this->assertSame(2, (int)DB::connection()->val("SELECT COUNT(*) FROM teams WHERE status = 'approved'"), 'never more approved teams than capacity');
        $this->assertNotNull($third, 'third team must be waitlisted');
        $this->assertSame(0, \App\Services\TeamService::slots(DB::connection()->one('SELECT * FROM categories WHERE id = :id', ['id' => $ed['c06']]))['remaining']);
    }

    public function testPlayerRegistrationBlockedUntilDepositVerified(): void
    {
        $ed = F::edition();
        $school = F::school('SBP Y');
        $cap = F::captain(2006);
        F::actingAs($cap);
        $tid = TeamService::register(['category_id' => $ed['c06'], 'school_id' => $school, 'name' => 'Y', 'home_colour' => 'Red', 'away_colour' => 'White', 'manager_name' => 'M', 'manager_phone' => '0123456789', 'pay_kind' => 'deposit', 'pay_method' => 'qr', 'pay_reference' => 'r', 'idem' => 'k1', 'captain_jersey_home' => 9, 'captain_jersey_away' => 9, 'captain_spm_year' => 2023], F::accepted('png', 'logo'), [F::accepted('jpg', 'document')], $cap);
        $this->assertThrows(fn() => PlayerService::register(TeamService::find($tid), F::playerData(2006, $school, null, 1, 1), F::files(), 'captain', (int)$cap['id']), 'player.deposit_unverified');
        $s = PaymentService::summary(TeamService::find($tid));
        $this->assertSame(180000, $s['fee']);
        $this->assertSame(90000, $s['deposit']);
        $this->assertFalse($s['deposit_verified']);
    }

    public function testAgeEligibilityExactBirthYear(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $school = F::school('SBP Z');
        $b = F::approvedTeam($ed, $ed['c06'], $school, $admin);
        F::actingAs($b['captain']);
        $this->assertThrows(fn() => PlayerService::register($b['team'], F::playerData(2007, $school, null, 3, 3), F::files(), 'captain', (int)$b['captain']['id']), 'player.wrong_birth_year');
        $this->assertThrows(fn() => PlayerService::register($b['team'], F::playerData(2005, $school, null, 3, 3), F::files(), 'captain', (int)$b['captain']['id']), 'player.wrong_birth_year');
    }

    public function testJerseyUniquenessPerSetIndependently(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $school = F::school('SBP J');
        $b = F::approvedTeam($ed, $ed['c06'], $school, $admin);
        F::actingAs($b['captain']);
        PlayerService::register($b['team'], F::playerData(2006, $school, null, 7, 77), F::files(), 'captain', (int)$b['captain']['id']);
        // Player B: Home 77 Away 7 is valid (sets validated independently).
        PlayerService::register($b['team'], F::playerData(2006, $school, null, 77, 7), F::files(), 'captain', (int)$b['captain']['id']);
        $this->assertThrows(fn() => PlayerService::register($b['team'], F::playerData(2006, $school, null, 7, 50), F::files(), 'captain', (int)$b['captain']['id']), 'player.jersey_home_taken');
        $this->assertThrows(fn() => PlayerService::register($b['team'], F::playerData(2006, $school, null, 51, 7), F::files(), 'captain', (int)$b['captain']['id']), 'player.jersey_away_taken');
    }

    public function testDuplicateIdentityOnePlayerOneTeamPerEdition(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $s1 = F::school('SBP ONE');
        $s2 = F::school('SBP TWO');
        $b1 = F::approvedTeam($ed, $ed['c06'], $s1, $admin);
        $b2 = F::approvedTeam($ed, $ed['c06'], $s2, $admin);
        $d = F::playerData(2006, $s1, null, 20, 20);
        F::actingAs($b1['captain']);
        PlayerService::register($b1['team'], $d, F::files(), 'captain', (int)$b1['captain']['id']);
        F::actingAs($b2['captain']);
        $d['jersey_home'] = 21;
        $this->assertThrows(fn() => PlayerService::register($b2['team'], $d, F::files(), 'captain', (int)$b2['captain']['id']), 'player.already_registered_edition');
        // MyKad entered with hyphens is the same identity (canonicalised before fingerprinting).
        $hy = substr($d['mykad'], 0, 6) . '-' . substr($d['mykad'], 6, 2) . '-' . substr($d['mykad'], 8);
        $d['mykad'] = $hy;
        $this->assertThrows(fn() => PlayerService::register($b2['team'], $d, F::files(), 'captain', (int)$b2['captain']['id']), 'player.already_registered_edition');
    }

    public function testAlumniImportClassificationAndQuota(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $school = F::school('SBP HOME');
        $b = F::approvedTeam($ed, $ed['c06'], $school, $admin);
        F::actingAs($b['captain']);
        $a = PlayerService::register($b['team'], F::playerData(2006, $school, null, 2, 2), F::files(), 'captain', (int)$b['captain']['id']);
        $this->assertSame('alumni', PlayerService::find($a)['classification']);
        for ($i = 0; $i < 5; $i++) {
            $r = PlayerService::register($b['team'], F::playerData(2006, null, 'SMK TAMAN ' . $i, 30 + $i, 30 + $i), F::files(), 'captain', (int)$b['captain']['id']);
            $this->assertSame('import', PlayerService::find($r)['classification']);
        }
        $this->assertThrows(fn() => PlayerService::register($b['team'], F::playerData(2006, null, 'SMK LAIN', 60, 60), F::files(), 'captain', (int)$b['captain']['id']), 'player.import_quota');
    }

    public function testImportInvalidatedWhenOriginalSchoolJoinsSameCategory(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $home = F::school('SBP HOME TEAM');
        $other = F::school('MRSM ORIGIN', 'MRSM');
        $b = F::approvedTeam($ed, $ed['c06'], $home, $admin);
        F::actingAs($b['captain']);
        $rid = PlayerService::register($b['team'], F::playerData(2006, $other, null, 5, 5), F::files(), 'captain', (int)$b['captain']['id']);
        F::actingAs($admin);
        PlayerService::approve($rid);
        $this->assertSame('approved', PlayerService::find($rid)['status']);
        // Original school registers in a DIFFERENT category: still eligible.
        F::approvedTeam($ed, $ed['c07'], $other, $admin);
        $this->assertSame('approved', PlayerService::find($rid)['status']);
        // Original school joins the SAME category: automatic removal from eligible squad.
        F::approvedTeam($ed, $ed['c06'], $other, $admin);
        $reg = PlayerService::find($rid);
        $this->assertSame('ineligible', $reg['status']);
        $this->assertContains('elig.import_school_participates', (string)$reg['eligibility_reasons']);
        $this->assertTrue((int)DB::connection()->val("SELECT COUNT(*) FROM notifications WHERE ntype = 'player_ineligible'") >= 1);
    }

    public function testImportFromAliasSpellingStillDetected(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $home = F::school('SBP ALPHA');
        $mrsm = F::school('MRSM BETA', 'MRSM');
        \App\Services\SchoolService::addAlias($mrsm, 'MRSM Beta Seremban');
        $b = F::approvedTeam($ed, $ed['c06'], $home, $admin);
        F::actingAs($b['captain']);
        $rid = PlayerService::register($b['team'], F::playerData(2006, null, 'm.r.s.m. beta, seremban', 6, 6), F::files(), 'captain', (int)$b['captain']['id']);
        $this->assertSame((int)$mrsm, (int)PlayerService::find($rid)['original_school_id'], 'alias resolves to directory school');
        $rid2 = PlayerService::register($b['team'], F::playerData(2006, null, 'Maktab Rendah Sains MARA Beta', 16, 16), F::files(), 'captain', (int)$b['captain']['id']);
        $this->assertSame((int)$mrsm, (int)PlayerService::find($rid2)['original_school_id'], 'long-form name resolves via normalisation');
        F::approvedTeam($ed, $ed['c06'], $mrsm, $admin);
        $this->assertSame('ineligible', PlayerService::find($rid)['eligibility_status']);
    }

    public function testSquadApprovalRules(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $school = F::school('SBP SQUAD');
        $b = F::approvedTeam($ed, $ed['c06'], $school, $admin);
        F::actingAs($b['captain']);
        $this->assertThrows(fn() => PlayerService::captainConfirmSquad(TeamService::find((int)$b['team']['id'])), 'squad.too_few');
    }

    public function testApprovalRefusedWhileVaultSyncPending(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $school = F::school('SBP SYNC');
        $b = F::approvedTeam($ed, $ed['c06'], $school, $admin);
        F::actingAs($b['captain']);
        Env::set('VAULT_SIMULATE_OUTAGE', '1');
        $rid = PlayerService::register($b['team'], F::playerData(2006, $school, null, 3, 3), F::files(), 'captain', (int)$b['captain']['id']);
        $this->assertSame('pending', PlayerService::find($rid)['sync_status']);
        F::actingAs($admin);
        $this->assertThrows(fn() => PlayerService::approve($rid), 'player.sync_pending');
        Env::set('VAULT_SIMULATE_OUTAGE', '0');
        DB::connection()->run("UPDATE integration_outbox SET next_attempt_at = :n", ['n' => now_utc()]);
        OutboxService::processDue();
        $this->assertSame('synced', PlayerService::find($rid)['sync_status']);
        PlayerService::approve($rid);
        $this->assertSame('approved', PlayerService::find($rid)['status']);
    }

    public function testInvitationSingleUseAndRevocation(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $school = F::school('SBP INV');
        $b = F::approvedTeam($ed, $ed['c06'], $school, $admin);
        F::actingAs($b['captain']);
        $token = PlayerService::createInvitation($b['team'], 'Ali', (int)$b['captain']['id']);
        \App\Services\AuthService::setUserForTesting(null);
        $rid = PlayerService::registerViaInvitation($token, F::playerData(2006, $school, null, 8, 8), F::files(), '10.0.0.1');
        $this->assertSame('invitation', PlayerService::find($rid)['submitted_via']);
        $this->assertThrows(fn() => PlayerService::registerViaInvitation($token, F::playerData(2006, $school, null, 9, 9), F::files(), '10.0.0.1'), 'invite.invalid');
        F::actingAs($b['captain']);
        $t2 = PlayerService::createInvitation($b['team'], 'Abu', (int)$b['captain']['id']);
        $inv = DB::connection()->one('SELECT id FROM player_invitations ORDER BY id DESC LIMIT 1');
        PlayerService::revokeInvitation((int)$inv['id'], (int)$b['team']['id']);
        $this->assertThrows(fn() => PlayerService::resolveInvitation($t2, '10.0.0.1'), 'invite.invalid');
        $this->assertThrows(fn() => PlayerService::resolveInvitation(random_token(32), '10.0.0.1'), 'invite.invalid');
    }

    public function testPaymentLedgerReceiptAndIdempotency(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $school = F::school('SBP PAY');
        $b = F::approvedTeam($ed, $ed['c06'], $school, $admin, 'deposit');
        $team = TeamService::find((int)$b['team']['id']);
        $s = PaymentService::summary($team);
        $this->assertSame(90000, $s['outstanding']);
        F::actingAs($b['captain']);
        $db = DB::connection();
        $ev = [F::accepted('jpg', 'document'), F::accepted('pdf', 'document')];
        $id1 = $db->tx(fn($db) => PaymentService::submit($db, (int)$team['id'], 'balance', 90000, 'bank', 'R2', $ev, (int)$b['captain']['id'], 'same-key'));
        $id2 = $db->tx(fn($db) => PaymentService::submit($db, (int)$team['id'], 'balance', 90000, 'bank', 'R2', $ev, (int)$b['captain']['id'], 'same-key'));
        $this->assertSame($id1, $id2, 'duplicate submission is idempotent');
        F::actingAs($admin);
        PaymentService::approve($id1, 'verified');
        $this->assertThrows(fn() => PaymentService::approve($id1, 'again'), 'payment.already_reviewed');
        $s = PaymentService::summary(TeamService::find((int)$team['id']));
        $this->assertSame(0, $s['outstanding']);
        $this->assertTrue($s['fully_paid']);
        $this->assertSame(2, (int)$db->val('SELECT COUNT(*) FROM receipts WHERE team_id = :t', ['t' => $team['id']]));
        PaymentService::addFine((int)$team['id'], 5000, 'Late lineup');
        $this->assertFalse(PaymentService::clearedToPlay(TeamService::find((int)$team['id'])));
        $fine = (int)$db->val('SELECT id FROM financial_penalties');
        PaymentService::waiveFine($fine, 'First offence');
        $this->assertTrue(PaymentService::clearedToPlay(TeamService::find((int)$team['id'])));
    }

    public function testWithdrawalForfeitsPaymentsAndFreesSlot(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $school = F::school('SBP WD');
        $b = F::approvedTeam($ed, $ed['c06'], $school, $admin);
        F::actingAs($admin);
        TeamService::terminate((int)$b['team']['id'], 'withdrawn', 'Team withdrew');
        $this->assertSame(0, (int)DB::connection()->val('SELECT COUNT(*) FROM refunds'));
        $this->assertSame(0, (int)DB::connection()->val("SELECT COUNT(*) FROM ledger_entries WHERE entry_type = 'refund'"));
        // School can register again (slot key released).
        $b2 = F::approvedTeam($ed, $ed['c06'], $school, $admin);
        $this->assertSame('approved', $b2['team']['status']);
    }
}
