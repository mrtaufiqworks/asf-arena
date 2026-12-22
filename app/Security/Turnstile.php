<?php
declare(strict_types=1);

namespace App\Security;

use App\Core\Env;
use App\Core\Logger;
use App\Integrations\HttpClient;

/**
 * Cloudflare Turnstile (bot check) for public forms.
 * Enabled only when both TURNSTILE_SITE_KEY and TURNSTILE_SECRET_KEY are set in .env.
 * The secret key never leaves the server; only the site key is rendered in HTML.
 */
final class Turnstile
{
    public const HOST = 'https://challenges.cloudflare.com';
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /** @var null|callable(array):array test hook replacing the HTTP call */
    public static $transport = null;

    public static function enabled(): bool
    {
        return self::siteKey() !== '' && trim((string)Env::get('TURNSTILE_SECRET_KEY', '')) !== '';
    }

    public static function siteKey(): string
    {
        return trim((string)Env::get('TURNSTILE_SITE_KEY', ''));
    }

    /** Verify a widget token with Cloudflare. Fails closed. */
    public static function verify(string $token, string $ip): bool
    {
        if (!self::enabled()) {
            return true;
        }
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }
        $fields = [
            'secret' => trim((string)Env::get('TURNSTILE_SECRET_KEY', '')),
            'response' => $token,
            'remoteip' => $ip,
            'idempotency_key' => bin2hex(random_bytes(16)),
        ];
        try {
            if (self::$transport) {
                $data = (self::$transport)($fields);
            } else {
                $r = HttpClient::request('POST', self::VERIFY_URL, ['Content-Type: application/x-www-form-urlencoded'], http_build_query($fields), 1, 8);
                $data = json_decode($r['body'], true) ?: [];
            }
        } catch (\Throwable $e) {
            Logger::security('Turnstile verify unavailable', ['err' => substr($e->getMessage(), 0, 120)]);
            return false;
        }
        $ok = ($data['success'] ?? false) === true;
        $host = (string)Env::get('TURNSTILE_HOSTNAME', '');
        if ($ok && $host !== '' && isset($data['hostname']) && strcasecmp((string)$data['hostname'], $host) !== 0) {
            $ok = false;
        }
        if (!$ok) {
            Logger::security('Turnstile rejected', ['codes' => array_slice((array)($data['error-codes'] ?? []), 0, 5)]);
        }
        return $ok;
    }
}
