<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Router;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Export\Pdf;
use App\Export\Spreadsheet;
use App\Core\Logger;
use App\Helpers\MyKad;
use App\Helpers\Phone;
use App\Security\Crypto;
use App\Security\Keyring;
use App\Security\Password;
use App\Security\Totp;
use Tests\TestCase;

/** Pure unit tests (no business data). */
final class CoreUnitTest extends TestCase
{
    public function testMyKadNormalisationBirthYearAndMask(): void
    {
        $this->assertSame('060315141234', MyKad::normalize('060315-14-1234'));
        $this->assertSame('060315141234', MyKad::normalize(' 060315 14 1234 '));
        $this->assertNull(MyKad::normalize('061335141234'), 'invalid month');
        $this->assertNull(MyKad::normalize('060230141234'), 'invalid day (30 Feb)');
        $this->assertNull(MyKad::normalize('12345'), 'too short');
        $this->assertNull(MyKad::normalize('06031514123X'), 'non-digit');
        $this->assertSame(2006, MyKad::birthYear('060315141234'));
        $this->assertSame(2007, MyKad::birthYear('070101101111'));
        $this->assertSame(1999, MyKad::birthYear('990101101111'));
        $masked = MyKad::mask('060315141234');
        $this->assertNotContains('060315', $masked, 'mask hides date of birth');
        $this->assertSame('060315-14-1234', MyKad::format('060315141234'));
    }

    public function testMalaysianPhoneNormalisation(): void
    {
        $this->assertSame('0123456789', Phone::normalize('012-345 6789'));
        $this->assertSame('0123456789', Phone::normalize('+60 12-345 6789'));
        $this->assertSame('01123456789', Phone::normalize('011-2345 6789'));
        $this->assertSame('0355551234', Phone::normalize('03-5555 1234'));
        $this->assertNull(Phone::normalize('12345'));
        $this->assertNull(Phone::normalize('+1 415 555 0100'));
    }

    public function testAesGcmEnvelopeRoundTripAadBindingAndTamper(): void
    {
        $env = Crypto::encrypt('900101-14-5678', 'identity:42');
        $this->assertTrue(str_starts_with($env, 'e1:'), 'envelope prefix');
        $this->assertNotContains('900101', $env);
        $this->assertSame('900101-14-5678', Crypto::decrypt($env, 'identity:42'));
        // Different AAD (record context) must fail: ciphertext cannot be moved between records.
        $this->assertThrows(fn() => Crypto::decrypt($env, 'identity:43'));
        // Bit flip in ciphertext must fail authentication.
        $parts = explode(':', $env);
        $raw = Crypto::unb64($parts[4]);
        $raw[0] = chr(ord($raw[0]) ^ 1);
        $parts[4] = Crypto::b64($raw);
        $this->assertThrows(fn() => Crypto::decrypt(implode(':', $parts), 'identity:42'));
        // Two encryptions of the same value differ (random nonce).
        $this->assertTrue(Crypto::encrypt('x', 'a') !== Crypto::encrypt('x', 'a'));
    }

    public function testKeyRotationKeepsOldCiphertextReadableAndReencrypts(): void
    {
        $old = Crypto::encrypt('secret-v1', 'ctx');
        $this->assertSame(1, Crypto::keyVersionOf($old));
        $data = json_decode((string)file_get_contents(\App\Core\Config::keyringPath()), true);
        Keyring::set(new Keyring(Keyring::rotate($data, 'enc')));
        $new = Crypto::encrypt('secret-v2', 'ctx');
        $this->assertSame(2, Crypto::keyVersionOf($new));
        $this->assertSame('secret-v1', Crypto::decrypt($old, 'ctx'), 'old version still decrypts');
        $re = Crypto::reencrypt($old, 'ctx');
        $this->assertSame(2, Crypto::keyVersionOf($re));
        $this->assertSame('secret-v1', Crypto::decrypt($re, 'ctx'));
        Keyring::set(null);
    }

    public function testFingerprintsAreKeyedAndDeterministic(): void
    {
        $a = Crypto::mykadFingerprint('060315141234');
        $this->assertSame(64, strlen($a));
        $this->assertSame($a, Crypto::mykadFingerprint('060315141234'));
        $this->assertTrue($a !== hash('sha256', '060315141234'), 'not a plain unkeyed hash');
        $this->assertSame(Crypto::emailLookup('User@Example.TEST'), Crypto::emailLookup(' user@example.test '));
    }

