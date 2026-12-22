<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Integrations\GoogleAuth;
use App\Services\AccountService;
use App\Services\AuditService;
use App\Services\AuthService;
use App\Services\BackupService;
use App\Services\DocumentService;
use App\Services\EditionService;
use App\Services\HealthService;
use App\Services\NotificationService;
use App\Services\OutboxService;
use App\Services\PermissionService;
use App\Services\PrivacyService;
use App\Services\ReportService;
use App\Services\SettingsService;

/** Users & permissions, content, reports, privacy, system settings/health/audit/jobs/backups. */
final class AdminSystemController extends Controller
{
    // ------------------------------------------------------------ users

    public function users(Request $r): Response
    {
        $role = in_array($r->query['role'] ?? '', ['super_admin', 'admin', 'marshal', 'captain'], true) ? $r->query['role'] : 'marshal';
        $rows = DB::connection()->all('SELECT u.*, (SELECT COUNT(*) FROM sessions s WHERE s.user_id = u.id) AS sessions FROM users u WHERE u.role = :r ORDER BY u.display_name LIMIT 500', ['r' => $role]);
        return $this->view('admin/users', ['title' => t('nav.users'), 'rows' => $rows, 'role' => $role, 'isSuper' => $this->user()['role'] === 'super_admin']);
    }

    public function userCreate(Request $r): Response
    {
        $d = $this->validate($r, ['role' => 'required|in:admin,marshal', 'name' => 'required|name', 'email' => 'required|email', 'phone' => 'nullable|phone']);
        AccountService::createStaff($d['role'], $d['name'], $d['email'], $d['phone'] ?: null);
        return $this->back($r, 'users.invited');
    }

    public function userShow(Request $r): Response
    {
        $u = DB::connection()->one('SELECT * FROM users WHERE id = :id', ['id' => $this->idParam($r)]) ?? throw new HttpException(404);
        $overrides = array_column(DB::connection()->all('SELECT permission_code, effect FROM user_permissions WHERE user_id = :u', ['u' => $u['id']]), 'effect', 'permission_code');
        $defaults = $u['role'] === 'super_admin' ? array_keys(PermissionService::CATALOG) : array_column(DB::connection()->all('SELECT permission_code FROM role_permissions WHERE role = :r', ['r' => $u['role']]), 'permission_code');
        return $this->view('admin/user', ['title' => $u['display_name'], 'u' => $u, 'overrides' => $overrides, 'defaults' => $defaults, 'catalog' => PermissionService::CATALOG, 'sessions' => DB::connection()->all('SELECT id, user_agent, created_at, last_activity FROM sessions WHERE user_id = :u', ['u' => $u['id']]), 'isSuper' => $this->user()['role'] === 'super_admin']);
    }

    public function userAction(Request $r): Response
    {
        $id = $this->idParam($r);
        $actor = $this->user();
        switch ((string)($r->body['action'] ?? '')) {
            case 'suspend': AccountService::setStatus($id, 'suspended', $this->reason($r)); break;
            case 'activate': AccountService::setStatus($id, 'active', $this->reason($r)); break;
            case 'disable': AccountService::setStatus($id, 'disabled', $this->reason($r)); break;
            case 'revoke_sessions':
                Session::revokeUser($id);
                AuditService::log('security.sessions_revoked', 'user', $id, ['reason' => $this->reason($r)]);
                break;
            case 'reset_mfa':
                if ($actor['role'] !== 'super_admin' || !PermissionService::has($actor, 'system.security')) {
                    throw new HttpException(403);
                }
                AuthService::requireStepUp();
                AuthService::resetMfa($id, $this->reason($r));
                break;
            case 'permission':
                if (!PermissionService::has($actor, 'system.permissions')) {
                    throw new HttpException(403);
                }
                AuthService::requireStepUp();
                $d = $this->validate($r, ['code' => 'required|string|max:80', 'effect' => 'nullable|in:grant,deny']);
                AccountService::setPermission($id, $d['code'], $d['effect'] ?: null);
                break;
            case 'resend_invite':
                $u = DB::connection()->one('SELECT * FROM users WHERE id = :id', ['id' => $id]) ?? throw new HttpException(404);
                $email = AccountService::privateContact($u)['email'] ?? null;
                if ($email && in_array($u['role'], ['admin', 'marshal'], true)) {
                    $token = AuthService::issueEmailToken($id, 'invite', 72 * 3600);
                    NotificationService::emailDirect($email, 'staff_invite', ['link' => Config::appUrl() . '/invite/' . $token, 'role' => t('role.' . $u['role'])]);
                    AuditService::log('account.invite_resent', 'user', $u['public_id']);
                }
                break;
            default: throw new HttpException(400);
        }
        return $this->back($r, 'ui.done_ok');
    }

