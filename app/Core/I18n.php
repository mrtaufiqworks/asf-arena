<?php
declare(strict_types=1);

namespace App\Core;

/** Bahasa Melayu (Malaysia) is the default; English is the alternative. */
final class I18n
{
    private static string $locale = 'ms';
    private static array $cache = [];

    public static function setLocale(string $l): void
    {
        self::$locale = in_array($l, ['ms', 'en'], true) ? $l : 'ms';
    }

    public static function locale(): string { return self::$locale; }

    public static function table(string $locale): array
    {
        if (!isset(self::$cache[$locale])) {
            $f = ASF_BASE . '/resources/lang/' . $locale . '.php';
            self::$cache[$locale] = is_file($f) ? (require $f) : [];
        }
        return self::$cache[$locale];
    }

    public static function has(string $key, string $locale): bool
    {
        return array_key_exists($key, self::table($locale));
    }

    public static function get(string $key, array $params = []): string
    {
        $s = self::table(self::$locale)[$key] ?? self::table('en')[$key] ?? null;
        if ($s === null) {
            // Humanise unknown keys rather than leaking dotted identifiers.
            $tail = substr($key, (int)strrpos($key, '.') + (str_contains($key, '.') ? 1 : 0));
            $s = ucfirst(str_replace('_', ' ', $tail));
        }
        foreach ($params as $k => $v) {
            $s = str_replace(':' . $k, (string)$v, $s);
        }
        return $s;
    }
}
