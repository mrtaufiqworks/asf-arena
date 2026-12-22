<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Core\Response;
use App\Core\RuleException;
use App\Core\Session;
use App\Services\AccountService;
use App\Services\AuthService;
use App\Services\NotificationService;
use App\Services\PermissionService;

final class AuthController extends Controller
{
    private function home(array $u): string
    {
        return match ($u['role']) { 'captain' => '/captain', 'marshal' => '/marshal', default => '/admin' };
    }

    public function loginForm(Request $r): Response
    {
        if ($u = AuthService::user()) {
            return Response::redirect($this->home($u));
        }
        return $this->view('auth/login', ['title' => t('auth.login')], 'layouts/bare');
    }

    public function login(Request $r): Response
    {
        $d = $this->validate($r, ['email' => 'required|email', 'password' => 'required|string|max:128']);
        $res = AuthService::attempt($d['email'], $d['password'], $r->ip());
        if ($res === 'mfa') {
            return Response::redirect('/login/mfa');
        }
        $u = AuthService::user();
        if (in_array($u['role'], ['admin', 'super_admin'], true) && !(int)$u['mfa_enabled']) {
            return $this->redirect('/account/mfa', 'auth.mfa_required_setup', 'info');
        }
        return Response::redirect($this->home($u));
    }

    public function mfaForm(Request $r): Response
    {
        if (empty($_SESSION['mfa_uid'])) {
            return Response::redirect('/login');
        }
        return $this->view('auth/mfa', ['title' => t('auth.mfa')], 'layouts/bare');
    }

    public function mfa(Request $r): Response
    {
        $d = $this->validate($r, ['code' => 'required|string|max:20']);
        AuthService::verifyMfa($d['code'], $r->ip());
        return Response::redirect($this->home(AuthService::user()));
    }

    public function logout(Request $r): Response
    {
        AuthService::logout();
        Session::start();
        return $this->redirect('/login', 'auth.logged_out');
    }

    public function signupForm(Request $r): Response
    {
        return $this->view('auth/signup', ['title' => t('auth.signup')], 'layouts/bare');
    }

    public function signup(Request $r): Response
    {
        $d = $this->validate($r, [
            'full_name' => 'required|name', 'email' => 'required|email', 'phone' => 'required|phone', 'mykad' => 'required|mykad',
            'password' => 'required|password', 'password_confirm' => 'required|string', 'consent_data' => 'accepted', 'consent_terms' => 'accepted',
        ]);
        if (!hash_equals($d['password'], $d['password_confirm'])) {
            throw new \App\Core\ValidationException(['password_confirm' => ['val.password_mismatch']]);
        }
        $photo = $this->upload($r, 'photo', 'image');
        AccountService::registerCaptain($d, $photo, $r->ip());
        return $this->view('auth/notice', ['title' => t('auth.check_email'), 'message' => t('auth.signup_sent')], 'layouts/bare');
    }

    public function verify(Request $r): Response
    {
        AccountService::verifyEmail((string)$r->params['token']);
        return $this->view('auth/notice', ['title' => t('auth.verified'), 'message' => t('auth.verified_pending_approval')], 'layouts/bare');
    }

    public function resendVerification(Request $r): Response
    {
        $d = $this->validate($r, ['email' => 'required|email']);
        AccountService::resendVerification($d['email'], $r->ip());
        return $this->view('auth/notice', ['title' => t('auth.check_email'), 'message' => t('auth.generic_sent')], 'layouts/bare');
    }

    public function forgotForm(Request $r): Response
    {
        return $this->view('auth/forgot', ['title' => t('auth.forgot')], 'layouts/bare');
    }

    public function forgot(Request $r): Response
    {
        $d = $this->validate($r, ['email' => 'required|email']);
        AuthService::requestPasswordReset($d['email'], $r->ip());
        return $this->view('auth/notice', ['title' => t('auth.check_email'), 'message' => t('auth.generic_sent')], 'layouts/bare');
    }

