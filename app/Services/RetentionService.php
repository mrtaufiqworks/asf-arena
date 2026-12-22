<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\DB;

/**
 * Data retention:
 *  - confidential documents deleted automatically 180 days (configurable) after the
 *    tournament ends (Drive objects, staged blobs, references), unless on documented hold;
 *  - remaining private identifiers/contact data (vault 'registration' records) deleted after
 *    a separate configurable period (default 730 days);
 *  - historical names, teams, competition records and statistics are retained.
 * Backups older than their retention period are removed by BackupService.
 */
final class RetentionService
{
    public static function scheduleForEdition(int $editionId): int
    {
        $db = DB::connection();
        $e = $db->one('SELECT * FROM editions WHERE id = :id', ['id' => $editionId]);
        if (!$e || !$e['end_date']) {
            return 0;
        }
        $days = SettingsService::int('retention_document_days', 180);
        $deleteAfter = gmdate('Y-m-d H:i:s', strtotime($e['end_date'] . ' 23:59:59 +08:00') + $days * 86400);
        $n = 0;
        $n += $db->run("UPDATE documents SET delete_after = :d WHERE delete_after IS NULL AND deleted_at IS NULL AND owner_type = 'player_registration' AND owner_id IN (SELECT id FROM player_registrations WHERE edition_id = :e)", ['d' => $deleteAfter, 'e' => $editionId])->rowCount();
        $n += $db->run("UPDATE documents SET delete_after = :d WHERE delete_after IS NULL AND deleted_at IS NULL AND owner_type = 'payment' AND owner_id IN (SELECT ps.id FROM payment_submissions ps JOIN teams t ON t.id = ps.team_id WHERE t.edition_id = :e)", ['d' => $deleteAfter, 'e' => $editionId])->rowCount();
        $n += $db->run("UPDATE documents SET delete_after = :d WHERE delete_after IS NULL AND deleted_at IS NULL AND owner_type = 'protest' AND owner_id IN (SELECT p.id FROM protests p JOIN matches m ON m.id = p.match_id WHERE m.edition_id = :e)", ['d' => $deleteAfter, 'e' => $editionId])->rowCount();
        $n += $db->run("UPDATE documents SET delete_after = :d WHERE delete_after IS NULL AND deleted_at IS NULL AND owner_type = 'incident' AND owner_id IN (SELECT id FROM incidents WHERE edition_id = :e)", ['d' => $deleteAfter, 'e' => $editionId])->rowCount();
        AuditService::log('retention.scheduled', 'edition', $editionId, ['edition_id' => $editionId, 'after' => ['documents' => $n, 'delete_after' => $deleteAfter]]);
        return $n;
    }

    public static function run(): array
    {
        $db = DB::connection();
        $docs = 0;
        foreach ($db->all('SELECT id FROM documents WHERE delete_after IS NOT NULL AND delete_after <= :n AND deleted_at IS NULL AND retention_hold = 0 LIMIT 200', ['n' => now_utc()]) as $d) {
            $db->tx(fn(DB $db) => DocumentService::delete($db, (int)$d['id'], 'retention schedule'));
            $docs++;
        }
        // Private identifiers/contacts for registrations of editions ended beyond the private retention period.
        $privDays = SettingsService::int('retention_private_days', 730);
        $vault = 0;
        foreach ($db->all("SELECT p.id, p.vault_ref FROM player_registrations p JOIN editions e ON e.id = p.edition_id WHERE e.end_date IS NOT NULL AND e.end_date < :cut AND p.sync_status <> 'purged' LIMIT 200", ['cut' => gmdate('Y-m-d', time() - $privDays * 86400)]) as $r) {
            $db->tx(function (DB $db) use ($r) {
                OutboxService::vaultDelete($db, 'registration', $r['vault_ref']);
                $db->update('player_registrations', ['sync_status' => 'purged'], 'id = :id', ['id' => $r['id']]);
            });
            $vault++;
        }
        OutboxService::flushPending();
        // Housekeeping of transient files.
        foreach (glob(Config::storage('mail/*.eml')) ?: [] as $f) {
            if (filemtime($f) < time() - 7 * 86400) {
                @unlink($f);
            }
        }
        foreach (glob(Config::storage('logs/*.log')) ?: [] as $f) {
            if (filemtime($f) < time() - 90 * 86400) {
                @unlink($f);
            }
        }
        $db->run("DELETE FROM email_tokens WHERE expires_at < :t", ['t' => gmdate('Y-m-d H:i:s', time() - 7 * 86400)]);
        $db->run("DELETE FROM checkin_scans WHERE created_at < :t", ['t' => gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
        if ($docs || $vault) {
            AuditService::log('retention.run', null, null, ['actor_role' => 'system', 'after' => ['documents' => $docs, 'vault_records' => $vault]]);
        }
        return ['documents' => $docs, 'vault_records' => $vault];
    }

    public static function hold(int $documentId, bool $on, string $reason): void
    {
        DB::connection()->update('documents', ['retention_hold' => $on ? 1 : 0, 'retention_hold_reason' => $on ? mb_substr($reason, 0, 255) : null], 'id = :id', ['id' => $documentId]);
        AuditService::log($on ? 'retention.hold' : 'retention.release', 'document', $documentId, ['reason' => $reason]);
    }
}