    public function testTotpRfc6238VectorsAndReplayProtection(): void
    {
        // RFC 6238 Appendix B, SHA-1 secret "12345678901234567890" (base32 below), 6 digits.
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        $this->assertSame('287082', Totp::code($secret, intdiv(59, 30)));
        $this->assertSame('081804', Totp::code($secret, intdiv(1111111109, 30)));
        $this->assertSame('005924', Totp::code($secret, intdiv(1234567890, 30)));
        $t = 1234567890;
        $counter = Totp::verify($secret, '005924', null, $t);
        $this->assertSame(intdiv($t, 30), $counter);
        $this->assertNull(Totp::verify($secret, '005924', $counter, $t), 'same code cannot be replayed');
        $this->assertNull(Totp::verify($secret, '000000', null, $t));
        $this->assertNull(Totp::verify($secret, 'abcdef', null, $t));
    }

    public function testPasswordHashingIsArgon2idAndPolicyEnforced(): void
    {
        $h = Password::hash('Uji-Kata-Laluan-2027');
        $this->assertTrue(str_starts_with($h, '$argon2id$'), 'Argon2id');
        $this->assertTrue(Password::verify('Uji-Kata-Laluan-2027', $h));
        $this->assertFalse(Password::verify('uji-kata-laluan-2027', $h));
        $this->assertSame('val.password_short', Password::strengthError('Short1!'));
        $this->assertSame('val.password_common', Password::strengthError('MyPassword1234!'));
        $this->assertSame('val.password_weak', Password::strengthError('abcdefghijkm'));
        $this->assertNull(Password::strengthError('kuda betul bateri stapler'));
    }

    public function testValidatorRulesAndMalaysiaTimeConversion(): void
    {
        $d = Validator::check(
            ['name' => "Ahmad bin Ali", 'email' => ' A@Example.TEST ', 'amount' => '900.50', 'kad' => '060315-14-1234', 'tel' => '012-3456789', 'n' => '10', 'when' => '2027-03-01T08:30'],
            ['name' => 'required|name', 'email' => 'required|email', 'amount' => 'required|money', 'kad' => 'required|mykad', 'tel' => 'required|phone', 'n' => 'required|jersey', 'when' => 'required|datetime']
        );
        $this->assertSame(90050, $d['amount'], 'RM converted to sen (integer)');
        $this->assertSame('060315141234', $d['kad']);
        $this->assertSame('0123456789', $d['tel']);
        $this->assertSame(10, $d['n']);
        $this->assertSame('2027-03-01 00:30:00', $d['when'], '08:30 Malaysia time is 00:30 UTC');
        $e = $this->assertThrows(fn() => Validator::check(['email' => 'nope', 'n' => '100', 'amount' => '9.999'], ['email' => 'required|email', 'n' => 'required|jersey', 'amount' => 'required|money', 'x' => 'required']), null, ValidationException::class);
        $this->assertSame(['email', 'n', 'amount', 'x'], array_keys($e->errors));
    }

    public function testSpreadsheetExportsNeutraliseFormulaInjection(): void
    {
        $this->assertSame("'=HYPERLINK(\"http://evil\")", Spreadsheet::safeCell('=HYPERLINK("http://evil")'));
        $this->assertSame("'+cmd", Spreadsheet::safeCell('+cmd'));
        $this->assertSame("'@SUM(A1)", Spreadsheet::safeCell('@SUM(A1)'));
        $this->assertSame(-5, Spreadsheet::safeCell(-5), 'real numbers untouched');
        $csv = Spreadsheet::csv(['Name'], [['=1+1'], ['SAFE']]);
        $this->assertContains("'=1+1", $csv);
        $x = Spreadsheet::xlsx('Data', ['A', 'B'], [['=evil()', 2]], 'Title');
        $this->assertSame('PK', substr($x, 0, 2), 'xlsx is a zip container');
        $tmp = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($tmp, $x);
        $z = new \ZipArchive();
        $this->assertTrue($z->open($tmp) === true);
        $sheet = (string)$z->getFromName('xl/worksheets/sheet1.xml');
        $this->assertNotContains('<f>', $sheet, 'no formula cells generated');
        $z->close();
        unlink($tmp);
    }

