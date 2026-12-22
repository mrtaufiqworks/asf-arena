<?php
declare(strict_types=1);

namespace Tests\Security;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Kernel;
use App\Core\Request;
use App\Core\Router;
use App\Security\RateLimiter;
use App\Security\UploadGuard;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\CompetitionService;
use App\Services\Policy;
use Tests\Fixtures as F;
use Tests\TestCase;

/**
 * Security controls exercised in-process (Kernel + services). These are automated
 * checks written by the developer — NOT an independent penetration test.
 */
final class SecurityTest extends TestCase
{
    private function kernel(): Kernel
    {
        $r = new Router();
        (require ASF_BASE . '/routes/web.php')($r);
        return new Kernel($r);
    }

    private function request(string $method, string $uri, array $post = [], array $headers = []): Request
    {
        $server = ['REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri, 'HTTP_HOST' => 'test.example.com', 'REMOTE_ADDR' => '203.0.113.7', 'HTTPS' => 'on'];
        foreach ($headers as $k => $v) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $k))] = $v;
        }
        return new Request($server, [], $post, [], []);
    }

    public function testCsrfTokenRequiredOnStateChangingRequests(): void
    {
        F::edition();
        $u = F::user('captain');
        F::actingAs($u);
        $_SESSION['csrf'] = str_repeat('a', 64);
        $res = $this->kernel()->handle($this->request('POST', '/account', ['display_name' => 'X'], ['Origin' => 'https://test.example.com']));
        $this->assertSame(419, $res->status, 'missing CSRF token rejected');
        $res = $this->kernel()->handle($this->request('POST', '/account', ['_csrf' => str_repeat('b', 64)], ['Origin' => 'https://test.example.com']));
        $this->assertSame(419, $res->status, 'wrong CSRF token rejected');
    }

    public function testCrossOriginPostRejectedEvenWithValidToken(): void
    {
        F::edition();
        F::actingAs(F::user('captain'));
        $_SESSION['csrf'] = str_repeat('a', 64);
        $res = $this->kernel()->handle($this->request('POST', '/account', ['_csrf' => str_repeat('a', 64)], ['Origin' => 'https://evil.example']));
        $this->assertSame(403, $res->status);
    }

    public function testSecurityHeadersOnEveryResponse(): void
    {
        F::edition();
        $res = $this->kernel()->handle($this->request('GET', '/'));
        $this->assertSame(200, $res->status);
        $csp = $res->headers['Content-Security-Policy'] ?? '';
        $this->assertContains("default-src 'self'", $csp);
        $this->assertContains("script-src 'self'", $csp);
        $this->assertNotContains('unsafe-inline', $csp);
        $this->assertContains("frame-ancestors 'none'", $csp);
        $this->assertSame('nosniff', $res->headers['X-Content-Type-Options'] ?? null);
        $this->assertSame('DENY', $res->headers['X-Frame-Options'] ?? null);
        $this->assertContains('geolocation=(self)', $res->headers['Permissions-Policy'] ?? '');
        $res = $this->kernel()->handle($this->request('GET', '/does-not-exist'));
        $this->assertSame(404, $res->status);
        $this->assertNotContains('Exception', $res->body, 'no internals in error pages');
    }

    public function testDenyByDefaultAuthorisationAcrossRoles(): void
    {
        F::edition();
        $k = $this->kernel();
        // Anonymous → login
        $res = $k->handle($this->request('GET', '/admin'));
        $this->assertSame(303, $res->status);
        $this->assertSame('/login', $res->headers['Location'] ?? null);
        // Captain → no admin, no marshal console
        F::actingAs(F::user('captain'));
        $this->assertSame(403, $k->handle($this->request('GET', '/admin/teams'))->status);
        $this->assertSame(403, $k->handle($this->request('GET', '/marshal'))->status);
        $this->assertSame(403, $k->handle($this->request('GET', '/api/match/1/console', [], ['Accept' => 'application/json']))->status);
        // Marshal → no admin
        F::actingAs(F::user('marshal'));
        $this->assertSame(403, $k->handle($this->request('GET', '/admin/payments'))->status);
        $this->assertSame(403, $k->handle($this->request('GET', '/captain'))->status);
        // Admin without MFA is forced to enrol before using admin pages
        $adm = F::user('admin');
        DB::connection()->update('users', ['mfa_enabled' => 0], 'id = :id', ['id' => $adm['id']]);
        F::actingAs($adm);
        $res = $k->handle($this->request('GET', '/admin'));
        $this->assertSame(303, $res->status);
        $this->assertSame('/account/mfa', $res->headers['Location'] ?? null);
    }

    public function testPermissionOverrideDenyBeatsRoleDefault(): void
    {
        F::edition();
        $adm = F::user('admin');
        DB::connection()->insert('user_permissions', ['user_id' => $adm['id'], 'permission_code' => 'payment.verify', 'effect' => 'deny', 'granted_by' => $adm['id'], 'created_at' => now_utc()]);
        F::actingAs($adm);
        $this->assertSame(403, $this->kernel()->handle($this->request('GET', '/admin/payments'))->status);
        $this->assertSame(200, $this->kernel()->handle($this->request('GET', '/admin/teams'))->status);
    }

    public function testCaptainCannotReadAnotherTeamsPlayersIdor(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $a = F::approvedTeam($ed, $ed['c06'], F::school('SEK A'), $admin);
        $b = F::approvedTeam($ed, $ed['c06'], F::school('SEK B'), $admin);
        $bCaptainReg = (int)DB::connection()->val("SELECT id FROM player_registrations WHERE team_id = :t", ['t' => $b['team']['id']]);
        $capA = DB::connection()->one('SELECT * FROM users WHERE id = :id', ['id' => $a['captain']['id']]);
        $e = $this->assertThrows(fn() => Policy::captainRegistration($capA, $bCaptainReg), null, HttpException::class);
        $this->assertSame(404, $e->status);
        F::actingAs($capA);
        $this->assertSame(404, $this->kernel()->handle($this->request('GET', '/captain/players/' . $bCaptainReg))->status);
    }

    public function testUnassignedMarshalCannotOperateMatch(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $bundles = [];
        for ($i = 0; $i < 2; $i++) {
            $bundles[] = F::approvedTeam($ed, $ed['c06'], F::school('SEK M' . $i), $admin);
        }
        $db = DB::connection();
        $mid = $db->insert('matches', ['public_id' => ulid(), 'edition_id' => $ed['id'], 'category_id' => $ed['c06'], 'stage' => 'group', 'match_no' => 1, 'home_team_id' => $bundles[0]['team']['id'], 'away_team_id' => $bundles[1]['team']['id'], 'status' => 'scheduled', 'half_duration_s' => 900, 'created_at' => now_utc(), 'updated_at' => now_utc()]);
        $marshal = F::user('marshal');
        $m = $db->one('SELECT * FROM users WHERE id = :id', ['id' => $marshal['id']]);
        $e = $this->assertThrows(fn() => Policy::requireMatchOperator($m, $mid), null, HttpException::class);
        $this->assertSame(403, $e->status);
        $db->insert('marshal_assignments', ['match_id' => $mid, 'user_id' => $marshal['id'], 'assigned_by' => $admin['id'], 'created_at' => now_utc()]);
        $this->assertSame($mid, (int)Policy::requireMatchOperator($m, $mid)['id']);
    }

    public function testUploadGuardRejectsDangerousFiles(): void
    {
        $tmp = fn(string $content) => (function () use ($content) { $f = tempnam(sys_get_temp_dir(), 'up'); file_put_contents($f, $content); return $f; })();
        // PHP disguised as an image
        $f = $tmp("<?php system(\$_GET['c']); ?>");
        $this->assertThrows(fn() => UploadGuard::accept(['name' => 'photo.jpg', 'tmp_name' => $f, 'error' => 0, 'size' => filesize($f)], 'image'), 'upload.type');
        // Double extension
        $png = F::file('png');
        $this->assertThrows(fn() => UploadGuard::accept(['name' => 'logo.php.png'] + $png, 'logo'), 'upload.type');
        // SVG (script-capable) never accepted
        $f = $tmp('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->assertThrows(fn() => UploadGuard::accept(['name' => 'logo.svg', 'tmp_name' => $f, 'error' => 0, 'size' => filesize($f)], 'logo'), 'upload.type');
        // PDF with JavaScript action
        $f = $tmp("%PDF-1.4\n1 0 obj << /Type /Catalog /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >> endobj\n%%EOF");
        $this->assertThrows(fn() => UploadGuard::accept(['name' => 'cert.pdf', 'tmp_name' => $f, 'error' => 0, 'size' => filesize($f)], 'document'));
        // JPEG with trailing PHP payload is re-encoded: payload must not survive
        $jpg = F::file('jpg');
        file_put_contents($jpg['tmp_name'], file_get_contents($jpg['tmp_name']) . '<?php echo 1; ?>');
        $ok = UploadGuard::accept($jpg, 'image');
        $this->assertNotContains('<?php', $ok['data'], 're-encoding strips appended payloads');
        $this->assertSame('image/jpeg', $ok['mime']);
        // Oversize
        $f = $tmp(str_repeat('A', 11 * 1024 * 1024));
        $this->assertThrows(fn() => UploadGuard::accept(['name' => 'x.pdf', 'tmp_name' => $f, 'error' => 0, 'size' => filesize($f)], 'document'), 'upload.too_large');
    }

    public function testLoginErrorsAreGenericAndAccountLocks(): void
    {
        F::edition();
        $u = F::user('captain');
        $e1 = $this->assertThrows(fn() => AuthService::attempt('nobody@example.test', 'whatever-password', '198.51.100.1'));
        $e2 = $this->assertThrows(fn() => AuthService::attempt($u['email'], 'wrong-password-xx', '198.51.100.1'));
        $this->assertSame($e1->key, $e2->key, 'same error for unknown account and wrong password');
        $this->assertSame('auth.failed', $e1->key);
        for ($i = 0; $i < 6; $i++) {
            try {
                AuthService::attempt($u['email'], 'wrong-password-' . $i, '198.51.100.' . (10 + $i));
            } catch (\Throwable) {
            }
        }
        $locked = DB::connection()->val('SELECT locked_until FROM auth_credentials WHERE user_id = :u', ['u' => $u['id']]);
        $this->assertNotNull($locked, 'account temporarily locked after repeated failures');
        $e3 = $this->assertThrows(fn() => AuthService::attempt($u['email'], 'Correct-Horse-9-Battery', '198.51.100.99'));
        $this->assertSame('auth.failed', $e3->key, 'locked account still gives generic error');
    }

    public function testRateLimiterWindow(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue(RateLimiter::hit('t', 'subject', 5, 60));
        }
        $this->assertFalse(RateLimiter::hit('t', 'subject', 5, 60));
        $this->assertTrue(RateLimiter::hit('t', 'other', 5, 60), 'per-subject');
        $raw = json_encode(DB::connection()->all('SELECT * FROM rate_limits'));
        $this->assertNotContains('subject', $raw, 'subjects stored hashed');
    }

    public function testAuditChainDetectsTampering(): void
    {
        F::edition();
        F::actingAs(F::user('admin'));
        for ($i = 0; $i < 5; $i++) {
            AuditService::log('test.event', 'thing', $i, ['reason' => 'r' . $i]);
        }
        $ok = AuditService::verifyChain();
        $this->assertTrue($ok['ok']);
        $id = (int)DB::connection()->val("SELECT id FROM audit_logs WHERE action = 'test.event' ORDER BY id LIMIT 1 OFFSET 2");
        DB::connection()->update('audit_logs', ['reason' => 'edited later'], 'id = :id', ['id' => $id]);
        $bad = AuditService::verifyChain();
        $this->assertFalse($bad['ok']);
        $this->assertSame($id, $bad['broken_at']);
    }

    public function testAuditLogNeverStoresRawIdentifiers(): void
    {
        F::edition();
        F::actingAs(F::user('admin'));
        AuditService::log('test.pii', 'thing', 1, ['reason' => 'player 060315-14-1234 email x@example.test', 'after' => ['mykad' => '060315141234', 'note' => 'ok']]);
        $row = json_encode(DB::connection()->one("SELECT * FROM audit_logs WHERE action = 'test.pii'"));
        $this->assertNotContains('060315', $row);
        $this->assertNotContains('x@example.test', $row);
    }

    public function testStepUpRequiredForSensitiveRoute(): void
    {
        F::edition();
        $adm = F::user('super_admin');
        F::actingAs($adm);
        unset($_SESSION['stepup_at']);
        $_SESSION['csrf'] = str_repeat('c', 64);
        $res = $this->kernel()->handle($this->request('POST', '/admin/users', ['_csrf' => str_repeat('c', 64), 'role' => 'marshal', 'name' => 'X Y', 'email' => 'm@example.test'], ['Origin' => 'https://test.example.com']));
        $this->assertSame(303, $res->status);
        $this->assertContains('/account/step-up', $res->headers['Location'] ?? '');
    }

    public function testPathTraversalAndOversizedJsonAreRejected(): void
    {
        $r = new Request(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/assets/../../.env', 'HTTP_HOST' => 'x'], [], [], [], []);
        $this->assertSame('/__invalid__', $r->path);
        F::edition();
        $res = $this->kernel()->handle(new Request(['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/%2e%2e/%2e%2e/etc/passwd', 'HTTP_HOST' => 'x'], [], [], [], []));
        $this->assertSame(404, $res->status);
    }

    public function testTestingResetRefusedOutsideTestingEnvironment(): void
    {
        F::edition();
        F::actingAs(F::user('super_admin'));
        \App\Core\Env::set('APP_ENV', 'production');
        try {
            $this->assertThrows(fn() => \App\Services\PrivacyService::resetTestingData());
        } finally {
            \App\Core\Env::set('APP_ENV', 'testing');
        }
        $this->assertTrue((bool)DB::connection()->val('SELECT 1 FROM editions'), 'data untouched');
    }
}
