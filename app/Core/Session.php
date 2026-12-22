<?php
declare(strict_types=1);

namespace App\Core;

use SessionHandlerInterface;

/**
 * Server-side sessions stored in the database. The session ID is never stored
 * in clear: the table key is SHA-256(session id). This enables active-session
 * listing and revocation by user.
 */
final class Session implements \SessionHandlerInterface, \SessionIdInterface, \SessionUpdateTimestampHandlerInterface
{
    public const COOKIE = 'asf_sid';
    private static bool $started = false;

    public function open(string $path, string $name): bool { return true; }

    /** 48 characters from the 6-bits-per-character alphabet (matches session.sid_* settings). */
    public function create_sid(): string
    {
        return substr(strtr(base64_encode(random_bytes(36)), '+/', ',-'), 0, 48);
    }
    public function close(): bool { return true; }

    /** Strict mode: only IDs that already exist in the session table are accepted. */
    public function validateId(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9,-]{22,128}$/', $id) === 1
            && (bool)DB::connection()->val('SELECT 1 FROM sessions WHERE id = :id', ['id' => hash('sha256', $id)]);
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }

    public function read(string $id): string|false
    {
        $row = DB::connection()->one('SELECT data FROM sessions WHERE id = :id', ['id' => hash('sha256', $id)]);
        return $row ? (string)$row['data'] : '';
    }

    public function write(string $id, string $data): bool
    {
        $db = DB::connection();
        $key = hash('sha256', $id);
        $uid = isset($_SESSION['uid']) ? (int)$_SESSION['uid'] : null;
        $now = time();
        $exists = $db->val('SELECT 1 FROM sessions WHERE id = :id', ['id' => $key]);
        if ($exists) {
            $db->update('sessions', ['data' => $data, 'user_id' => $uid, 'last_activity' => $now], 'id = :id', ['id' => $key]);
        } else {
            $db->insert('sessions', [
                'id' => $key, 'user_id' => $uid, 'data' => $data,
                'ip_hash' => \App\Core\Ctx::$v['ASF_IP_HASH'] ?? null,
                'user_agent' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                'created_at' => $now, 'last_activity' => $now,
            ]);
        }
        return true;
    }

    public function destroy(string $id): bool
    {
        DB::connection()->run('DELETE FROM sessions WHERE id = :id', ['id' => hash('sha256', $id)]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return DB::connection()->run('DELETE FROM sessions WHERE last_activity < :t', ['t' => time() - max($max_lifetime, Config::sessionAbsolute())])->rowCount();
    }

    public static function start(): void
    {
        if (self::$started || PHP_SAPI === 'cli') {
            if (PHP_SAPI === 'cli' && !isset($_SESSION)) {
                $_SESSION = [];
            }
            self::$started = true;
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        if (PHP_VERSION_ID < 80400) { // deprecated (and ignored with a custom create_sid) from PHP 8.4
            ini_set('session.sid_length', '48');
            ini_set('session.sid_bits_per_character', '6');
        }
        ini_set('session.gc_maxlifetime', (string)Config::sessionAbsolute());
        session_set_save_handler(new self(), true);
        session_name(self::COOKIE);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => Config::sessionSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
        self::$started = true;
        $now = time();
        $_SESSION['created'] ??= $now;
        $_SESSION['last'] ??= $now;
        $idleExpired = ($now - (int)$_SESSION['last']) > Config::sessionIdle();
        $absExpired = ($now - (int)$_SESSION['created']) > Config::sessionAbsolute();
        if (isset($_SESSION['uid']) && ($idleExpired || $absExpired)) {
            self::reset();
            $_SESSION['flash']['info'] = 'auth.session_expired';
        }
        $_SESSION['last'] = $now;
    }

    /** New session ID (fixation protection) while keeping data. */
    public static function regenerate(): void
    {
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['created'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    public static function reset(): void
    {
        $_SESSION = ['created' => time(), 'last' => time()];
        self::regenerate();
    }

    public static function revokeUser(int $userId, ?string $exceptCurrentId = null): int
    {
        $db = DB::connection();
        if ($exceptCurrentId) {
            return $db->run('DELETE FROM sessions WHERE user_id = :u AND id <> :c', ['u' => $userId, 'c' => hash('sha256', $exceptCurrentId)])->rowCount();
        }
        return $db->run('DELETE FROM sessions WHERE user_id = :u', ['u' => $userId])->rowCount();
    }

    public static function currentKey(): ?string
    {
        $id = session_id();
        return $id ? hash('sha256', $id) : null;
    }
}
