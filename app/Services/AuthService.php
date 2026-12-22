<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;
use App\Core\Session;
use App\Core\StepUpRequired;
use App\Integrations\Vault;
use App\Security\Crypto;
use App\Security\Password;
use App\Security\RateLimiter;
use App\Security\Totp;

final class AuthService
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (!self::$loaded) {
            self::$loaded = true;
            $uid = (int)($_SESSION['uid'] ?? 0);
            if ($uid > 0) {
                $u = DB::connection()->one('SELECT * FROM users WHERE id = :id', ['id' => $uid]);
                if ($u && $u['status'] === 'active') {
                    self::$user = $u;
                } else {
                    Session::reset();
                }
            }
        }
        return self::$user;
    }

    public static function setUserForTesting(?array $u): void
    {
        self::$user = $u;
        self::$loaded = true;
        PermissionService::flush();
    }

    public static function forget(): void
    {
        self::$user = null;
        self::$loaded = false;
    }

    public static function require(): array
    {
        return self::user() ?? throw new HttpException(401);
    }

    /**
     * @return string 'ok' | 'mfa' — throws RuleException('auth.failed') with a generic message.
     */
    public static function attempt(string $email, string $password, string $ip): string
    {
        $email = strtolower(trim($email));
        if (!RateLimiter::hit('login_ip', $ip, 20, 900) || !RateLimiter::hit('login_acct', Crypto::emailLookup($email), 10, 900)) {
            AuditService::log('auth.login', 'user', null, ['outcome' => 'throttled']);
            throw new RuleException('auth.throttled', [], 429);
        }
        $db = DB::connection();
        $u = $db->one('SELECT u.*, c.password_hash, c.failed_count, c.locked_until FROM users u JOIN auth_credentials c ON c.user_id = u.id WHERE u.email_lookup = :l', ['l' => Crypto::emailLookup($email)]);
        if (!$u) {
            Password::dummyVerify($password);
            AuditService::log('auth.login', 'user', null, ['outcome' => 'failure']);
            throw new RuleException('auth.failed', [], 401);
        }
        if ($u['locked_until'] && $u['locked_until'] > now_utc()) {
            Password::dummyVerify($password);
            AuditService::log('auth.login', 'user', $u['public_id'], ['outcome' => 'locked', 'actor_id' => (int)$u['id'], 'actor_role' => $u['role']]);
            throw new RuleException('auth.failed', [], 401);
        }
        if (!Password::verify($password, $u['password_hash'])) {
            $fails = (int)$u['failed_count'] + 1;
            $upd = ['failed_count' => $fails];
            if ($fails >= SettingsService::int('login_max_attempts', 5)) {
                $upd['locked_until'] = gmdate('Y-m-d H:i:s', time() + 60 * SettingsService::int('login_lock_minutes', 15) * min(4, intdiv($fails, 5)));
            }
            $db->update('auth_credentials', $upd, 'user_id = :id', ['id' => $u['id']]);
            AuditService::log('auth.login', 'user', $u['public_id'], ['outcome' => 'failure', 'actor_id' => (int)$u['id'], 'actor_role' => $u['role']]);
            throw new RuleException('auth.failed', [], 401);
        }
        // Password proven: account state may now be disclosed to the owner.
        if ($u['status'] === 'pending_verification') {
            throw new RuleException('auth.verify_email_first', [], 403);
        }
        if ($u['status'] === 'pending_approval') {
            throw new RuleException('auth.pending_approval', [], 403);
        }
        if ($u['status'] !== 'active') {
            throw new RuleException('auth.account_inactive', [], 403);
        }
        if (Password::needsRehash($u['password_hash'])) {
            $db->update('auth_credentials', ['password_hash' => Password::hash($password)], 'user_id = :id', ['id' => $u['id']]);
        }
        $db->update('auth_credentials', ['failed_count' => 0, 'locked_until' => null], 'user_id = :id', ['id' => $u['id']]);
        if ((int)$u['mfa_enabled']) {
            Session::regenerate();
            $_SESSION['mfa_uid'] = (int)$u['id'];
            $_SESSION['mfa_at'] = time();
            return 'mfa';
        }
        self::complete((int)$u['id']);
        return 'ok';
    }

    public static function verifyMfa(string $code, string $ip): void
    {
        $uid = (int)($_SESSION['mfa_uid'] ?? 0);
        if ($uid <= 0 || time() - (int)($_SESSION['mfa_at'] ?? 0) > 300) {
            unset($_SESSION['mfa_uid']);
            throw new RuleException('auth.mfa_expired', [], 401);
        }
        if (!RateLimiter::hit('mfa', (string)$uid, 6, 900)) {
            throw new RuleException('auth.throttled', [], 429);
        }
        if (!self::checkSecondFactor($uid, $code)) {
            AuditService::log('auth.mfa', 'user', (string)$uid, ['outcome' => 'failure', 'actor_id' => $uid]);
            throw new RuleException('auth.mfa_invalid', [], 401);
        }
        unset($_SESSION['mfa_uid'], $_SESSION['mfa_at']);
        self::complete($uid);
    }

    /** TOTP (with replay protection) or a single-use recovery code. */
    public static function checkSecondFactor(int $uid, string $code): bool
    {
        $db = DB::connection();
        $cred = $db->one('SELECT mfa_secret_enc, mfa_recovery_hashes, mfa_last_counter FROM auth_credentials WHERE user_id = :u', ['u' => $uid]);
        if (!$cred || !$cred['mfa_secret_enc']) {
            return false;
        }
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (preg_match('/^\d{6}$/', $code)) {
            $secret = Crypto::decrypt($cred['mfa_secret_enc'], 'mfa:' . $uid);
            $counter = Totp::verify($secret, $code, $cred['mfa_last_counter'] !== null ? (int)$cred['mfa_last_counter'] : null);
            if ($counter !== null) {
                $db->update('auth_credentials', ['mfa_last_counter' => $counter], 'user_id = :u', ['u' => $uid]);
                return true;
            }
            return false;
        }
        $hashes = json_decode((string)$cred['mfa_recovery_hashes'], true) ?: [];
        $h = Crypto::tokenHash('recovery|' . strtoupper($code));
        $idx = array_search($h, $hashes, true);
        if ($idx !== false) {
            unset($hashes[$idx]);
            $db->update('auth_credentials', ['mfa_recovery_hashes' => json_encode(array_values($hashes))], 'user_id = :u', ['u' => $uid]);
            AuditService::log('auth.recovery_code_used', 'user', (string)$uid, ['actor_id' => $uid]);
            return true;
        }
        return false;
    }

    private static function complete(int $uid): void
    {
        Session::regenerate();
        $_SESSION['uid'] = $uid;
        $_SESSION['auth_at'] = time();
        $_SESSION['stepup_at'] = time();
        DB::connection()->update('users', ['last_login_at' => now_utc()], 'id = :id', ['id' => $uid]);
        self::forget();
        $u = self::user();
        AuditService::log('auth.login', 'user', $u['public_id'] ?? (string)$uid, ['outcome' => 'success']);
    }

    public static function logout(): void
    {
        $u = self::user();
        if ($u) {
            AuditService::log('auth.logout', 'user', $u['public_id']);
        }
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $_SESSION = [];
        self::forget();
    }

    public static function requireStepUp(): void
    {
        if (time() - (int)($_SESSION['stepup_at'] ?? 0) > \App\Core\Config::stepUpWindow()) {
            throw new StepUpRequired();
        }
    }

    public static function stepUp(string $password, string $code): void
    {
        $u = self::require();
        if (!RateLimiter::hit('stepup', (string)$u['id'], 6, 900)) {
            throw new RuleException('auth.throttled', [], 429);
        }
        $hash = (string)DB::connection()->val('SELECT password_hash FROM auth_credentials WHERE user_id = :u', ['u' => $u['id']]);
        $ok = Password::verify($password, $hash);
        if ($ok && (int)$u['mfa_enabled']) {
            $ok = self::checkSecondFactor((int)$u['id'], $code);
        }
        AuditService::log('auth.step_up', 'user', $u['public_id'], ['outcome' => $ok ? 'success' : 'failure']);
        if (!$ok) {
            throw new RuleException('auth.failed', [], 401);
        }
        Session::regenerate();
        $_SESSION['stepup_at'] = time();
    }

    // ---------------------------------------------------------------- tokens

    public static function issueEmailToken(?int $userId, string $purpose, int $ttlSeconds, ?int $identityId = null): string
    {
        $token = random_token(32);
        DB::connection()->insert('email_tokens', [
            'user_id' => $userId, 'identity_id' => $identityId, 'purpose' => $purpose,
            'token_hash' => Crypto::tokenHash($token),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + $ttlSeconds), 'created_at' => now_utc(),
        ]);
        return $token;
    }

    /** Validates and consumes a single-use token. */
    public static function consumeEmailToken(string $token, string $purpose): array
    {
        $db = DB::connection();
        return $db->tx(function (DB $db) use ($token, $purpose) {
            $row = $db->lockOne('SELECT * FROM email_tokens WHERE token_hash = :h AND purpose = :p', ['h' => Crypto::tokenHash($token), 'p' => $purpose]);
            if (!$row || $row['used_at'] !== null || $row['expires_at'] < now_utc()) {
                throw new RuleException('auth.token_invalid', [], 400);
            }
            $db->update('email_tokens', ['used_at' => now_utc()], 'id = :id', ['id' => $row['id']]);
            return $row;
        });
    }

    public static function peekEmailToken(string $token, string $purpose): ?array
    {
        $row = DB::connection()->one('SELECT * FROM email_tokens WHERE token_hash = :h AND purpose = :p', ['h' => Crypto::tokenHash($token), 'p' => $purpose]);
        return ($row && $row['used_at'] === null && $row['expires_at'] >= now_utc()) ? $row : null;
    }

    public static function requestPasswordReset(string $email, string $ip): void
    {
        $email = strtolower(trim($email));
        if (!RateLimiter::hit('reset_ip', $ip, 10, 3600) || !RateLimiter::hit('reset_acct', Crypto::emailLookup($email), 3, 3600)) {
            return; // silent: same response regardless
        }
        $u = DB::connection()->one('SELECT * FROM users WHERE email_lookup = :l', ['l' => Crypto::emailLookup($email)]);
        if ($u && in_array($u['status'], ['active', 'pending_approval'], true)) {
            $token = self::issueEmailToken((int)$u['id'], 'reset', 1800);
            NotificationService::emailDirect($email, 'password_reset', ['link' => \App\Core\Config::appUrl() . '/reset/' . $token]);
            AuditService::log('auth.reset_requested', 'user', $u['public_id'], ['actor_id' => (int)$u['id'], 'actor_role' => $u['role']]);
        }
    }

    public static function resetPassword(string $token, string $newPassword, string $purpose = 'reset'): int
    {
        $row = self::consumeEmailToken($token, $purpose);
        $uid = (int)$row['user_id'];
        $db = DB::connection();
        $db->tx(function (DB $db) use ($uid, $newPassword, $purpose) {
            $exists = $db->val('SELECT 1 FROM auth_credentials WHERE user_id = :u', ['u' => $uid]);
            $data = ['password_hash' => Password::hash($newPassword), 'password_changed_at' => now_utc(), 'failed_count' => 0, 'locked_until' => null];
            if ($exists) {
                $db->update('auth_credentials', $data, 'user_id = :u', ['u' => $uid]);
            } else {
                $db->insert('auth_credentials', $data + ['user_id' => $uid]);
            }
            if ($purpose === 'invite') {
                $db->update('users', ['email_verified_at' => now_utc()], 'id = :u AND email_verified_at IS NULL', ['u' => $uid]);
            }
        });
        Session::revokeUser($uid);
        $u = $db->one('SELECT public_id, role FROM users WHERE id = :u', ['u' => $uid]);
        AuditService::log('auth.password_set', 'user', $u['public_id'], ['actor_id' => $uid, 'actor_role' => $u['role'], 'reason' => $purpose]);
        return $uid;
    }

    public static function changePassword(string $current, string $new): void
    {
        $u = self::require();
        $db = DB::connection();
        $hash = (string)$db->val('SELECT password_hash FROM auth_credentials WHERE user_id = :u', ['u' => $u['id']]);
        if (!Password::verify($current, $hash)) {
            throw new RuleException('auth.failed', [], 401);
        }
        $db->update('auth_credentials', ['password_hash' => Password::hash($new), 'password_changed_at' => now_utc()], 'user_id = :u', ['u' => $u['id']]);
        Session::revokeUser((int)$u['id'], session_id() ?: null);
        Session::regenerate();
        AuditService::log('auth.password_changed', 'user', $u['public_id']);
    }

    // ---------------------------------------------------------------- MFA enrolment

    public static function beginMfa(): array
    {
        $u = self::require();
        $secret = Totp::generateSecret();
        DB::connection()->update('auth_credentials', ['mfa_pending_secret_enc' => Crypto::encrypt($secret, 'mfa:' . $u['id'])], 'user_id = :u', ['u' => $u['id']]);
        // The authenticator label only needs a readable name. MFA must work before the
        // Google vault is connected (a fresh Super Admin connects Google after enrolling).
        try {
            $email = Vault::get('account', $u['vault_ref'])['email'] ?? $u['email_hint'];
        } catch (\Throwable) {
            $email = (string)($u['email_hint'] ?? 'admin');
        }
        return ['secret' => $secret, 'uri' => Totp::uri($secret, $email)];
    }

    /** @return string[] recovery codes (shown once) */
    public static function confirmMfa(string $code): array
    {
        $u = self::require();
        $db = DB::connection();
        $pending = $db->val('SELECT mfa_pending_secret_enc FROM auth_credentials WHERE user_id = :u', ['u' => $u['id']]);
        if (!$pending) {
            throw new RuleException('auth.mfa_invalid', [], 400);
        }
        $secret = Crypto::decrypt((string)$pending, 'mfa:' . $u['id']);
        $counter = Totp::verify($secret, $code);
        if ($counter === null) {
            throw new RuleException('auth.mfa_invalid', [], 400);
        }
        $codes = [];
        $hashes = [];
        for ($i = 0; $i < 8; $i++) {
            $c = strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
            $codes[] = $c;
            $hashes[] = Crypto::tokenHash('recovery|' . $c);
        }
        $db->tx(function (DB $db) use ($u, $pending, $hashes, $counter) {
            $db->update('auth_credentials', ['mfa_secret_enc' => $pending, 'mfa_pending_secret_enc' => null, 'mfa_recovery_hashes' => json_encode($hashes), 'mfa_last_counter' => $counter], 'user_id = :u', ['u' => $u['id']]);
            $db->update('users', ['mfa_enabled' => 1, 'updated_at' => now_utc()], 'id = :u', ['u' => $u['id']]);
        });
        Session::regenerate();
        $_SESSION['stepup_at'] = time();
        AuditService::log('auth.mfa_enabled', 'user', $u['public_id']);
        self::forget();
        return $codes;
    }

    /** Super Admin resets another user's MFA (requires step-up at route level). */
    public static function resetMfa(int $userId, string $reason): void
    {
        $db = DB::connection();
        $target = $db->one('SELECT * FROM users WHERE id = :id', ['id' => $userId]) ?? throw new HttpException(404);
        $db->tx(function (DB $db) use ($userId) {
            $db->update('auth_credentials', ['mfa_secret_enc' => null, 'mfa_pending_secret_enc' => null, 'mfa_recovery_hashes' => null, 'mfa_last_counter' => null], 'user_id = :u', ['u' => $userId]);
            $db->update('users', ['mfa_enabled' => 0, 'updated_at' => now_utc()], 'id = :u', ['u' => $userId]);
        });
        Session::revokeUser($userId);
        AuditService::log('security.mfa_reset', 'user', $target['public_id'], ['reason' => $reason]);
    }
}
