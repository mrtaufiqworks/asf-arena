<?php
declare(strict_types=1);

namespace App\Security;

final class Password
{
    public static function hash(string $plain): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($plain, PASSWORD_ARGON2ID, ['memory_cost' => 65536, 'time_cost' => 3, 'threads' => 1]);
        }
        return password_hash($plain, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function verify(string $plain, string $hash): bool
    {
        return password_verify($plain, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        return defined('PASSWORD_ARGON2ID')
            ? password_needs_rehash($hash, PASSWORD_ARGON2ID, ['memory_cost' => 65536, 'time_cost' => 3, 'threads' => 1])
            : password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /**
     * Length-first policy (supports passphrases and password managers):
     * 12–128 characters, not a common/trivial password, at least 3 distinct characters
     * classes OR 16+ characters.
     */
    public static function strengthError(string $p): ?string
    {
        $len = mb_strlen($p);
        if ($len < 12) {
            return 'val.password_short';
        }
        if ($len > 128) {
            return 'val.password_long';
        }
        $lower = strtolower($p);
        $common = ['password1234', '123456789012', 'qwertyuiop12', 'asfarena2027', 'allstarsfiesta', 'passwordpassword', '111111111111', 'abcdefghijkl'];
        foreach ($common as $c) {
            if (str_contains($lower, $c)) {
                return 'val.password_common';
            }
        }
        if (count(array_unique(mb_str_split($p))) < 5) {
            return 'val.password_common';
        }
        $classes = (int)preg_match('/[a-z]/', $p) + (int)preg_match('/[A-Z]/', $p) + (int)preg_match('/\d/', $p) + (int)preg_match('/[^A-Za-z0-9]/', $p);
        if ($len < 16 && $classes < 3) {
            return 'val.password_weak';
        }
        return null;
    }

    /** Constant-time dummy verification to equalise timing for unknown accounts. */
    public static function dummyVerify(string $plain): void
    {
        static $dummy = null;
        $dummy ??= self::hash('dummy-' . bin2hex(random_bytes(8)));
        password_verify($plain, $dummy);
    }
}
