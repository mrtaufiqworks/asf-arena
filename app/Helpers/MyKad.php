<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * Malaysian MyKad helpers. Format validation is NOT identity authentication;
 * administrative document verification is still required.
 */
final class MyKad
{
    /** Canonical form: exactly 12 digits with a valid calendar date (YYMMDD). */
    public static function normalize(string $input): ?string
    {
        $digits = preg_replace('/[\s\-]/', '', $input) ?? '';
        if (!preg_match('/^\d{12}$/', $digits)) {
            return null;
        }
        if ($digits === str_repeat('0', 12)) {
            return null;
        }
        $yy = (int)substr($digits, 0, 2);
        $mm = (int)substr($digits, 2, 2);
        $dd = (int)substr($digits, 4, 2);
        $year = self::resolveCentury($yy);
        if (!checkdate($mm, $dd, $year)) {
            return null;
        }
        return $digits;
    }

    /**
     * Century resolution relative to the current year: two-digit years not later
     * than the current year are 20xx, otherwise 19xx.
     */
    public static function resolveCentury(int $yy, ?int $currentYear = null): int
    {
        $currentYear ??= (int)gmdate('Y');
        $cand = 2000 + $yy;
        return $cand <= $currentYear ? $cand : 1900 + $yy;
    }

    public static function birthDate(string $normalized): \DateTimeImmutable
    {
        $year = self::resolveCentury((int)substr($normalized, 0, 2));
        return new \DateTimeImmutable(sprintf('%04d-%s-%s', $year, substr($normalized, 2, 2), substr($normalized, 4, 2)));
    }

    public static function birthYear(string $normalized): int
    {
        return (int)self::birthDate($normalized)->format('Y');
    }

    public static function format(string $normalized): string
    {
        return substr($normalized, 0, 6) . '-' . substr($normalized, 6, 2) . '-' . substr($normalized, 8, 4);
    }

    public static function mask(string $normalized): string
    {
        return substr($normalized, 0, 2) . '••••-••-••' . substr($normalized, -2);
    }
}
