<?php
declare(strict_types=1);

namespace App\Security;

/** RFC 6238 TOTP (SHA-1, 6 digits, 30 s) for administrator MFA. */
final class Totp
{
    private const B32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::B32[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    public static function base32Decode(string $s): string
    {
        $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s) ?? '');
        $bits = '';
        foreach (str_split($s) as $c) {
            $bits .= str_pad(decbin(strpos(self::B32, $c)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }

    public static function code(string $secret, int $counter): string
    {
        $key = self::base32Decode($secret);
        $bin = pack('N*', 0) . pack('N*', $counter);
        $h = hash_hmac('sha1', $bin, $key, true);
        $o = ord($h[19]) & 0xF;
        $num = ((ord($h[$o]) & 0x7F) << 24) | ((ord($h[$o + 1]) & 0xFF) << 16) | ((ord($h[$o + 2]) & 0xFF) << 8) | (ord($h[$o + 3]) & 0xFF);
        return str_pad((string)($num % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Returns the matched counter (for replay prevention) or null. Window ±1 step. */
    public static function verify(string $secret, string $code, ?int $lastUsedCounter = null, ?int $time = null): ?int
    {
        if (!preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $counter = intdiv($time ?? time(), 30);
        for ($i = -1; $i <= 1; $i++) {
            $c = $counter + $i;
            if ($lastUsedCounter !== null && $c <= $lastUsedCounter) {
                continue;
            }
            if (hash_equals(self::code($secret, $c), $code)) {
                return $c;
            }
        }
        return null;
    }

    public static function uri(string $secret, string $label): string
    {
        return 'otpauth://totp/' . rawurlencode('ASF ARENA:' . $label) . '?secret=' . $secret . '&issuer=' . rawurlencode('ASF ARENA') . '&digits=6&period=30';
    }
}
