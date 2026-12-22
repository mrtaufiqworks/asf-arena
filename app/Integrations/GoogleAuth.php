<?php
declare(strict_types=1);

namespace App\Integrations;

use App\Core\Config;
use App\Core\Env;
use App\Security\Crypto;

/**
 * Server-side Google credentials. Two supported modes (no paid Google services):
 *
 *  GOOGLE_AUTH_MODE=oauth (recommended for personal Google accounts)
 *    A Super Admin connects the project owner's Google account once via
 *    /admin/system/google/connect. The refresh token is encrypted with the
 *    application key and stored in GOOGLE_TOKEN_PATH (outside the web root).
 *    Scopes: spreadsheets + drive.file (only files created by this app).
 *
 *  GOOGLE_AUTH_MODE=service_account
 *    GOOGLE_SA_FILE points to a service-account JSON outside the web root.
 *    Note: service accounts have no personal Drive storage quota; Drive storage
 *    then requires a Shared Drive. Sheets works if the sheet is shared with it.
 */
final class GoogleAuth
{
    public const SCOPES = 'https://www.googleapis.com/auth/spreadsheets https://www.googleapis.com/auth/drive.file';

    public static function accessToken(): string
    {
        $cacheFile = Config::storage('cache/google_access_' . md5(Config::env()) . '.json');
        if (is_file($cacheFile)) {
            $c = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($c) && ($c['exp'] ?? 0) > time() + 60) {
                return Crypto::decrypt($c['tok'], 'google:access');
            }
        }
        $mode = Env::get('GOOGLE_AUTH_MODE', 'oauth');
        $res = $mode === 'service_account' ? self::serviceAccountToken() : self::refreshToken();
        $tok = $res['access_token'] ?? null;
        if (!$tok) {
            throw new \RuntimeException('Google token unavailable');
        }
        @mkdir(dirname($cacheFile), 0750, true);
        file_put_contents($cacheFile, json_encode(['tok' => Crypto::encrypt($tok, 'google:access'), 'exp' => time() + (int)($res['expires_in'] ?? 3000)]), LOCK_EX);
        @chmod($cacheFile, 0600);
        return $tok;
    }

    private static function serviceAccountToken(): array
    {
        $file = Env::get('GOOGLE_SA_FILE');
        if (!$file || !is_readable($file)) {
            throw new \RuntimeException('Service account file missing');
        }
        $sa = json_decode((string)file_get_contents($file), true);
        $now = time();
        $header = Crypto::b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = Crypto::b64(json_encode(['iss' => $sa['client_email'], 'scope' => self::SCOPES, 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600]));
        $sig = '';
        if (!openssl_sign($header . '.' . $claims, $sig, $sa['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('JWT signing failed');
        }
        $jwt = $header . '.' . $claims . '.' . Crypto::b64($sig);
        $r = HttpClient::request('POST', 'https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt]));
        return json_decode($r['body'], true) ?: [];
    }

    private static function refreshToken(): array
    {
        $stored = self::loadOAuth();
        if (!$stored || empty($stored['refresh_token'])) {
            throw new \RuntimeException('Google account not connected');
        }
        $r = HttpClient::request('POST', 'https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'grant_type' => 'refresh_token',
            'refresh_token' => $stored['refresh_token'],
            'client_id' => Env::get('GOOGLE_CLIENT_ID'),
            'client_secret' => Env::get('GOOGLE_CLIENT_SECRET'),
        ]));
        return json_decode($r['body'], true) ?: [];
    }

    public static function consentUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => Env::get('GOOGLE_CLIENT_ID'),
            'redirect_uri' => Config::appUrl() . '/admin/system/google/callback',
            'response_type' => 'code',
            'scope' => self::SCOPES,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    public static function exchangeCode(string $code): void
    {
        $r = HttpClient::request('POST', 'https://oauth2.googleapis.com/token', ['Content-Type: application/x-www-form-urlencoded'], http_build_query([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => Env::get('GOOGLE_CLIENT_ID'),
            'client_secret' => Env::get('GOOGLE_CLIENT_SECRET'),
            'redirect_uri' => Config::appUrl() . '/admin/system/google/callback',
        ]), 1);
        $j = json_decode($r['body'], true) ?: [];
        if (empty($j['refresh_token'])) {
            throw new \RuntimeException('No refresh token returned');
        }
        $path = self::tokenPath();
        @mkdir(dirname($path), 0750, true);
        file_put_contents($path, Crypto::encrypt(json_encode(['refresh_token' => $j['refresh_token'], 'connected_at' => gmdate('c')]), 'google:oauth'), LOCK_EX);
        @chmod($path, 0600);
        @unlink(Config::storage('cache/google_access_' . md5(Config::env()) . '.json'));
    }

    public static function loadOAuth(): ?array
    {
        $p = self::tokenPath();
        if (!is_file($p)) {
            return null;
        }
        try {
            return json_decode(Crypto::decrypt((string)file_get_contents($p), 'google:oauth'), true);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function tokenPath(): string
    {
        return Env::get('GOOGLE_TOKEN_PATH', Config::storage('keys/google-oauth-' . Config::env() . '.enc'));
    }

    public static function isConfigured(): bool
    {
        return Env::get('GOOGLE_AUTH_MODE', 'oauth') === 'service_account' ? is_readable((string)Env::get('GOOGLE_SA_FILE')) : self::loadOAuth() !== null;
    }
}