    // ------------------------------------------------------------ content

    public function content(Request $r): Response
    {
        $db = DB::connection();
        $ed = EditionService::active();
        return $this->view('admin/content', [
            'title' => t('nav.content'), 'ann' => $db->all('SELECT * FROM announcements ORDER BY id DESC LIMIT 100'),
            'sponsors' => $db->all('SELECT * FROM sponsors ORDER BY sort_order, id'), 'ed' => $ed,
            'cats' => $ed ? EditionService::categories((int)$ed['id']) : [], 'teams' => $ed ? $db->all("SELECT id, name FROM teams WHERE edition_id = :e AND status = 'approved' ORDER BY name", ['e' => $ed['id']]) : [],
            'pages' => ['about', 'tournament', 'rules', 'faq', 'contact', 'privacy', 'terms'], 'settings' => SettingsService::all(),
        ]);
    }

    public function announce(Request $r): Response
    {
        $d = $this->validate($r, ['title_ms' => 'required|string|max:160', 'title_en' => 'required|string|max:160', 'body_ms' => 'required|string|max:5000', 'body_en' => 'required|string|max:5000', 'audience' => 'required|in:public,all_users,captains,category,teams,marshals', 'audience_ids' => 'nullable|ids', 'is_public' => 'bool', 'is_pinned' => 'bool']);
        $ed = EditionService::active();
        $id = DB::connection()->insert('announcements', [
            'edition_id' => $ed['id'] ?? null, 'title_ms' => $d['title_ms'], 'title_en' => $d['title_en'], 'body_ms' => $d['body_ms'], 'body_en' => $d['body_en'],
            'audience' => $d['audience'], 'audience_ids' => $d['audience_ids'] ? implode(',', $d['audience_ids']) : null,
            'is_public' => (int)($d['is_public'] || $d['audience'] === 'public'), 'is_pinned' => (int)$d['is_pinned'], 'published_at' => now_utc(), 'created_by' => $this->user()['id'], 'created_at' => now_utc(),
        ]);
        $n = $d['audience'] === 'public' ? 0 : NotificationService::announce($id);
        AuditService::log('content.announcement', 'announcement', $id, ['after' => ['audience' => $d['audience'], 'recipients' => $n]]);
        flash('success', t('content.announced', ['n' => $n]));
        return $this->back($r);
    }

    public function announcementDelete(Request $r): Response
    {
        $id = $this->idParam($r);
        DB::connection()->update('announcements', ['published_at' => null, 'is_public' => 0], 'id = :id', ['id' => $id]);
        AuditService::log('content.announcement_unpublished', 'announcement', $id);
        return $this->back($r, 'ui.done_ok');
    }

