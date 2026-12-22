<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\Logger;

/**
 * Append-only, hash-chained audit trail. Each row stores SHA-256 over the
 * previous row's hash and its own canonical content, so any edit/deletion
 * breaks verification. There is no update/delete path in the application.
 * Sensitive values are redacted before storage.
 */
final class AuditService
{
    private const REDACT = ['password', 'mykad', 'phone', 'email', 'otp', 'token', 'secret', 'spm_no', 'emergency_name', 'emergency_phone', 'health', 'key', 'manager_phone'];

    public static function log(string $action, ?string $resourceType = null, string|int|null $resourceId = null, array $opts = []): void
    {
        $db = DB::connection();
        $u = AuthService::user();
        $row = [
            'occurred_at' => now_utc(),
            'actor_user_id' => $opts['actor_id'] ?? ($u['id'] ?? null),
            'actor_role' => $opts['actor_role'] ?? ($u['role'] ?? ($opts['actor_id'] ?? null ? null : 'public')),
            'action' => substr($action, 0, 80),
            'resource_type' => $resourceType,
            'resource_id' => $resourceId !== null ? (string)$resourceId : null,
            'edition_id' => $opts['edition_id'] ?? null,
            'outcome' => $opts['outcome'] ?? 'success',
            // Free-text reasons are scrubbed: staff sometimes paste identifiers into them.
            'reason' => isset($opts['reason']) ? mb_substr(Logger::scrub((string)$opts['reason']), 0, 2000) : null,
            'request_id' => \App\Core\Ctx::$v['ASF_REQUEST_ID'] ?? null,
            'ip_hash' => \App\Core\Ctx::$v['ASF_IP_HASH'] ?? null,
            'before_json' => isset($opts['before']) ? json_encode(self::redact($opts['before']), JSON_UNESCAPED_UNICODE) : null,
            'after_json' => isset($opts['after']) ? json_encode(self::redact($opts['after']), JSON_UNESCAPED_UNICODE) : null,
        ];
        try {
            $db->tx(function (DB $db) use ($row) {
                $last = $db->lockOne('SELECT hash FROM audit_logs ORDER BY id DESC LIMIT 1');
                $prev = $last['hash'] ?? str_repeat('0', 64);
                $row['prev_hash'] = $prev;
                $row['hash'] = self::hashRow($row, $prev);
                $db->insert('audit_logs', $row);
            });
        } catch (\Throwable $e) {
            Logger::error('Audit write failed', ['action' => $action, 'err' => $e->getMessage()]);
            throw $e; // privileged actions must not proceed silently without an audit record
        }
    }

    public static function hashRow(array $row, string $prev): string
    {
        $fields = ['occurred_at', 'actor_user_id', 'actor_role', 'action', 'resource_type', 'resource_id', 'edition_id', 'outcome', 'reason', 'request_id', 'ip_hash', 'before_json', 'after_json'];
        $canon = [];
        foreach ($fields as $f) {
            $canon[$f] = $row[$f] === null ? null : (string)$row[$f];
        }
        return hash('sha256', $prev . '|' . json_encode($canon, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @return array{ok:bool,checked:int,broken_at:?int} */
    public static function verifyChain(): array
    {
        $db = DB::connection();
        $prev = str_repeat('0', 64);
        $n = 0;
        $lastId = 0;
        while (true) {
            $rows = $db->all('SELECT * FROM audit_logs WHERE id > :id ORDER BY id ASC LIMIT 500', ['id' => $lastId]);
            if (!$rows) {
                break;
            }
            foreach ($rows as $r) {
                $n++;
                if ($r['prev_hash'] !== $prev || !hash_equals(self::hashRow($r, $prev), $r['hash'])) {
                    return ['ok' => false, 'checked' => $n, 'broken_at' => (int)$r['id']];
                }
                $prev = $r['hash'];
                $lastId = (int)$r['id'];
            }
        }
        return ['ok' => true, 'checked' => $n, 'broken_at' => null];
    }

    public static function redact(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $lk = strtolower((string)$k);
            $hit = false;
            foreach (self::REDACT as $s) {
                if (str_contains($lk, $s)) {
                    $hit = true;
                    break;
                }
            }
            $out[$k] = $hit ? '[redacted]' : (is_array($v) ? self::redact($v) : (is_string($v) ? Logger::scrub($v) : $v));
        }
        return $out;
    }
}