    public function resetForm(Request $r): Response
    {
        $purpose = str_starts_with($r->path, '/invite') ? 'invite' : 'reset';
        $valid = AuthService::peekEmailToken((string)$r->params['token'], $purpose) !== null;
        return $this->view('auth/reset', ['title' => t($purpose === 'invite' ? 'auth.set_password' : 'auth.reset'), 'valid' => $valid, 'token' => $r->params['token'], 'purpose' => $purpose], 'layouts/bare');
    }

    public function reset(Request $r): Response
    {
        $purpose = str_starts_with($r->path, '/invite') ? 'invite' : 'reset';
        $d = $this->validate($r, ['password' => 'required|password', 'password_confirm' => 'required|string']);
        if (!hash_equals($d['password'], $d['password_confirm'])) {
            throw new \App\Core\ValidationException(['password_confirm' => ['val.password_mismatch']]);
        }
        AuthService::resetPassword((string)$r->params['token'], $d['password'], $purpose);
        return $this->redirect('/login', 'auth.password_updated');
    }

    // ------------------------------------------------------------ account

    public function account(Request $r): Response
    {
        $u = $this->user();
        $contact = AccountService::privateContact($u);
        return $this->view('account/index', ['title' => t('nav.account'), 'u' => $u, 'contact' => $contact, 'perms' => PermissionService::has($u, 'system.settings') ? [] : PermissionService::effective($u)]);
    }

    public function updateAccount(Request $r): Response
    {
        $u = $this->user();
        $d = $this->validate($r, ['locale' => 'required|in:ms,en']);
        DB::connection()->update('users', ['locale' => $d['locale'], 'updated_at' => now_utc()], 'id = :id', ['id' => $u['id']]);
        $_SESSION['locale'] = $d['locale'];
        \App\Core\I18n::setLocale($d['locale']);
        return $this->back($r, 'ui.saved');
    }

    public function changePassword(Request $r): Response
    {
        $d = $this->validate($r, ['current_password' => 'required|string|max:128', 'password' => 'required|password', 'password_confirm' => 'required|string']);
        if (!hash_equals($d['password'], $d['password_confirm'])) {
            throw new \App\Core\ValidationException(['password_confirm' => ['val.password_mismatch']]);
        }
        AuthService::changePassword($d['current_password'], $d['password']);
        return $this->back($r, 'auth.password_updated');
    }

    public function mfaSetup(Request $r): Response
    {
        $u = $this->user();
        if ((int)$u['mfa_enabled']) {
            return $this->view('account/mfa', ['title' => t('auth.mfa'), 'enabled' => true]);
        }
        $data = AuthService::beginMfa();
        return $this->view('account/mfa', ['title' => t('auth.mfa'), 'enabled' => false, 'secret' => $data['secret'], 'uri' => $data['uri'], 'scripts' => ['vendor/qrcode.js', 'qr.js']]);
    }

    public function mfaConfirm(Request $r): Response
    {
        $d = $this->validate($r, ['code' => 'required|regex:/^\d{6}$/']);
        $codes = AuthService::confirmMfa($d['code']);
        return $this->view('account/mfa_codes', ['title' => t('auth.mfa'), 'codes' => $codes]);
    }

    public function stepUpForm(Request $r): Response
    {
        $next = (string)($r->query['next'] ?? '/');
        return $this->view('account/stepup', ['title' => t('auth.stepup'), 'next' => preg_match('#^/(?![/\\\\])#', $next) ? $next : '/', 'mfa' => (int)$this->user()['mfa_enabled']]);
    }

    public function stepUp(Request $r): Response
    {
        $d = $this->validate($r, ['password' => 'required|string|max:128', 'code' => 'nullable|string|max:20', 'next' => 'nullable|string|max:300']);
        AuthService::stepUp($d['password'], (string)$d['code']);
        return Response::redirect(preg_match('#^/(?![/\\\\])#', (string)$d['next']) ? (string)$d['next'] : '/');
    }