    public function sponsorSave(Request $r): Response
    {
        $d = $this->validate($r, ['name' => 'required|string|max:120', 'tier' => 'required|in:title,gold,partner,media', 'url' => 'nullable|url', 'sort_order' => 'nullable|int']);
        $logo = $this->upload($r, 'logo', 'logo', false);
        $path = $logo ? DocumentService::publishImage('sponsors', $logo) : null;
        $ed = EditionService::active();
        DB::connection()->insert('sponsors', ['edition_id' => $ed['id'] ?? null, 'name' => $d['name'], 'tier' => $d['tier'], 'logo_path' => $path, 'url' => $d['url'] ?: null, 'sort_order' => (int)($d['sort_order'] ?: 0), 'is_active' => 1]);
        AuditService::log('content.sponsor_added', 'sponsor', null, ['after' => ['name' => $d['name']]]);
        return $this->back($r, 'ui.saved');
    }

    public function sponsorToggle(Request $r): Response
    {
        DB::connection()->run('UPDATE sponsors SET is_active = 1 - is_active WHERE id = :id', ['id' => $this->idParam($r)]);
        return $this->back($r, 'ui.saved');
    }

    public function pagesSave(Request $r): Response
    {
        $u = $this->user();
        foreach (['about', 'tournament', 'rules', 'faq', 'contact', 'privacy', 'terms'] as $p) {
            foreach (['ms', 'en'] as $l) {
                $k = $p . '_' . $l;
                if (isset($r->body[$k]) && is_string($r->body[$k]) && mb_strlen($r->body[$k]) <= 20000) {
                    SettingsService::set($k, $r->body[$k], (int)$u['id']);
                }
            }
        }
        foreach (['contact_email', 'contact_phone', 'bank_details', 'site_tagline_ms', 'site_tagline_en'] as $k) {
            if (isset($r->body[$k]) && is_string($r->body[$k]) && mb_strlen($r->body[$k]) <= 2000) {
                SettingsService::set($k, trim($r->body[$k]), (int)$u['id']);
            }
        }
        AuditService::log('content.pages_saved', 'settings', null);
        return $this->back($r, 'ui.saved');
    }

    // ------------------------------------------------------------ reports

    public function reports(Request $r): Response
    {
        $ed = $this->activeEdition();
        return $this->view('admin/reports', ['title' => t('nav.reports'), 'codes' => array_keys(ReportService::REPORTS), 'cats' => EditionService::categories((int)$ed['id']), 'u' => $this->user()]);
    }

    public function report(Request $r): Response
    {
        $u = $this->user();
        $ed = $this->activeEdition();
        $code = (string)$r->params['code'];
        $fmt = in_array($r->query['format'] ?? 'pdf', ['pdf', 'xlsx', 'csv'], true) ? (string)$r->query['format'] : 'pdf';
        ReportService::scopeFor($u, $code);
        $rep = ReportService::build($code, (int)$ed['id'], $r->int('cat') ?: null, null);
        AuditService::log('report.export', 'report', $code, ['edition_id' => (int)$ed['id'], 'after' => ['format' => $fmt, 'rows' => count($rep['rows'])]]);
        return ReportService::render($rep, $fmt, $ed['name']);
    }

    // ------------------------------------------------------------ privacy

    public function privacy(Request $r): Response
    {
        $rows = DB::connection()->all('SELECT d.*, i.full_name FROM data_requests d JOIN identities i ON i.id = d.identity_id ORDER BY d.status = \'open\' DESC, d.id DESC LIMIT 200');
        $view = null;
        if ($r->int('view')) {
            foreach ($rows as $row) {
                if ((int)$row['id'] === $r->int('view')) {
                    AuthService::requireStepUp();
                    $view = ['id' => $row['id'], 'text' => PrivacyService::details($row)];
                }
            }
        }
        return $this->view('admin/privacy', ['title' => t('nav.privacy'), 'rows' => $rows, 'viewed' => $view, 'retention' => ['doc' => SettingsService::int('retention_document_days', 180), 'priv' => SettingsService::int('retention_private_days', 730)]]);
    }

    public function privacyClose(Request $r): Response
    {
        $d = $this->validate($r, ['execute_deletion' => 'bool']);
        if ($d['execute_deletion']) {
            AuthService::requireStepUp();
        }
        PrivacyService::close($this->idParam($r), $this->reason($r), (bool)$d['execute_deletion']);
        return $this->back($r, 'ui.done_ok');
    }

