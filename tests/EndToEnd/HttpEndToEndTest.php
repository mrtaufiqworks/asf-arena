<?php
declare(strict_types=1);

namespace Tests\EndToEnd;

use App\Core\Config;
use App\Core\DB;
use App\Core\Env;
use App\Integrations\Vault;
use App\Security\Totp;
use App\Services\AccountService;
use Tests\Fixtures as F;
use Tests\TestCase;

/** Tiny HTTP client with a cookie jar and CSRF-token extraction (curl). */
final class Http
{
    public int $status = 0;
    public string $body = '';
    public array $headers = [];
    public array $cookies = [];
    private string $token = '';
    private string $jar;

    public function __construct(private string $base)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'jar');
    }

    public function __destruct()
    {
        @unlink($this->jar);
    }

    public function get(string $path, bool $json = false): self
    {
        return $this->send('GET', $path, [], $json);
    }

    public function post(string $path, array $data = [], array $files = [], bool $json = false): self
    {
        return $this->send('POST', $path, $data, $json, $files);
    }

    public function send(string $method, string $path, array $data = [], bool $json = false, array $files = []): self
    {
        $ch = curl_init($this->base . $path);
        $h = ['Origin: ' . $this->base];
        $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 30];
        if ($json) {
            $h[] = 'Accept: application/json';
        }
        if ($method !== 'GET') {
            if ($json) {
                $h[] = 'Content-Type: application/json';
                $h[] = 'X-CSRF-Token: ' . $this->token;
                $o[CURLOPT_POSTFIELDS] = json_encode($data);
            } else {
                $data['_csrf'] ??= $this->token;
                foreach ($files as $k => $f) {
                    $data[$k] = new \CURLFile($f['tmp_name'], $f['type'], $f['name']);
                }
                $o[CURLOPT_POSTFIELDS] = $files ? $data : http_build_query($data);
            }
        }
        $o[CURLOPT_HTTPHEADER] = $h;
        curl_setopt_array($ch, $o);
        $raw = (string)curl_exec($ch);
        $this->status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $hs = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        unset($ch);
        $this->body = substr($raw, $hs);
        $this->headers = [];
        foreach (explode("\r\n", substr($raw, 0, $hs)) as $l) {
            if (str_contains($l, ':')) {
                [$k, $v] = explode(':', $l, 2);
                $k = strtolower(trim($k));
                if ($k === 'set-cookie') {
                    $this->cookies[] = trim($v);
                }
                $this->headers[$k] = trim($v);
            }
        }
        if (preg_match('/name="csrf-token" content="([a-f0-9]{64})"/', $this->body, $m) || preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $this->body, $m)) {
            $this->token = $m[1];
        }
        return $this;
    }

    public function location(): string
    {
        return $this->headers['location'] ?? '';
    }
}

/**
 * Real HTTP end-to-end test: starts PHP's built-in web server on the test database and
 * drives the browser-facing flows (forms, CSRF, cookies, uploads, redirects).
 * The built-in server is NOT the production web server (Apache/LiteSpeed on cPanel).
 */
final class HttpEndToEndTest extends TestCase
{
    private $proc = null;
    private string $base = '';

