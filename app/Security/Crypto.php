<?php
declare(strict_types=1);

namespace App\Security;

/**
 * Application-level authenticated encryption: AES-256-GCM via OpenSSL.
 *  - 96-bit random nonce per operation (random_bytes, CSPRNG)
 *  - 128-bit tag, verified before any plaintext is returned
 *  - key version embedded for rotation
 *  - Additional authenticated data (AAD) binds ciphertext to its context
 *    (e.g. "vault:mykad:<ref>") so values cannot be swapped between records.
 */
final class Crypto
{
    private const PREFIX = 'e1';

    public static function encrypt(string $plaintext, string $aad, string $ring = 'enc'): string
    {
        $kr = Keyring::instance();
        $ver = $kr->current($ring);
        $key = $kr->ringKey($ring, $ver);
        $nonce = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
        if ($ct === false) {
            throw new \RuntimeException('Encryption failed');
        }
        return self::PREFIX . ':' . $ring . ':' . $ver . ':' . self::b64($nonce) . ':' . self::b64($ct . $tag);
    }

    public static function decrypt(string $envelope, string $aad): string
    {
        $parts = explode(':', $envelope);
        if (count($parts) !== 5 || $parts[0] !== self::PREFIX || !in_array($parts[1], ['enc', 'doc'], true) || !ctype_digit($parts[2])) {
            throw new \RuntimeException('Malformed ciphertext');
        }
        $key = Keyring::instance()->ringKey($parts[1], (int)$parts[2]);
        $nonce = self::unb64($parts[3]);
        $blob = self::unb64($parts[4]);
        if (strlen($nonce) !== 12 || strlen($blob) < 16) {
            throw new \RuntimeException('Malformed ciphertext');
        }
        $tag = substr($blob, -16);
        $ct = substr($blob, 0, -16);
        $pt = openssl_decrypt($ct, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
        if ($pt === false) {
            throw new \RuntimeException('Authentication failed');
        }
        return $pt;
    }

    public static function keyVersionOf(string $envelope): ?int
    {
        $p = explode(':', $envelope);
        return (count($p) === 5 && ctype_digit($p[2])) ? (int)$p[2] : null;
    }

    /** Re-encrypt under the current key version (key rotation). */
    public static function reencrypt(string $envelope, string $aad): string
    {
        $ring = explode(':', $envelope)[1] ?? 'enc';
        return self::encrypt(self::decrypt($envelope, $aad), $aad, $ring);
    }

    /** Binary format for documents: "ASFD1" | ver(2) | nonce(12) | tag(16) | ciphertext. */
    public static function encryptBlob(string $data, string $aad): string
    {
        $kr = Keyring::instance();
        $ver = $kr->current('doc');
        $nonce = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($data, 'aes-256-gcm', $kr->ringKey('doc', $ver), OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
        if ($ct === false) {
            throw new \RuntimeException('Encryption failed');
        }
        return 'ASFD1' . pack('n', $ver) . $nonce . $tag . $ct;
    }

    public static function decryptBlob(string $blob, string $aad): string
    {
        if (strlen($blob) < 35 || substr($blob, 0, 5) !== 'ASFD1') {
            throw new \RuntimeException('Malformed blob');
        }
        $ver = unpack('n', substr($blob, 5, 2))[1];
        $nonce = substr($blob, 7, 12);
        $tag = substr($blob, 19, 16);
        $ct = substr($blob, 35);
        $pt = openssl_decrypt($ct, 'aes-256-gcm', Keyring::instance()->ringKey('doc', $ver), OPENSSL_RAW_DATA, $nonce, $tag, $aad);
        if ($pt === false) {
            throw new \RuntimeException('Authentication failed');
        }
        return $pt;
    }

    /** Keyed fingerprint of a canonical MyKad (duplicate detection without storing it). */
    public static function mykadFingerprint(string $canonical, ?int $version = null): string
    {
        $kr = Keyring::instance();
        $version ??= $kr->current('fp');
        return hash_hmac('sha256', 'mykad|' . $canonical, $kr->ringKey('fp', $version));
    }

    /** Keyed lookup id for e-mail addresses (login lookup without plaintext column). */
    public static function emailLookup(string $email): string
    {
        return hash_hmac('sha256', 'email|' . strtolower(trim($email)), Keyring::instance()->key('email'));
    }

    public static function tokenHash(string $token): string
    {
        return hash_hmac('sha256', $token, Keyring::instance()->key('token'));
    }

    public static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function unb64(string $s): string
    {
        $r = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
        if ($r === false) {
            throw new \RuntimeException('Malformed base64');
        }
        return $r;
    }
}