    // ------------------------------------------------------------ system

    public function system(Request $r): Response
    {
        $u = $this->user();
        return $this->view('admin/system', ['title' => t('nav.system'), 's' => SettingsService::all(), 'canSettings' => PermissionService::has($u, 'system.settings'), 'google' => GoogleAuth::loadOAuth(), 'env' => Config::env(), 'isSuper' => $u['role'] === 'super_admin']);
    }

    public function systemSave(Request $r): Response
    {
        if (!PermissionService::has($this->user(), 'system.settings')) {
            throw new HttpException(403);
        }
        $u = $this->user();
        $d = $this->validate($r, ['maintenance_mode' => 'bool', 'retention_document_days' => 'required|int|between:30,3650', 'retention_private_days' => 'required|int|between:30,3650', 'backup_retention_days' => 'required|int|between:1,365', 'invitation_ttl_hours' => 'required|int|between:1,720', 'login_max_attempts' => 'required|int|between:3,20', 'login_lock_minutes' => 'required|int|between:1,1440', 'theme_accent' => 'required|regex:/^#[0-9A-Fa-f]{6}$/', 'theme_primary' => 'required|regex:/^#[0-9A-Fa-f]{6}$/', 'consent_text_version' => 'required|string|max:20']);
        foreach ($d as $k => $v) {
            SettingsService::set($k, is_bool($v) ? ($v ? '1' : '0') : (string)$v, (int)$u['id']);
        }
        $mods = [];
        foreach (['registration', 'checkin', 'live', 'protests', 'appeals', 'certificates', 'push'] as $m) {
            $mods[$m] = !empty($r->body['module_' . $m]) ? 1 : 0;
        }
        SettingsService::set('modules', json_encode($mods), (int)$u['id']);
        foreach (['logo' => 'logo_path', 'banner' => 'banner_path', 'payment_qr' => 'payment_qr_path'] as $field => $key) {
            $f = $this->upload($r, $field, 'logo', false);
            if ($f) {
                DocumentService::unpublishImage((string)SettingsService::get($key, ''));
                SettingsService::set($key, DocumentService::publishImage('branding', $f), (int)$u['id']);
            }
        }
        AuditService::log('system.settings_saved', 'settings', null, ['after' => $d + ['modules' => $mods]]);
        return $this->back($r, 'ui.saved');
    }

    public function health(Request $r): Response
    {
        return $this->view('admin/health', ['title' => t('sys.health'), 'checks' => HealthService::report(isset($r->query['probe']))]);
    }

    public function audit(Request $r): Response
    {
        $db = DB::connection();
        $w = '1=1';
        $p = [];
        $q = trim((string)($r->query['q'] ?? ''));
        if ($q !== '') {
            $w = '(action LIKE :q OR resource_type LIKE :q OR resource_id LIKE :q)';
            $p['q'] = '%' . str_replace(['%', '_'], ['\%', '\_'], mb_substr($q, 0, 60)) . '%';
        }
        $page = max(1, $r->int('page', 1));
        $total = (int)$db->val("SELECT COUNT(*) FROM audit_logs WHERE $w", $p);
        $rows = $db->all("SELECT a.*, u.display_name FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_user_id WHERE $w ORDER BY a.id DESC LIMIT 100 OFFSET " . (($page - 1) * 100), $p);
        $chain = isset($r->query['verify']) ? AuditService::verifyChain() : null;
        return $this->view('admin/audit', ['title' => t('sys.audit'), 'rows' => $rows, 'q' => $q, 'page' => $page, 'total' => $total, 'chain' => $chain]);
    }