    public function sessions(Request $r): Response
    {
        $u = $this->user();
        $rows = DB::connection()->all('SELECT id, user_agent, created_at, last_activity FROM sessions WHERE user_id = :u ORDER BY last_activity DESC', ['u' => $u['id']]);
        return $this->view('account/sessions', ['title' => t('nav.sessions'), 'rows' => $rows, 'current' => Session::currentKey()]);
    }

    public function revokeSessions(Request $r): Response
    {
        $u = $this->user();
        $n = Session::revokeUser((int)$u['id'], session_id() ?: null);
        \App\Services\AuditService::log('auth.sessions_revoked', 'user', $u['public_id'], ['after' => ['count' => $n]]);
        return $this->back($r, 'auth.sessions_revoked');
    }

    public function notifications(Request $r): Response
    {
        $u = $this->user();
        $rows = DB::connection()->all('SELECT * FROM notifications WHERE user_id = :u ORDER BY id DESC LIMIT 100', ['u' => $u['id']]);
        return $this->view('account/notifications', ['title' => t('nav.notifications'), 'rows' => $rows]);
    }

    public function markRead(Request $r): Response
    {
        $u = $this->user();
        DB::connection()->run('UPDATE notifications SET read_at = :n WHERE user_id = :u AND read_at IS NULL', ['n' => now_utc(), 'u' => $u['id']]);
        return $r->wantsJson() ? $this->json(['ok' => true]) : $this->back($r);
    }

    /** Service worker fetches content after a payload-less push (no data on lock screen). */
    public function latestNotification(Request $r): Response
    {
        $u = $this->user();
        $n = DB::connection()->one('SELECT ntype, link FROM notifications WHERE user_id = :u ORDER BY id DESC LIMIT 1', ['u' => $u['id']]);
        return $this->json(['title' => 'ASF ARENA', 'body' => t('notif.generic'), 'link' => $n['link'] ?? '/', 'unread' => NotificationService::unreadCount((int)$u['id'])]);
    }

    public function pushSubscribe(Request $r): Response
    {
        $u = $this->user();
        $ep = (string)($r->body['endpoint'] ?? '');
        $p256 = (string)($r->body['keys']['p256dh'] ?? '');
        $auth = (string)($r->body['keys']['auth'] ?? '');
        $host = strtolower((string)parse_url($ep, PHP_URL_HOST));
        if (!str_starts_with($ep, 'https://') || strlen($ep) > 1000 || !preg_match('/^[A-Za-z0-9_-]{20,200}$/', $p256) || !preg_match('/^[A-Za-z0-9_-]{8,100}$/', $auth) || !in_array($host, \App\Integrations\HttpClient::ALLOWED_HOSTS, true) && !str_ends_with($host, '.notify.windows.com') && !str_ends_with($host, '.push.apple.com')) {
            throw new RuleException('push.invalid', [], 422);
        }
        $db = DB::connection();
        $h = hash('sha256', $ep);
        $db->run('DELETE FROM push_subscriptions WHERE endpoint_hash = :h', ['h' => $h]);
        $db->insert('push_subscriptions', ['user_id' => $u['id'], 'endpoint_hash' => $h, 'endpoint' => $ep, 'p256dh' => $p256, 'auth_secret' => $auth, 'created_at' => now_utc()]);
        return $this->json(['ok' => true]);
    }

    public function pushUnsubscribe(Request $r): Response
    {
        $u = $this->user();
        DB::connection()->run('DELETE FROM push_subscriptions WHERE user_id = :u AND endpoint_hash = :h', ['u' => $u['id'], 'h' => hash('sha256', (string)($r->body['endpoint'] ?? ''))]);
        return $this->json(['ok' => true]);
    }
}
