<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\DB;
use App\Core\Logger;
use App\Integrations\DocumentStore;
use App\Integrations\Vault;

/**
 * Transactional outbox bridging MySQL and Google (no shared atomic transaction).
 * Rows are written inside the business transaction; dispatch happens after
 * commit (inline best-effort) and by cron with exponential backoff. Records
 * stay in a protected 'pending' sync state until the external write succeeds,
 * and approval workflows refuse records that are not 'synced'.
 */
final class OutboxService
{
    private const MARKABLE = ['identities', 'player_registrations', 'documents'];
    private const MAX_ATTEMPTS = 10;
    private static array $pending = [];

    public static function vaultPut(DB $db, string $collection, string $ref, array $plain, ?array $mark = null): int
    {
        $sealed = Vault::seal($collection, $ref, $plain);
        $key = hash('sha256', 'vault_put|' . $collection . '|' . $ref . '|' . bin2hex(random_bytes(8)));
        $id = $db->insert('integration_outbox', [
            'idempotency_key' => $key,
            'kind' => 'vault_put',
            'target_ref' => $collection . ':' . $ref,
            'payload_enc' => json_encode(['c' => $collection, 'ref' => $ref, 'sealed' => $sealed, 'mark' => $mark]),
            'status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now_utc(), 'created_at' => now_utc(),
        ]);
        self::$pending[] = $id;
        return $id;
    }

    public static function vaultDelete(DB $db, string $collection, string $ref): int
    {
        $id = $db->insert('integration_outbox', [
            'idempotency_key' => hash('sha256', 'vault_delete|' . $collection . '|' . $ref),
            'kind' => 'vault_delete', 'target_ref' => $collection . ':' . $ref,
            'payload_enc' => json_encode(['c' => $collection, 'ref' => $ref]),
            'status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now_utc(), 'created_at' => now_utc(),
        ]);
        self::$pending[] = $id;
        return $id;
    }

    public static function docPut(DB $db, int $documentId, string $publicId, string $encryptedBlob): int
    {
        $dir = Config::storage('private/outbox');
        @mkdir($dir, 0700, true);
        file_put_contents($dir . '/' . $publicId . '.bin', $encryptedBlob, LOCK_EX);
        @chmod($dir . '/' . $publicId . '.bin', 0600);
        $id = $db->insert('integration_outbox', [
            'idempotency_key' => hash('sha256', 'doc_put|' . $publicId),
            'kind' => 'doc_put', 'target_ref' => 'document:' . $documentId,
            'payload_enc' => json_encode(['doc' => $documentId, 'pid' => $publicId]),
            'status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now_utc(), 'created_at' => now_utc(),
        ]);
        self::$pending[] = $id;
        return $id;
    }

    public static function docDelete(DB $db, int $documentId, string $storeRef): int
    {
        $id = $db->insert('integration_outbox', [
            'idempotency_key' => hash('sha256', 'doc_delete|' . $documentId),
            'kind' => 'doc_delete', 'target_ref' => 'document:' . $documentId,
            'payload_enc' => json_encode(['doc' => $documentId, 'ref' => $storeRef]),
            'status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now_utc(), 'created_at' => now_utc(),
        ]);
        self::$pending[] = $id;
        return $id;
    }

    /** Called after the business transaction commits. Never throws. */
    public static function flushPending(): void
    {
        $ids = self::$pending;
        self::$pending = [];
        foreach ($ids as $id) {
            try {
                self::dispatch($id);
            } catch (\Throwable $e) {
                Logger::warning('Outbox inline dispatch deferred', ['id' => $id, 'err' => $e->getMessage()]);
            }
        }
    }

    public static function discardPending(): void { self::$pending = []; }

    public static function dispatch(int $id): bool
    {
        $db = DB::connection();
        $row = $db->one('SELECT * FROM integration_outbox WHERE id = :id', ['id' => $id]);
        if (!$row || !in_array($row['status'], ['pending', 'failed'], true)) {
            return true;
        }
        $p = json_decode((string)$row['payload_enc'], true) ?: [];
        try {
            switch ($row['kind']) {
                case 'vault_put':
                    Vault::putSealed($p['c'], $p['ref'], $p['sealed']);
                    break;
                case 'vault_delete':
                    Vault::delete($p['c'], $p['ref']);
                    break;
                case 'doc_put':
                    $file = Config::storage('private/outbox/' . $p['pid'] . '.bin');
                    if (!is_file($file)) {
                        throw new \RuntimeException('Staged blob missing');
                    }
                    $ref = DocumentStore::driver()->put($p['pid'], (string)file_get_contents($file));
                    $db->update('documents', ['store_ref' => $ref, 'store' => DocumentStore::driver()->name(), 'sync_status' => 'synced'], 'id = :id', ['id' => $p['doc']]);
                    @unlink($file);
                    break;
                case 'doc_delete':
                    if (!empty($p['ref'])) {
                        DocumentStore::driver()->delete($p['ref']);
                    }
                    $staged = Config::storage('private/outbox/' . ($db->val('SELECT public_id FROM documents WHERE id = :id', ['id' => $p['doc']]) ?? 'x') . '.bin');
                    if (is_file($staged)) {
                        @unlink($staged);
                    }
                    break;
                default:
                    throw new \RuntimeException('Unknown outbox kind');
            }
            $db->tx(function (DB $db) use ($row, $p) {
                $db->update('integration_outbox', ['status' => 'done', 'done_at' => now_utc(), 'payload_enc' => null, 'last_error' => null], 'id = :id', ['id' => $row['id']]);
                if (!empty($p['mark']) && in_array($p['mark'][0] ?? '', self::MARKABLE, true)) {
                    // Mark synced only when no other pending writes for the same target remain.
                    $others = (int)$db->val("SELECT COUNT(*) FROM integration_outbox WHERE target_ref = :t AND status IN ('pending','failed') AND id <> :id", ['t' => $row['target_ref'], 'id' => $row['id']]);
                    if ($others === 0) {
                        $db->update($p['mark'][0], ['sync_status' => 'synced'], 'id = :id', ['id' => (int)$p['mark'][1]]);
                    }
                }
            });
            return true;
        } catch (\Throwable $e) {
            $attempts = (int)$row['attempts'] + 1;
            $delayMin = min(60, 2 ** min($attempts, 6));
            $db->update('integration_outbox', [
                'attempts' => $attempts,
                'status' => $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending',
                'next_attempt_at' => gmdate('Y-m-d H:i:s', time() + $delayMin * 60),
                'last_error' => substr(\App\Core\Logger::scrub($e->getMessage()), 0, 250),
            ], 'id = :id', ['id' => $row['id']]);
            return false;
        }
    }

    /** Cron: process due rows. */
    public static function processDue(int $limit = 50): array
    {
        $rows = DB::connection()->all("SELECT id FROM integration_outbox WHERE status = 'pending' AND next_attempt_at <= :n ORDER BY id LIMIT " . (int)$limit, ['n' => now_utc()]);
        $ok = 0;
        $fail = 0;
        foreach ($rows as $r) {
            self::dispatch((int)$r['id']) ? $ok++ : $fail++;
        }
        return ['ok' => $ok, 'failed' => $fail];
    }

    public static function retryFailed(int $id): void
    {
        DB::connection()->update('integration_outbox', ['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now_utc()], "id = :id AND status = 'failed'", ['id' => $id]);
        self::dispatch($id);
    }
}
