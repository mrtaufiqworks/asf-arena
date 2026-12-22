<?php
declare(strict_types=1);

namespace App\Core;

/** Typed configuration derived from environment variables. */
final class Config
{
    public static function env(): string
    {
        $e = Env::get('APP_ENV', 'production');
        return in_array($e, ['production', 'testing', 'development'], true) ? $e : 'production';
    }

    public static function isProduction(): bool { return self::env() === 'production'; }
    public static function isTesting(): bool { return self::env() !== 'production'; }
    public static function debug(): bool { return !self::isProduction() && Env::bool('APP_DEBUG'); }

    public static function appUrl(): string
    {
        return rtrim(Env::get('APP_URL', 'https://example.com'), '/');
    }

    public static function host(): string
    {
        return (string)parse_url(self::appUrl(), PHP_URL_HOST);
    }

    public static function storage(string $sub = ''): string
    {
        $base = rtrim((string)Env::get('STORAGE_PATH', ASF_BASE . '/storage'), '/');
        if ($sub === '') {
            return $base;
        }
        $sub = ltrim($sub, '/');
        // Create the top-level storage folder (cache, logs, backups, ...) on first use so a
        // missing empty folder after upload never breaks cron or logging.
        $top = $base . '/' . explode('/', $sub)[0];
        if (str_contains($sub, '/') && !is_dir($top)) {
            @mkdir($top, 0750, true);
        }
        return $base . '/' . $sub;
    }

    public static function publicPath(string $sub = ''): string
    {
        $base = Env::get('PUBLIC_PATH', ASF_BASE . '/public');
        return rtrim($base, '/') . ($sub !== '' ? '/' . ltrim($sub, '/') : '');
    }

    public static function keyringPath(): string
    {
        return Env::get('KEYRING_PATH', self::storage('keys/keyring.json'));
    }

    public static function timezone(): string { return 'Asia/Kuala_Lumpur'; }

    public static function sessionSecure(): bool { return Env::bool('SESSION_SECURE', true); }
    public static function sessionIdle(): int { return Env::int('SESSION_IDLE_SECONDS', 1800); }
    public static function sessionAbsolute(): int { return Env::int('SESSION_ABSOLUTE_SECONDS', 43200); }
    public static function stepUpWindow(): int { return Env::int('STEP_UP_SECONDS', 300); }

    public static function trustedProxyHeader(): ?string
    {
        // e.g. CF-Connecting-IP when served behind Cloudflare. Only honoured when the
        // direct peer is in TRUSTED_PROXIES (comma-separated CIDRs).
        $h = Env::get('TRUSTED_PROXY_HEADER');
        return $h ?: null;
    }
}
