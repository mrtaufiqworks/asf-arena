<?php
declare(strict_types=1);

namespace App\Integrations;

use App\Core\Config;
use App\Core\Env;
use App\Security\Crypto;

/**
 * Web Push using VAPID (RFC 8292) with an EMPTY payload ("tickle").
 * The service worker then fetches /api/notifications/latest over the
 * authenticated session, so no personal data ever transits the push service
 * or appears on a lock screen preview. Keys: VAPID_PUBLIC_KEY (base64url raw
 * uncompressed P-256 point) and VAPID_PRIVATE_KEY_FILE (PEM, outside web root).
 */
final class WebPush
{
    public static function configured(): bool
    {
        $f = Env::get('VAPID_PRIVATE_KEY_FILE');
        return Env::get('VAPID_PUBLIC_KEY') && $f && is_readable($f);
    }

    /** @return int HTTP status from the push service (404/410 => subscription gone) */
    public static function send(string $endpoint, int $ttl = 3600): int
    {
        $aud = parse_url($endpoint, PHP_URL_SCHEME) . '://' . parse_url($endpoint, PHP_URL_HOST);
        $jwt = self::vapidJwt($aud);
        $r = HttpClient::request('POST', $endpoint, [
            'TTL: ' . $ttl,
            'Urgency: normal',
            'Content-Length: 0',
            'Authorization: vapid t=' . $jwt . ', k=' . Env::get('VAPID_PUBLIC_KEY'),
        ], '', 1, 10);
        return $r['status'];
    }

    private static function vapidJwt(string $aud): string
    {
        $h = Crypto::b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $c = Crypto::b64(json_encode(['aud' => $aud, 'exp' => time() + 43200, 'sub' => 'mailto:' . Env::get('MAIL_FROM', 'no-reply@' . Config::host())]));
        $der = '';
        $key = openssl_pkey_get_private((string)file_get_contents((string)Env::get('VAPID_PRIVATE_KEY_FILE')));
        if (!$key || !openssl_sign($h . '.' . $c, $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('VAPID signing failed');
        }
        return $h . '.' . $c . '.' . Crypto::b64(self::derToRaw($der));
    }

    /** Convert an ASN.1 DER ECDSA signature to the 64-byte raw r||s form. */
    public static function derToRaw(string $der): string
    {
        $pos = 2;
        if (ord($der[1]) & 0x80) {
            $pos += ord($der[1]) & 0x7F;
        }
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $pos++; // 0x02
            $len = ord($der[$pos++]);
            $int = substr($der, $pos, $len);
            $pos += $len;
            $int = ltrim($int, "\x00");
            $out .= str_pad($int, 32, "\x00", STR_PAD_LEFT);
        }
        return $out;
    }

    /** Generate a VAPID key pair (used by scripts/keygen.php --vapid). */
    public static function generateKeys(): array
    {
        $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        openssl_pkey_export($k, $pem);
        $d = openssl_pkey_get_details($k);
        $pub = "\x04" . str_pad($d['ec']['x'], 32, "\x00", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\x00", STR_PAD_LEFT);
        return ['private_pem' => $pem, 'public_b64url' => Crypto::b64($pub)];
    }
}
