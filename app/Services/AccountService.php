<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;
use App\Core\Session;
use App\Integrations\Vault;
use App\Security\Crypto;
use App\Security\Password;
use App\Security\RateLimiter;

final class AccountService
{
    /**
     * Captain self-registration. Responds identically whether or not the e-mail
     * already exists (an "account exists" e-mail is sent instead) to prevent enumeration.
     */
    public static function registerCaptain(array $d, array $photo, string $ip): void
    {
        if (!RateLimiter::hit('signup_ip', $ip, 10, 3600)) {
            throw new RuleException('auth.throttled', [], 429);
        }
        $db = DB::connection();
        $lookup = Crypto::emailLookup($d['email']);
        if ($db->val('SELECT 1 FROM users WHERE email_lookup = :l', ['l' => $lookup])) {
            NotificationService::emailDirect($d['email'], 'account_exists', ['link' => Config::appUrl() . '/forgot']);
            AuditService::log('account.signup_duplicate', 'user', null, ['outcome' => 'ignored']);
            return;
        }
        $token = null;
        $db->tx(function (DB $db) use ($d, $photo, $lookup, &$token) {
            $ident = IdentityService::resolve($db, $d['mykad'], $d['full_name'], $d['email'], $d['phone']);
            if ($db->val("SELECT 1 FROM users WHERE identity_id = :i AND status NOT IN ('rejected','disabled')", ['i' => $ident['id']])) {
                throw new RuleException('account.cannot_register', [], 409);
            }
            $ref = Vault::newRef();
            $uid = $db->insert('users', [
                'public_id' => ulid(), 'role' => 'captain', 'display_name' => $d['full_name'], 'email_lookup' => $lookup,
                'email_hint' => mask_email($d['email']), 'vault_ref' => $ref, 'status' => 'pending_verification',
                'identity_id' => $ident['id'], 'locale' => locale(), 'created_at' => now_utc(), 'updated_at' => now_utc(),
            ]);
            $db->insert('auth_credentials', ['user_id' => $uid, 'password_hash' => Password::hash($d['password']), 'password_changed_at' => now_utc()]);
            OutboxService::vaultPut($db, 'account', $ref, ['email' => $d['email'], 'phone' => $d['phone']]);
            $docId = DocumentService::store($db, 'user', $uid, 'captain_photo', $photo, $uid);
            $db->update('users', ['photo_document_id' => $docId], 'id = :id', ['id' => $uid]);
            $token = AuthService::issueEmailToken($uid, 'verify', 86400);
            AuditService::log('account.captain_registered', 'user', $uid, ['actor_id' => $uid, 'actor_role' => 'captain']);
        });
        OutboxService::flushPending();
        NotificationService::emailDirect($d['email'], 'verify_email', ['link' => Config::appUrl() . '/verify/' . $token]);
    }

    public static function verifyEmail(string $token): void
    {
        $row = AuthService::consumeEmailToken($token, 'verify');
        $db = DB::connection();
        $u = $db->one('SELECT * FROM users WHERE id = :id', ['id' => $row['user_id']]);
        if (!$u || $u['status'] !== 'pending_verification') {
            return;
        }
        $db->update('users', ['status' => 'pending_approval', 'email_verified_at' => now_utc(), 'updated_at' => now_utc()], 'id = :id', ['id' => $u['id']]);
        AuditService::log('account.email_verified', 'user', $u['public_id'], ['actor_id' => (int)$u['id'], 'actor_role' => $u['role']]);
        NotificationService::notifyAdmins('captain_pending', ['name' => $u['display_name']], '/admin/captains', 'cap' . $u['id']);
    }

    public static function resendVerification(string $email, string $ip): void
    {
        if (!RateLimiter::hit('verify_resend', $ip . '|' . Crypto::emailLookup($email), 3, 3600)) {
            return;
        }
        $u = DB::connection()->one("SELECT * FROM users WHERE email_lookup = :l AND status = 'pending_verification'", ['l' => Crypto::emailLookup($email)]);
        if ($u) {
            $token = AuthService::issueEmailToken((int)$u['id'], 'verify', 86400);
            NotificationService::emailDirect($email, 'verify_email', ['link' => Config::appUrl() . '/verify/' . $token]);
        }
    }

    public static function decideCaptain(int $userId, bool $approve, ?string $reason): void
    {
        $db = DB::connection();
        $u = $db->one("SELECT * FROM users WHERE id = :id AND role = 'captain'", ['id' => $userId]) ?? throw new HttpException(404);
        if ($u['status'] !== 'pending_approval') {
            throw new RuleException('account.not_pending');
        }
        $admin = AuthService::require();
        $db->update('users', [
            'status' => $approve ? 'active' : 'rejected', 'approved_at' => $approve ? now_utc() : null,
            'approved_by' => $admin['id'], 'updated_at' => now_utc(),
        ], 'id = :id', ['id' => $userId]);
        AuditService::log($approve ? 'account.captain_approved' : 'account.captain_rejected', 'user', $u['public_id'], ['reason' => $reason]);
        if ($approve) {
            NotificationService::notify($userId, 'account_approved', [], '/captain', 'approved');
        } else {
            $email = Vault::get('account', $u['vault_ref'])['email'] ?? null;
            if ($email) {
                NotificationService::emailDirect($email, 'account_rejected', ['reason' => (string)$reason]);
            }
        }
    }

