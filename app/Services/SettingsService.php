<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/** Key/value platform settings with typed accessors and safe defaults. */
final class SettingsService
{
    private static ?array $cache = null;

    public const DEFAULTS = [
        'maintenance_mode' => '0',
        'site_name' => 'ASF ARENA',
        'site_tagline_ms' => 'ALL STARS FIESTA',
        'site_tagline_en' => 'ALL STARS FIESTA',
        'theme_primary' => '#0A3AA8',
        'theme_accent' => '#FFC72C',
        'logo_path' => '',
        'banner_path' => '',
        'contact_email' => '',
        'contact_phone' => '',
        'about_ms' => '',
        'about_en' => '',
        'rules_ms' => '',
        'rules_en' => '',
        'faq_ms' => '',
        'faq_en' => '',
        'privacy_ms' => '',
        'privacy_en' => '',
        'terms_ms' => '',
        'terms_en' => '',
        'bank_details' => '',
        'payment_qr_path' => '',
        'modules' => '{"registration":1,"checkin":1,"live":1,"protests":1,"appeals":1,"certificates":1,"push":1}',
        'retention_document_days' => '180',
        'retention_private_days' => '730',
        'notify_sound_default' => '1',
        'consent_text_version' => '2027.1',
        'invitation_ttl_hours' => '72',
        'backup_retention_days' => '30',
        'login_max_attempts' => '5',
        'login_lock_minutes' => '15',
    ];

    public static function all(): array
    {
        if (self::$cache === null) {
            self::$cache = self::DEFAULTS;
            try {
                foreach (DB::connection()->all('SELECT skey, svalue FROM settings') as $r) {
                    self::$cache[$r['skey']] = $r['svalue'];
                }
            } catch (\Throwable) {
                // Database not yet initialised: defaults apply.
            }
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    public static function bool(string $key): bool
    {
        return in_array((string)self::get($key, '0'), ['1', 'true', 'on'], true);
    }

    public static function int(string $key, int $default = 0): int
    {
        $v = self::get($key);
        return is_numeric($v) ? (int)$v : $default;
    }

    public static function set(string $key, ?string $value, ?int $userId): void
    {
        if (!preg_match('/^[a-z0-9_]{1,100}$/', $key)) {
            throw new \InvalidArgumentException('key');
        }
        $db = DB::connection();
        $db->tx(function (DB $db) use ($key, $value, $userId) {
            $exists = $db->lockOne('SELECT skey FROM settings WHERE skey = :k', ['k' => $key]);
            if ($exists) {
                $db->update('settings', ['svalue' => $value, 'updated_at' => now_utc(), 'updated_by' => $userId], 'skey = :k', ['k' => $key]);
            } else {
                $db->insert('settings', ['skey' => $key, 'svalue' => $value, 'updated_at' => now_utc(), 'updated_by' => $userId]);
            }
        });
        self::$cache = null;
    }

    public static function moduleEnabled(string $module): bool
    {
        $m = json_decode((string)self::get('modules', '{}'), true) ?: [];
        return !array_key_exists($module, $m) || (bool)$m[$module];
    }

    public static function flush(): void { self::$cache = null; }
}