    public function jobs(Request $r): Response
    {
        $db = DB::connection();
        return $this->view('admin/jobs', ['title' => t('sys.jobs'), 'outbox' => $db->all("SELECT id, kind, target_ref, status, attempts, next_attempt_at, last_error, created_at FROM integration_outbox WHERE status IN ('pending','failed') ORDER BY id DESC LIMIT 200"), 'delivery' => $db->all("SELECT id, channel, template, status, attempts, last_error, created_at FROM delivery_queue WHERE status IN ('pending','failed') ORDER BY id DESC LIMIT 200"), 'runs' => $db->all('SELECT * FROM job_runs ORDER BY id DESC LIMIT 50')]);
    }

    public function jobRetry(Request $r): Response
    {
        OutboxService::retryFailed($this->idParam($r));
        AuditService::log('system.outbox_retry', 'outbox', $this->idParam($r));
        return $this->back($r, 'ui.done_ok');
    }

    public function jobsRun(Request $r): Response
    {
        $res = \App\Services\JobService::run(['outbox', 'delivery', 'cleanup']);
        AuditService::log('system.jobs_run_manual', null, null, ['after' => $res]);
        return $this->back($r, 'ui.done_ok');
    }

    public function backups(Request $r): Response
    {
        return $this->view('admin/backups', ['title' => t('sys.backups'), 'rows' => DB::connection()->all('SELECT * FROM backups ORDER BY id DESC LIMIT 60')]);
    }

    public function backupCreate(Request $r): Response
    {
        $res = BackupService::create();
        AuditService::log('system.backup_created', 'backup', $res['file'], ['after' => ['ok' => $res['ok']]]);
        return $this->back($r, $res['ok'] ? 'sys.backup_ok' : 'sys.backup_failed', $res['ok'] ? 'success' : 'error');
    }

    /** Encrypted backup download (still encrypted; useless without the backup key). */
    public function backupDownload(Request $r): Response
    {
        AuthService::requireStepUp();
        $b = DB::connection()->one("SELECT * FROM backups WHERE id = :id AND status IN ('verified','created')", ['id' => $this->idParam($r)]) ?? throw new HttpException(404);
        $path = BackupService::dir() . '/' . $b['file_name'];
        if (!is_file($path)) {
            throw new HttpException(404);
        }
        AuditService::log('system.backup_downloaded', 'backup', $b['file_name']);
        return Response::download((string)file_get_contents($path), $b['file_name'], 'application/octet-stream');
    }

    public function googleConnect(Request $r): Response
    {
        AuthService::requireStepUp();
        $state = random_token(24);
        $_SESSION['google_state'] = $state;
        $res = new Response();
        $res->status = 302;
        $res->headers['Location'] = GoogleAuth::consentUrl($state);
        return $res;
    }

    public function googleCallback(Request $r): Response
    {
        $state = (string)($r->query['state'] ?? '');
        if (empty($_SESSION['google_state']) || !hash_equals($_SESSION['google_state'], $state)) {
            throw new HttpException(400);
        }
        unset($_SESSION['google_state']);
        $code = (string)($r->query['code'] ?? '');
        if (!preg_match('/^[A-Za-z0-9\/_.-]{10,512}$/', $code)) {
            throw new HttpException(400);
        }
        GoogleAuth::exchangeCode($code);
        AuditService::log('system.google_connected', 'settings', null);
        try {
            if (\App\Core\Env::get('VAULT_DRIVER', 'google') === 'google') {
                (new \App\Integrations\SheetsVaultDriver())->initialise();
            }
        } catch (\Throwable $e) {
            flash('error', t('sys.google_init_failed'));
        }
        return $this->redirect('/admin/system', 'sys.google_ok');
    }

    public function testingReset(Request $r): Response
    {
        AuthService::requireStepUp();
        if (($r->body['confirm'] ?? '') !== 'RESET TESTING') {
            throw new \App\Core\ValidationException(['confirm' => ['val.confirm_phrase']]);
        }
        PrivacyService::resetTestingData();
        return $this->back($r, 'sys.testing_reset_ok');
    }
}