    /** Staff accounts are created by authorised administrators only; no default passwords. */
    public static function createStaff(string $role, string $name, string $email, ?string $phone): int
    {
        $actor = AuthService::require();
        if ($role === 'admin' && $actor['role'] !== 'super_admin') {
            throw new HttpException(403);
        }
        if (!in_array($role, ['admin', 'marshal'], true)) {
            throw new HttpException(403);
        }
        $db = DB::connection();
        $lookup = Crypto::emailLookup($email);
        if ($db->val('SELECT 1 FROM users WHERE email_lookup = :l', ['l' => $lookup])) {
            throw new RuleException('account.email_in_use', [], 409);
        }
        $token = null;
        $uid = $db->tx(function (DB $db) use ($role, $name, $email, $phone, $lookup, $actor, &$token) {
            $ref = Vault::newRef();
            $uid = $db->insert('users', [
                'public_id' => ulid(), 'role' => $role, 'display_name' => mb_strtoupper($name), 'email_lookup' => $lookup,
                'email_hint' => mask_email($email), 'vault_ref' => $ref, 'status' => 'active', 'locale' => 'ms',
                'created_by' => $actor['id'], 'created_at' => now_utc(), 'updated_at' => now_utc(),
            ]);
            // Unusable random password until the invite link is used.
            $db->insert('auth_credentials', ['user_id' => $uid, 'password_hash' => Password::hash(random_token(48)), 'password_changed_at' => now_utc()]);
            OutboxService::vaultPut($db, 'account', $ref, ['email' => $email, 'phone' => $phone]);
            $token = AuthService::issueEmailToken($uid, 'invite', 72 * 3600);
            return $uid;
        });
        OutboxService::flushPending();
        NotificationService::emailDirect($email, 'staff_invite', ['link' => Config::appUrl() . '/invite/' . $token, 'role' => t('role.' . $role)]);
        AuditService::log('account.staff_created', 'user', $uid, ['after' => ['role' => $role]]);
        return $uid;
    }

    /** First Super Admin (CLI only). Returns one-time set-password link. */
    public static function bootstrapSuperAdmin(string $name, string $email): string
    {
        $db = DB::connection();
        if ($db->val("SELECT 1 FROM users WHERE role = 'super_admin'")) {
            throw new \RuntimeException('A Super Admin already exists. Bootstrap is disabled.');
        }
        $ref = Vault::newRef();
        $uid = $db->tx(function (DB $db) use ($name, $email, $ref) {
            $uid = $db->insert('users', [
                'public_id' => ulid(), 'role' => 'super_admin', 'display_name' => mb_strtoupper($name), 'email_lookup' => Crypto::emailLookup($email),
                'email_hint' => mask_email($email), 'vault_ref' => $ref, 'status' => 'active', 'locale' => 'ms', 'created_at' => now_utc(), 'updated_at' => now_utc(),
            ]);
            $db->insert('auth_credentials', ['user_id' => $uid, 'password_hash' => Password::hash(random_token(48)), 'password_changed_at' => now_utc()]);
            OutboxService::vaultPut($db, 'account', $ref, ['email' => $email]);
            return $uid;
        });
        OutboxService::flushPending();
        $token = AuthService::issueEmailToken($uid, 'invite', 1800);
        AuditService::log('account.bootstrap_super_admin', 'user', $uid, ['actor_id' => $uid, 'actor_role' => 'system']);
        return Config::appUrl() . '/invite/' . $token;
    }

    public static function setStatus(int $userId, string $status, string $reason): void
    {
        $actor = AuthService::require();
        if (!in_array($status, ['active', 'suspended', 'disabled'], true)) {
            throw new HttpException(400);
        }
        $db = DB::connection();
        $u = $db->one('SELECT * FROM users WHERE id = :id', ['id' => $userId]) ?? throw new HttpException(404);
        if ($userId === (int)$actor['id']) {
            throw new RuleException('account.cannot_self');
        }
        if (in_array($u['role'], ['super_admin', 'admin'], true) && $actor['role'] !== 'super_admin') {
            throw new HttpException(403);
        }
        if ($u['role'] === 'super_admin' && $status !== 'active' && (int)$db->val("SELECT COUNT(*) FROM users WHERE role = 'super_admin' AND status = 'active'") <= 1) {
            throw new RuleException('account.last_super_admin');
        }
        $db->update('users', ['status' => $status, 'updated_at' => now_utc()], 'id = :id', ['id' => $userId]);
        if ($status !== 'active') {
            Session::revokeUser($userId);
        }
        AuditService::log('account.status_' . $status, 'user', $u['public_id'], ['reason' => $reason, 'before' => ['status' => $u['status']], 'after' => ['status' => $status]]);
    }

    public static function setPermission(int $userId, string $code, ?string $effect): void
    {
        if (!isset(PermissionService::CATALOG[$code])) {
            throw new HttpException(400);
        }
        $db = DB::connection();
        $u = $db->one('SELECT * FROM users WHERE id = :id', ['id' => $userId]) ?? throw new HttpException(404);
        if ($u['role'] === 'super_admin' || $u['role'] === 'captain') {
            throw new RuleException('perm.not_applicable');
        }
        $db->run('DELETE FROM user_permissions WHERE user_id = :u AND permission_code = :c', ['u' => $userId, 'c' => $code]);
        if ($effect !== null) {
            $db->insert('user_permissions', ['user_id' => $userId, 'permission_code' => $code, 'effect' => $effect === 'deny' ? 'deny' : 'grant', 'granted_by' => AuthService::require()['id'], 'created_at' => now_utc()]);
        }
        PermissionService::flush();
        Session::revokeUser($userId); // privilege change => fresh session
        AuditService::log('perm.change', 'user', $u['public_id'], ['after' => ['permission' => $code, 'effect' => $effect ?? 'default']]);
    }

    public static function privateContact(array $user): array
    {
        return Vault::get('account', $user['vault_ref']) ?? [];
    }
}
