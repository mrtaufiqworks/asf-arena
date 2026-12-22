<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Applies database/migrations/*.sql in order and records them in schema_migrations.
 * The SQL is authored for MySQL/MariaDB. For the automated test suite (SQLite)
 * statements are mechanically translated (AUTO_INCREMENT, ENGINE clauses, UNSIGNED).
 */
final class Migrator
{
    public static function statements(string $sql, string $driver): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        $parts = array_filter(array_map('trim', explode(';', $sql)), fn($s) => $s !== '');
        if ($driver !== 'sqlite') {
            return array_values($parts);
        }
        $out = [];
        foreach ($parts as $s) {
            if (preg_match('/^ALTER\s+TABLE\s+\w+\s+MODIFY\b/i', $s)) {
                continue; // SQLite has no MODIFY and does not enforce VARCHAR lengths
            }
            $s = preg_replace('/BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY/i', 'INTEGER PRIMARY KEY AUTOINCREMENT', $s);
            $s = preg_replace('/\)\s*ENGINE=InnoDB[^;]*$/i', ')', $s);
            $s = preg_replace('/\bUNSIGNED\b/i', '', $s);
            $out[] = $s;
        }
        return $out;
    }

    /** @return string[] applied versions */
    public static function migrate(DB $db): array
    {
        $applied = [];
        $hasTable = $db->driver() === 'sqlite'
            ? (bool)$db->val("SELECT 1 FROM sqlite_master WHERE type='table' AND name='schema_migrations'")
            : (bool)$db->val("SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'schema_migrations'");
        $done = $hasTable ? array_column($db->all('SELECT version FROM schema_migrations'), 'version') : [];
        $files = glob(ASF_BASE . '/database/migrations/*.sql') ?: [];
        sort($files);
        foreach ($files as $f) {
            $version = basename($f, '.sql');
            if (in_array($version, $done, true)) {
                continue;
            }
            foreach (self::statements((string)file_get_contents($f), $db->driver()) as $stmt) {
                $db->pdo()->exec($stmt);
            }
            $db->insert('schema_migrations', ['version' => $version, 'applied_at' => now_utc()]);
            $applied[] = $version;
        }
        return $applied;
    }
}