    private function startServer(): void
    {
        $port = 18000 + random_int(0, 1500);
        $this->base = 'http://127.0.0.1:' . $port;
        $env = [
            'APP_ENV=testing', 'APP_DEBUG=0', 'APP_URL=' . $this->base, 'DB_DSN=' . Env::get('DB_DSN'), 'DB_USER=' . (string)Env::get('DB_USER', ''), 'DB_PASS=' . (string)Env::get('DB_PASS', ''), 'STORAGE_PATH=' . Config::storage(),
            'KEYRING_PATH=' . Config::keyringPath(), 'PUBLIC_PATH=' . Config::publicPath(), 'VAULT_DRIVER=local', 'DOCUMENT_DRIVER=local', 'MAIL_DRIVER=file', 'SESSION_SECURE=0', 'TESTING_DB_GUARD=asftest',
        ];
        $envFile = $this->dir . '/server.env';
        file_put_contents($envFile, implode("\n", $env) . "\n");
        $cmd = [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', ASF_BASE . '/public', ASF_BASE . '/public/index.php'];
        $this->proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $this->dir . '/server.log', 'a'], 2 => ['file', $this->dir . '/server.log', 'a']], $pipes, ASF_BASE, ['ASF_ENV_FILE' => $envFile] + getenv());
        for ($i = 0; $i < 50; $i++) {
            usleep(100_000);
            if (@fsockopen('127.0.0.1', $port)) {
                return;
            }
        }
        throw new \RuntimeException('server did not start');
    }

    public function tearDownDatabase(): void
    {
        if ($this->proc) {
            proc_terminate($this->proc);
            proc_close($this->proc);
        }
        parent::tearDownDatabase();
    }

    private function noErrors(Http $c, string $what): void
    {
        $this->assertTrue($c->status < 500, "$what returned {$c->status}");
        $this->assertFalse((bool)preg_match('/<b>(Warning|Notice|Fatal error|Deprecated)<\/b>|Uncaught|Stack trace/', $c->body), "$what shows PHP errors");
    }

    private function lastMailLink(string $pattern): string
    {
        $files = glob(Config::storage('mail') . '/*.eml') ?: [];
        rsort($files);
        foreach ($files as $f) {
            $body = (string)file_get_contents($f);
            $body = quoted_printable_decode(str_replace("=\r\n", '', $body));
            if (preg_match($pattern, $body, $m)) {
                return $m[0];
            }
            if (preg_match('/\r?\n\r?\n([A-Za-z0-9+\/=\r\n]{40,})/', $body, $b64) && preg_match($pattern, (string)base64_decode(preg_replace('/\s+/', '', $b64[1])), $m)) {
                return $m[0];
            }
        }
        throw new \RuntimeException('mail link not found');
    }

    public function testBrowserFlowsOverRealHttp(): void
    {
        $ed = F::edition();
        $school = F::school('SEKOLAH UJIAN E2E');
        $invite = AccountService::bootstrapSuperAdmin('ADMIN E2E', 'admin.e2e@example.test');
        $this->startServer();

        // ---------------------------------------------------------------- public site & headers
        $anon = new Http($this->base);
        foreach (['/', '/live', '/matches', '/standings', '/bracket', '/teams', '/stats', '/awards', '/about', '/tournament', '/rules', '/register-team', '/certificates', '/privacy-request', '/login', '/signup'] as $p) {
            $anon->get($p);
            $this->assertSame(200, $anon->status, "GET $p");
            $this->noErrors($anon, $p);
        }
        $this->assertContains("script-src 'self'", $anon->headers['content-security-policy'] ?? '');
        $sid = implode(' ', array_filter($anon->cookies, fn($c) => str_starts_with($c, 'asf_sid=')));
        $this->assertContains('HttpOnly', $sid);
        $this->assertContains('SameSite=Lax', $sid);
        $anon->get('/assets/css/app.css');
        $this->assertSame(200, $anon->status);
        $anon->get('/admin');
        $this->assertSame(303, $anon->status);
        $this->assertSame('/login', $anon->location());

        // ---------------------------------------------------------------- Super Admin: invite → password → MFA
        $admin = new Http($this->base);
        $path = parse_url($invite, PHP_URL_PATH);
        $admin->get($path);
        $this->assertSame(200, $admin->status);
        $admin->post($path, ['password' => 'Frasa-Ujian-Panjang-2027', 'password_confirm' => 'Frasa-Ujian-Panjang-2027']);
        $this->assertSame(303, $admin->status);
        $admin->get($path);
        $this->assertTrue($admin->status === 303 || str_contains($admin->body, 'tidak sah') || str_contains($admin->body, 'invalid'), 'invite link is single-use');
        $admin->get('/login');
        $admin->post('/login', ['email' => 'admin.e2e@example.test', 'password' => 'Frasa-Ujian-Panjang-2027']);
        $this->assertSame('/account/mfa', $admin->location(), 'admin must enrol MFA');
        $admin->get('/admin');
        $this->assertSame('/account/mfa', $admin->location(), 'admin pages blocked until MFA');
        $admin->get('/account/mfa');
        preg_match('/class="secret">([A-Z2-7 ]+)</', $admin->body, $m);
        $secret = str_replace(' ', '', $m[1] ?? '');
        $this->assertSame(32, strlen($secret));
        $admin->post('/account/mfa', ['code' => Totp::code($secret, intdiv(time(), 30))]);
        $this->noErrors($admin, 'mfa confirm');
        $admin->get('/admin');
        $this->assertSame(200, $admin->status);
        foreach (['/admin/editions', '/admin/teams', '/admin/payments', '/admin/competition', '/admin/system/health', '/admin/system/audit', '/admin/users', '/admin/reports'] as $p) {
            $admin->get($p);
            $this->assertSame(200, $admin->status, "GET $p");
            $this->noErrors($admin, $p);
        }

        // ---------------------------------------------------------------- Captain sign-up → e-mail verification → approval
        $mykad = F::mykad(2006);
        $cap = new Http($this->base);
        $cap->get('/signup');
        $cap->post('/signup', ['full_name' => 'KAPTEN UJIAN SATU', 'email' => 'kapten.e2e@example.test', 'phone' => '012-3456789', 'mykad' => $mykad,
            'password' => 'Kapten-Frasa-Ujian-27', 'password_confirm' => 'Kapten-Frasa-Ujian-27', 'consent_data' => '1', 'consent_terms' => '1'], ['photo' => F::file('jpg')]);
        $this->assertSame(200, $cap->status, 'signup accepted');
        $this->noErrors($cap, 'signup');
        $db = DB::connection();
        $u = $db->one("SELECT * FROM users WHERE role = 'captain' ORDER BY id DESC LIMIT 1");
        $this->assertNotNull($u);
        $this->assertNotContains($mykad, json_encode($db->all('SELECT * FROM users')) . json_encode($db->all('SELECT * FROM identities')), 'no raw MyKad in MySQL');
        $verify = $this->lastMailLink('#/verify/[A-Za-z0-9_-]{20,100}#');
        $cap->get($verify);
        $this->noErrors($cap, 'verify');
        $cap->get('/login');
        $cap->post('/login', ['email' => 'kapten.e2e@example.test', 'password' => 'Kapten-Frasa-Ujian-27']);
        $this->assertTrue($cap->status === 303 && $cap->location() !== '/captain' || str_contains($cap->body, 'kelulusan'), 'not usable before approval');
        $admin->get('/admin/captains');
        $admin->post('/admin/captains/' . $u['id'] . '/decide', ['decision' => 'approve']);
        $this->assertSame(303, $admin->status);
        $this->assertSame('active', DB::connection()->val('SELECT status FROM users WHERE id = :id', ['id' => $u['id']]));

        // ---------------------------------------------------------------- Captain registers team with payment evidence
        $cap = new Http($this->base);
        $cap->get('/login');
        $cap->post('/login', ['email' => 'kapten.e2e@example.test', 'password' => 'Kapten-Frasa-Ujian-27']);
        $this->assertSame('/captain', $cap->location());
        $cap->get('/captain/team/register');
        $this->assertSame(200, $cap->status);
        preg_match('/name="idem" value="([A-Za-z0-9_-]+)"/', $cap->body, $idem);
        $cap->post('/captain/team/register', [
            'category_id' => $ed['c06'], 'school_id' => $school, 'name' => 'Harimau E2E', 'home_colour' => 'Biru', 'away_colour' => 'Putih',
            'manager_name' => 'Pengurus Ujian', 'manager_phone' => '0198765432', 'captain_jersey_home' => '10', 'captain_jersey_away' => '10', 'captain_spm_year' => '2023',
            'pay_kind' => 'deposit', 'pay_method' => 'bank', 'pay_reference' => 'E2E-REF-1', 'idem' => $idem[1] ?? '', 'declare_rules' => '1', 'declare_payment' => '1', 'declare_no_withdrawal' => '1',
        ], ['logo' => F::file('png'), 'evidence[0]' => F::file('pdf')]);
        $this->assertSame(303, $cap->status, 'team registration redirect');
        $form = ['category_id' => $ed['c06'], 'school_id' => $school, 'name' => 'Harimau E2E', 'home_colour' => 'Biru', 'away_colour' => 'Putih',
            'manager_name' => 'Pengurus Ujian', 'manager_phone' => '0198765432', 'captain_jersey_home' => '10', 'captain_jersey_away' => '10', 'captain_spm_year' => '2023',
            'pay_kind' => 'deposit', 'pay_method' => 'bank', 'pay_reference' => 'E2E-REF-1', 'idem' => $idem[1] ?? '', 'declare_rules' => '1', 'declare_payment' => '1', 'declare_no_withdrawal' => '1'];
        $cap->get('/captain');
        $cap->post('/captain/team/register', $form, ['logo' => F::file('png'), 'evidence[0]' => F::file('pdf')]); // double click / resubmission
        $this->assertTrue($cap->status < 500);
        $team = $db->one("SELECT * FROM teams WHERE name = 'HARIMAU E2E'") ?? $db->one('SELECT * FROM teams ORDER BY id DESC LIMIT 1');
        $this->assertNotNull($team);
        $this->assertSame('submitted', $team['status']);
        // Double submission with the same idempotency key does not create a second team.
        $this->assertSame(1, (int)$db->val('SELECT COUNT(*) FROM teams'));

        // ---------------------------------------------------------------- Admin verifies payment and approves team
        $sub = (int)$db->val('SELECT id FROM payment_submissions WHERE team_id = :t', ['t' => $team['id']]);
        $admin->get('/admin/payments');
        $admin->post('/admin/payments/' . $sub, ['decision' => 'approve']);
        $this->assertSame(303, $admin->status);
        $admin->get('/admin/teams/' . $team['id']);
        $admin->post('/admin/teams/' . $team['id'] . '/action', ['action' => 'approve']);
        $this->assertSame('approved', $db->val('SELECT status FROM teams WHERE id = :t', ['t' => $team['id']]));
        $receipt = (int)$db->val('SELECT id FROM receipts WHERE team_id = :t', ['t' => $team['id']]);
        $cap->get('/captain/receipts/' . $receipt);
        $this->assertSame('%PDF', substr($cap->body, 0, 4), 'captain downloads receipt PDF');
        foreach (['/captain', '/captain/team', '/captain/payments', '/captain/squad', '/captain/players/new', '/captain/attendance', '/captain/matches', '/captain/reports'] as $p) {
            $cap->get($p);
            $this->assertSame(200, $cap->status, "GET $p");
            $this->noErrors($cap, $p);
        }
        // Captain cannot reach admin or another team's data.
        $cap->get('/admin/teams');
        $this->assertSame(403, $cap->status);

        // ---------------------------------------------------------------- Logout invalidates the session
        $cap->post('/logout');
        $cap->get('/captain');
        $this->assertSame('/login', $cap->location());

        // ---------------------------------------------------------------- Server log has no PHP errors
        $log = (string)@file_get_contents($this->dir . '/server.log');
        $this->assertFalse((bool)preg_match('/PHP (Warning|Notice|Fatal|Deprecated)/', $log), 'no PHP errors in server log');
    }
}
