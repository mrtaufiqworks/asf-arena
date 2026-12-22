<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\DB;
use App\Security\Keyring;

/**
 * Logical, encrypted backups of the operational database (no shell/mysqldump needed).
 * Format: "ASFB1" | nonce(12) | tag(16) | AES-256-GCM(gzip(JSON lines)) with the
 * dedicated backup key. Secrets (keyring, .env, Google tokens) are NEVER included.
 * Sessions and rate-limit buckets are excluded. Vault contents remain in Google
 * (with Google version history) and are referenced by opaque ids only.
 */
final class BackupService
{
    public const EXCLUDE = ['sessions', 'rate_limits'];

    public static function dir(): string
    {
        $d = Config::storage('backups');
        @mkdir($d, 0700, true);
        return $d;
    }

    public static function tables(): array
    {
        $db = DB::connection();
        $names = $db->driver() === 'sqlite'
            ? array_column($db->all("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"), 'name')
            : array_map(fn($r) => array_values($r)[0], $db->all('SHOW TABLES'));
        return array_values(array_diff($names, self::EXCLUDE));
    }

    public static function create(): array
    {
        $db = DB::connection();
        $lines = [json_encode(['asf_backup' => 1, 'created_at' => gmdate('c'), 'env' => Config::env()])];
        $counts = [];
        foreach (self::tables() as $t) {
            DB::ident($t);
            $counts[$t] = 0;
            $last = 0;
            $hasId = $t !== 'settings' && $t !== 'schema_migrations' && $t !== 'permissions' && $t !== 'auth_credentials';
            if ($hasId) {
                while (true) {
                    $rows = $db->all("SELECT * FROM $t WHERE id > :id ORDER BY id LIMIT 1000", ['id' => $last]);
                    if (!$rows) {
                        break;
                    }
                    foreach ($rows as $r) {
                        $lines[] = json_encode(['t' => $t, 'r' => $r], JSON_UNESCAPED_UNICODE);
                        $last = (int)$r['id'];
                        $counts[$t]++;
                    }
                }
            } else {
                foreach ($db->all("SELECT * FROM $t") as $r) {
                    $lines[] = json_encode(['t' => $t, 'r' => $r], JSON_UNESCAPED_UNICODE);
                    $counts[$t]++;
                }
            }
        }
        $plain = gzencode(implode("\n", $lines), 6);
        $nonce = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', Keyring::instance()->key('backup'), OPENSSL_RAW_DATA, $nonce, $tag, 'asf-backup', 16);
        $blob = 'ASFB1' . $nonce . $tag . $ct;
        $name = 'asf-' . Config::env() . '-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.asfbak';
        file_put_contents(self::dir() . '/' . $name, $blob, LOCK_EX);
        @chmod(self::dir() . '/' . $name, 0600);
        $id = $db->insert('backups', ['file_name' => $name, 'size_bytes' => strlen($blob), 'sha256' => hash('sha256', $blob), 'status' => 'created', 'created_at' => now_utc()]);
        $ok = self::verify($name);
        $db->update('backups', ['status' => $ok ? 'verified' : 'failed', 'verified_at' => $ok ? now_utc() : null], 'id = :id', ['id' => $id]);
        if (!$ok) {
            NotificationService::notifyAdmins('backup_failed', [], '/admin/system/backups', 'bk' . $id);
        }
        return ['file' => $name, 'ok' => $ok, 'counts' => $counts];
    }

    public static function decrypt(string $name): string
    {
        if (!preg_match('/^asf-[a-z]+-\d{8}-\d{6}-[a-f0-9]{6}\.asfbak$/', $name)) {
            throw new \InvalidArgumentException('name');
        }
        $blob = (string)file_get_contents(self::dir() . '/' . $name);
        if (substr($blob, 0, 5) !== 'ASFB1') {
            throw new \RuntimeException('Not a backup');
        }
        $pt = openssl_decrypt(substr($blob, 33), 'aes-256-gcm', Keyring::instance()->key('backup'), OPENSSL_RAW_DATA, substr($blob, 5, 12), substr($blob, 17, 16), 'asf-backup');
        if ($pt === false) {
            throw new \RuntimeException('Backup authentication failed');
        }
        return (string)gzdecode($pt);
    }

    public static function verify(string $name): bool
    {
        try {
            $data = self::decrypt($name);
            $first = json_decode(strtok($data, "\n"), true);
            return is_array($first) && ($first['asf_backup'] ?? 0) === 1;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Restore into the CURRENT database (replaces table contents). CLI only; refuses
     * production unless --force-production is given explicitly.
     */
    public static function restore(string $name): array
    {
        $db = DB::connection();
        $data = self::decrypt($name);
        $rows = [];
        foreach (explode("\n", $data) as $i => $line) {
            if ($i === 0 || $line === '') {
                continue;
            }
            $j = json_decode($line, true);
            $rows[$j['t']][] = $j['r'];
        }
        if ($db->driver() === 'mysql') {
            $db->run('SET FOREIGN_KEY_CHECKS = 0');
        } else {
            $db->pdo()->exec('PRAGMA foreign_keys = OFF');
        }
        $counts = [];
        try {
            $db->tx(function (DB $db) use ($rows, &$counts) {
                foreach (self::tables() as $t) {
                    DB::ident($t);
                    $db->run("DELETE FROM $t");
                    foreach ($rows[$t] ?? [] as $r) {
                        $db->insert($t, $r);
                    }
                    $counts[$t] = count($rows[$t] ?? []);
                }
            });
        } finally {
            if ($db->driver() === 'mysql') {
                $db->run('SET FOREIGN_KEY_CHECKS = 1');
            } else {
                $db->pdo()->exec('PRAGMA foreign_keys = ON');
            }
        }
        return $counts;
    }

    public static function prune(): int
    {
        $days = SettingsService::int('backup_retention_days', 30);
        $n = 0;
        foreach (DB::connection()->all('SELECT * FROM backups WHERE created_at < :c', ['c' => gmdate('Y-m-d H:i:s', time() - $days * 86400)]) as $b) {
            @unlink(self::dir() . '/' . $b['file_name']);
            DB::connection()->update('backups', ['status' => 'pruned'], 'id = :id', ['id' => $b['id']]);
            $n++;
        }
        return $n;
    }
}
