<?php
declare(strict_types=1);

namespace Tests;

use App\Core\DB;
use App\Export\Pdf;
use App\Security\Crypto;
use App\Security\Password;
use App\Security\UploadGuard;
use App\Services\AuthService;
use App\Services\CheckinService;
use App\Services\OutboxService;
use App\Services\PaymentService;
use App\Services\PlayerService;
use App\Services\SchoolService;
use App\Services\TeamService;
use App\Integrations\Vault;

/** Synthetic test data only — no real personal information. */
final class Fixtures
{
    private static int $seq = 0;

    public static function edition(int $year = 2027): array
    {
        $db = DB::connection();
        $eid = $db->insert('editions', ['public_id' => ulid(), 'year' => $year, 'name' => 'ASF ' . $year, 'status' => 'active', 'is_published' => 1, 'start_date' => $year . '-03-01', 'end_date' => $year . '-03-03', 'policy_reviewed_at' => now_utc(), 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        $c06 = $db->insert('categories', ['edition_id' => $eid, 'code' => 'ASF06', 'name' => 'ASF 06', 'birth_year' => 2006, 'max_teams' => 16, 'group_count' => 4, 'teams_per_group' => 4, 'sort_order' => 1]);
        $c07 = $db->insert('categories', ['edition_id' => $eid, 'code' => 'ASF07', 'name' => 'ASF 07', 'birth_year' => 2007, 'max_teams' => 16, 'group_count' => 4, 'teams_per_group' => 4, 'sort_order' => 2]);
        foreach (['team', 'player', 'amendment', 'final_squad'] as $w) {
            $db->insert('registration_windows', ['edition_id' => $eid, 'wtype' => $w, 'starts_at' => gmdate('Y-m-d H:i:s', time() - 86400), 'ends_at' => gmdate('Y-m-d H:i:s', time() + 86400 * 30)]);
        }
        $vid = $db->insert('venues', ['edition_id' => $eid, 'name' => 'Stadium Test', 'address' => 'Synthetic', 'lat' => 3.0738, 'lng' => 101.5183, 'checkin_radius_m' => 300]);
        $db->insert('fields', ['venue_id' => $vid, 'code' => 'P1', 'name' => 'Padang 1']);
        $db->insert('fields', ['venue_id' => $vid, 'code' => 'P2', 'name' => 'Padang 2']);
        return ['id' => $eid, 'c06' => $c06, 'c07' => $c07, 'venue' => $vid];
    }

    public static function school(string $name, string $type = 'SBP'): int
    {
        return SchoolService::create($name, $type, 'SELANGOR');
    }

    public static function user(string $role, string $status = 'active', ?int $identityId = null): array
    {
        $db = DB::connection();
        $n = ++self::$seq;
        $email = "user$n.$role@example.test";
        $ref = Vault::newRef();
        $id = $db->insert('users', ['public_id' => ulid(), 'role' => $role, 'display_name' => strtoupper("TEST $role $n"), 'email_lookup' => Crypto::emailLookup($email), 'email_hint' => mask_email($email), 'vault_ref' => $ref, 'status' => $status, 'identity_id' => $identityId, 'mfa_enabled' => in_array($role, ['admin', 'super_admin'], true) ? 1 : 0, 'locale' => 'en', 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        $db->insert('auth_credentials', ['user_id' => $id, 'password_hash' => Password::hash('Correct-Horse-9-Battery'), 'password_changed_at' => now_utc()]);
        Vault::put('account', $ref, ['email' => $email, 'phone' => '0123456789']);
        return $db->one('SELECT * FROM users WHERE id = :id', ['id' => $id]) + ['email' => $email];
    }

    public static function actingAs(array $u): void
    {
        AuthService::setUserForTesting(DB::connection()->one('SELECT * FROM users WHERE id = :id', ['id' => $u['id']]));
        $_SESSION['stepup_at'] = time();
    }

    /** Synthetic MyKad (valid date, fictitious place code/serial). */
    public static function mykad(int $year): string
    {
        $n = ++self::$seq;
        return sprintf('%02d%02d%02d14%04d', $year % 100, ($n % 12) + 1, ($n % 27) + 1, 1000 + $n);
    }

    public static function file(string $kind): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'asfup');
        if ($kind === 'pdf') {
            $p = new Pdf();
            $p->addPage();
            $p->font(false, 12);
            $p->text(20, 20, 'SYNTHETIC SPM CERTIFICATE');
            file_put_contents($tmp, $p->output());
            return ['name' => 'cert.pdf', 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize($tmp), 'type' => 'application/pdf'];
        }
        $im = imagecreatetruecolor(64, 64);
        imagefill($im, 0, 0, imagecolorallocate($im, 30, 60, 120));
        if ($kind === 'png') {
            imagepng($im, $tmp);
            return ['name' => 'logo.png', 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize($tmp), 'type' => 'image/png'];
        }
        imagejpeg($im, $tmp);
        return ['name' => 'photo.jpg', 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize($tmp), 'type' => 'image/jpeg'];
    }

    public static function accepted(string $kind, string $policy): array
    {
        return UploadGuard::accept(self::file($kind), $policy);
    }

    /** Captain account with linked identity of the given birth year. */
    public static function captain(int $birthYear): array
    {
        $db = DB::connection();
        $mykad = self::mykad($birthYear);
        $identity = $db->tx(fn(DB $db) => \App\Services\IdentityService::resolve($db, $mykad, 'CAPTAIN ' . self::$seq, 'cap' . self::$seq . '@example.test', '0123456789'));
        OutboxService::flushPending();
        $u = self::user('captain', 'active', $identity['id']);
        return $u + ['mykad' => $mykad];
    }

    /** Registers a team (as Captain) and approves it with verified deposit. */
    public static function approvedTeam(array $ed, int $categoryId, int $schoolId, array $admin, string $payKind = 'full'): array
    {
        $cat = DB::connection()->one('SELECT * FROM categories WHERE id = :id', ['id' => $categoryId]);
        $cap = self::captain((int)$cat['birth_year']);
        self::actingAs($cap);
        $tid = TeamService::register([
            'category_id' => $categoryId, 'school_id' => $schoolId, 'name' => 'Team ' . self::$seq, 'home_colour' => 'Blue ' . self::$seq,
            'away_colour' => 'White', 'manager_name' => 'Manager X', 'manager_phone' => '0123456789', 'pay_kind' => $payKind, 'pay_method' => 'bank',
            'pay_reference' => 'REF' . self::$seq, 'idem' => 'idem' . self::$seq, 'captain_jersey_home' => 10, 'captain_jersey_away' => 10, 'captain_spm_year' => (int)$cat['birth_year'] + 17,
        ], self::accepted('png', 'logo'), [self::accepted('jpg', 'document')], $cap);
        self::actingAs($admin);
        $sid = (int)DB::connection()->val('SELECT id FROM payment_submissions WHERE team_id = :t', ['t' => $tid]);
        PaymentService::approve($sid, 'ok');
        TeamService::approve($tid);
        return ['team' => TeamService::find($tid), 'captain' => $cap];
    }

    public static function playerData(int $birthYear, ?int $schoolId, ?string $schoolText, int $home, int $away): array
    {
        return [
            'full_name' => "Pemain O'Brien-" . self::$seq, 'mykad' => self::mykad($birthYear), 'phone' => '0123456789', 'email' => 'p' . self::$seq . '@example.test',
            'original_school_id' => $schoolId, 'original_school_text' => $schoolText, 'spm_year' => $birthYear + 17, 'spm_no' => 'AB' . self::$seq,
            'jersey_home' => $home, 'jersey_away' => $away, 'position_primary' => 'MF', 'position_secondary' => '', 'emergency_name' => 'Waris', 'emergency_phone' => '0198765432',
            'health_declaration' => 'fit', 'health_notes' => '', 'consent_data' => true, 'consent_rules' => true, 'consent_health' => true, 'consent_publication' => true,
        ];
    }

    public static function files(): array
    {
        return ['spm_cert' => self::accepted('pdf', 'document'), 'photo' => self::accepted('jpg', 'image'), 'mykad_copy' => null];
    }

    /** Fill a team with approved players, complete captain, confirm & lock squad. */
    public static function lockedSquad(array $teamBundle, array $admin, int $players = 12, ?int $schoolId = null): array
    {
        $team = $teamBundle['team'];
        $cat = DB::connection()->one('SELECT * FROM categories WHERE id = :id', ['id' => $team['category_id']]);
        $cap = $teamBundle['captain'];
        self::actingAs($cap);
        $capReg = DB::connection()->one("SELECT * FROM player_registrations WHERE team_id = :t AND designation = 'captain'", ['t' => $team['id']]);
        PlayerService::completeDraft((int)$capReg['id'], self::playerData((int)$cat['birth_year'], null, null, 10, 10), self::files(), (int)$cap['id']);
        $ids = [(int)$capReg['id']];
        for ($i = 1; $i < $players; $i++) {
            $ids[] = PlayerService::register(TeamService::find((int)$team['id']), self::playerData((int)$cat['birth_year'], (int)$team['school_id'], null, $i + 10, $i + 40), self::files(), 'captain', (int)$cap['id']);
        }
        self::actingAs($admin);
        foreach ($ids as $rid) {
            PlayerService::approve($rid);
        }
        self::actingAs($cap);
        PlayerService::captainConfirmSquad(TeamService::find((int)$team['id']));
        self::actingAs($admin);
        PlayerService::approveSquad((int)$team['id']);
        return $ids;
    }

    public static function checkInAll(array $regIds, array $operator): void
    {
        self::actingAs($operator);
        foreach ($regIds as $r) {
            CheckinService::manual($r, 'test arrival');
        }
    }
}