    public function testLoggerScrubsIdentifiersAndRedactsSecrets(): void
    {
        $s = Logger::scrub('failed for 060315-14-1234 / 060315141234 user a.b@example.test');
        $this->assertNotContains('060315', $s);
        $this->assertNotContains('example.test', $s);
        $r = Logger::redact(['password' => 'x', 'mykad' => '060315141234', 'nested' => ['token' => 'abc', 'note' => 'ok']]);
        $this->assertSame('[redacted]', $r['password']);
        $this->assertSame('[redacted]', $r['mykad']);
        $this->assertSame('[redacted]', $r['nested']['token']);
        $this->assertSame('ok', $r['nested']['note']);
    }

    public function testPdfWriterProducesValidDocument(): void
    {
        $p = new Pdf();
        $p->addPage();
        $p->font(true, 14);
        $p->text(20, 20, 'Laporan Perlawanan — ASF 2027 (ujian)');
        $out = $p->output();
        $this->assertTrue(str_starts_with($out, '%PDF-'));
        $this->assertContains('%%EOF', substr($out, -10));
        $this->assertContains('/Type /Catalog', $out);
    }

    public function testTranslationsCompleteAndConsistent(): void
    {
        $ms = require ASF_BASE . '/resources/lang/ms.php';
        $en = require ASF_BASE . '/resources/lang/en.php';
        $this->assertSame([], array_values(array_diff(array_keys($ms), array_keys($en))), 'keys in ms but not en');
        $this->assertSame([], array_values(array_diff(array_keys($en), array_keys($ms))), 'keys in en but not ms');
        foreach ($ms as $k => $v) {
            preg_match_all('/:([a-z_]+)/', $v, $a);
            preg_match_all('/:([a-z_]+)/', $en[$k], $b);
            sort($a[1]);
            sort($b[1]);
            $this->assertSame($b[1], $a[1], "placeholders differ for $k");
        }
        // Every literal key used by the code exists in both languages.
        $missing = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(ASF_BASE . '/app'));
        $files = [];
        foreach ($it as $f) {
            if (str_ends_with((string)$f, '.php')) {
                $files[] = (string)$f;
            }
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(ASF_BASE . '/resources/views')) as $f) {
            if (str_ends_with((string)$f, '.php')) {
                $files[] = (string)$f;
            }
        }
        foreach ($files as $f) {
            $src = (string)file_get_contents($f);
            preg_match_all("/\\bt\\('([a-z_]+\\.[a-z0-9_]*[a-z0-9])'/", $src, $m1);
            preg_match_all("/(?:RuleException|HttpException)\\((?:\\d+, )?'([a-z_]+\\.[a-z0-9_]*[a-z0-9])'/", $src, $m2);
            foreach (array_merge($m1[1], $m2[1]) as $k) {
                if (!isset($ms[$k])) {
                    $missing[$k] = basename($f);
                }
            }
        }
        $this->assertSame([], $missing, 'untranslated keys');
        // Malaysian (not Indonesian) vocabulary spot-check.
        $all = strtolower(implode(' ', $ms));
        foreach (['kata sandi', 'unduh', 'berhasil', 'silakan', 'jadwal', 'nomor '] as $indo) {
            $this->assertNotContains($indo, $all, "Indonesian term '$indo' found in BM strings");
        }
    }

    public function testDynamicTranslationFamiliesAreComplete(): void
    {
        $ms = require ASF_BASE . '/resources/lang/ms.php';
        $need = [];
        foreach (array_keys(\App\Services\ReportService::REPORTS) as $c) { $need[] = 'report.' . $c; }
        foreach (array_merge(\App\Services\MatchService::EVENT_TYPES, ['sub_normal', 'sub_injury', 'sub_fill']) as $e) { $need[] = 'event.' . $e; }
        foreach (['scheduled', 'preparation', 'awaiting_lineup', 'ready', 'first_half', 'half_time', 'second_half', 'full_time', 'penalty_shootout', 'awaiting_result', 'disputed', 'finalized', 'postponed', 'cancelled', 'interrupted', 'abandoned', 'walkover',
            'pending', 'approved', 'rejected', 'submitted', 'waitlisted', 'withdrawn', 'disqualified', 'removed', 'eligible', 'ineligible', 'locked', 'active', 'suspended', 'served', 'upheld', 'voided', 'pending_approval', 'pending_verification', 'pending_sync', 'verified', 'paid', 'outstanding', 'waived', 'open', 'closed', 'draft', 'archived'] as $st) { $need[] = 'status.' . $st; }
        foreach (['group', 'qf', 'sf', 'third', 'final'] as $st) { $need[] = 'stage.' . $st; }
        foreach (['super_admin', 'admin', 'marshal', 'captain'] as $r) { $need[] = 'role.' . $r; }
        foreach (['team', 'player', 'amendment', 'final_squad'] as $w) { $need[] = 'window.' . $w; $need[] = 'window.closed_' . $w; }
        foreach (['champion', 'runner_up', 'third_place', 'golden_boot', 'golden_glove', 'mvp', 'fair_play'] as $a) { $need[] = 'award.' . $a; }
        foreach (['fighting', 'impersonation', 'unauthorized_participation', 'misconduct', 'rule_violation', 'abandonment', 'other'] as $i) { $need[] = 'incident.' . $i; }
        foreach (['registration', 'checkin', 'live', 'protests', 'appeals', 'certificates', 'push'] as $m) { $need[] = 'module.' . $m; }
        foreach ([400, 401, 403, 404, 405, 419, 429, 500, 503] as $h) { $need[] = 'err.http_' . $h; }
        foreach (array_keys((array)\App\Services\RulesService::DEFAULTS['fair_play_weights']) as $w) { $need[] = 'rule.fp_' . $w; }
        foreach (\App\Services\RulesService::POLICY_DEFAULTS as $k) { $need[] = $k; }
        // Notification and e-mail templates referenced by literal type names.
        $src = '';
        foreach (glob(ASF_BASE . '/app/{Services,Controllers}/*.php', GLOB_BRACE) as $f) { $src .= file_get_contents($f); }
        preg_match_all("/notify(?:TeamCaptain|Admins|Both)?\\([^,]+, '([a-z_]+)'/", $src, $m);
        preg_match_all("/notifyAdmins\\('([a-z_]+)'/", $src, $m2);
        foreach (array_filter(array_unique(array_merge($m[1], $m2[1])), fn($t) => !str_ends_with($t, '_')) as $t) { $need[] = 'notif.' . $t . '.title'; $need[] = 'notif.' . $t . '.body'; }
        preg_match_all("/emailDirect\\([^,]+, '([a-z_]+)'/", $src, $m3);
        foreach (array_unique(array_merge($m3[1], ['cert_otp', 'privacy_otp'])) as $t) { $need[] = 'mail.' . $t . '.subject'; $need[] = 'mail.' . $t . '.body'; }
        $missing = array_values(array_filter(array_unique($need), fn($k) => !isset($ms[$k])));
        $this->assertSame([], $missing, 'missing dynamic translations');
    }

    public function testEveryRouteHasAHandlerAndNonPublicRoutesAreGuarded(): void
    {
        $r = new Router();
        (require ASF_BASE . '/routes/web.php')($r);
        $public = '#^/($|about|tournament|rules|faq|contact|privacy|terms|announcements|matches|live|match/|standings|bracket|teams|player/|stats|top-scorers|awards|hall-of-fame|editions|register-team|verify-certificate/|api/public/|login|logout|signup|verify|forgot|reset/|invite/|join/|certificates|privacy-request|c/|checkin|theme\.css)#';
        $unguarded = [];
        foreach ($r->routes() as $rt) {
            [$c, $m] = $rt['handler'];
            $this->assertTrue(method_exists($c, $m), "handler $c::$m exists");
            if (preg_match($public, $rt['path'])) {
                continue;
            }
            $hasAuth = in_array('auth', $rt['mw'], true);
            $hasRole = (bool)array_filter($rt['mw'], fn($x) => str_starts_with($x, 'role:') || str_starts_with($x, 'perm:'));
            if (!$hasAuth || ($hasRole === false && !preg_match('#^/(account|notifications|api/notifications|api/push)#', $rt['path']))) {
                $unguarded[] = implode('|', $rt['methods']) . ' ' . $rt['path'];
            }
            if (str_starts_with($rt['path'], '/admin')) {
                $this->assertTrue(in_array('role:super_admin,admin', $rt['mw'], true), 'admin route role guard: ' . $rt['path']);
            }
        }
        $this->assertSame([], $unguarded, 'routes without auth/role guard');
    }
}
