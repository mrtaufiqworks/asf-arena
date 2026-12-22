<?php
declare(strict_types=1);

namespace App\Helpers;

/** Malaysian telephone numbers. Canonical: national digits starting with 0. */
final class Phone
{
    public static function normalize(string $input): ?string
    {
        $d = preg_replace('/[^\d+]/', '', $input) ?? '';
        if (str_starts_with($d, '+60')) {
            $d = '0' . substr($d, 3);
        } elseif (str_starts_with($d, '60') && strlen($d) >= 11) {
            $d = '0' . substr($d, 2);
        }
        $d = str_replace('+', '', $d);
        // Mobile: 01X + 7-8 digits. Landline: 0[2-9] + 7-9 digits.
        if (preg_match('/^01\d{8,9}$/', $d) || preg_match('/^0[2-9]\d{7,9}$/', $d)) {
            return $d;
        }
        return null;
    }

    public static function format(string $canonical): string
    {
        if (str_starts_with($canonical, '01')) {
            return substr($canonical, 0, 3) . '-' . substr($canonical, 3);
        }
        if (str_starts_with($canonical, '03')) {
            return substr($canonical, 0, 2) . '-' . substr($canonical, 2);
        }
        return substr($canonical, 0, 3) . '-' . substr($canonical, 3);
    }
}
