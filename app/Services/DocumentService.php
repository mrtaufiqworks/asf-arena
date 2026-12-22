<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\DB;
use App\Core\HttpException;
use App\Integrations\DocumentStore;
use App\Security\Crypto;

/**
 * Confidential documents: encrypted (AES-256-GCM, AAD bound to the document
 * id) before leaving the server, stored in the private Drive folder, fetched
 * and decrypted only after backend authorization, every access audited.
 */
final class DocumentService
{
    public const CONFIDENTIAL = ['spm_cert', 'mykad_copy', 'player_photo', 'captain_photo', 'payment_evidence', 'protest_evidence', 'incident_evidence', 'other'];

    public static function store(DB $db, string $ownerType, int $ownerId, string $category, array $accepted, ?int $uploadedBy, ?string $deleteAfter = null): int
    {
        if (!in_array($category, self::CONFIDENTIAL, true)) {
            throw new \InvalidArgumentException('category');
        }
        $pid = ulid();
        $id = $db->insert('documents', [
            'public_id' => $pid, 'owner_type' => $ownerType, 'owner_id' => $ownerId, 'category' => $category,
            'store' => DocumentStore::driver()->name(), 'store_ref' => null, 'mime' => $accepted['mime'],
            'size_bytes' => $accepted['size'], 'sha256' => $accepted['sha256'], 'is_encrypted' => 1,
            'sync_status' => 'pending', 'uploaded_by' => $uploadedBy, 'created_at' => now_utc(), 'delete_after' => $deleteAfter,
        ]);
        OutboxService::docPut($db, $id, $pid, Crypto::encryptBlob($accepted['data'], 'doc:' . $pid));
        return $id;
    }

    /** @return array{data:string,mime:string,name:string} — caller MUST have authorized. */
    public static function fetch(int $documentId, string $purpose): array
    {
        $db = DB::connection();
        $d = $db->one('SELECT * FROM documents WHERE id = :id AND deleted_at IS NULL', ['id' => $documentId]);
        if (!$d) {
            throw new HttpException(404);
        }
        if ($d['sync_status'] === 'synced' && $d['store_ref']) {
            $blob = DocumentStore::driver()->get($d['store_ref']);
        } else {
            $staged = Config::storage('private/outbox/' . $d['public_id'] . '.bin');
            if (!is_file($staged)) {
                throw new HttpException(503, 'err.document_unavailable');
            }
            $blob = (string)file_get_contents($staged);
        }
        $data = Crypto::decryptBlob($blob, 'doc:' . $d['public_id']);
        if (!hash_equals($d['sha256'], hash('sha256', $data))) {
            throw new \RuntimeException('Document integrity check failed');
        }
        AuditService::log('document.access', 'document', $d['public_id'], ['reason' => $purpose, 'after' => ['category' => $d['category']]]);
        $ext = match ($d['mime']) { 'application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg', 'video/mp4' => 'mp4', 'video/webm' => 'webm', default => 'bin' };
        return ['data' => $data, 'mime' => $d['mime'], 'name' => $d['category'] . '-' . $d['public_id'] . '.' . $ext];
    }

    public static function delete(DB $db, int $documentId, string $reason): void
    {
        $d = $db->one('SELECT * FROM documents WHERE id = :id AND deleted_at IS NULL', ['id' => $documentId]);
        if (!$d) {
            return;
        }
        $db->update('documents', ['deleted_at' => now_utc()], 'id = :id', ['id' => $documentId]);
        OutboxService::docDelete($db, $documentId, (string)$d['store_ref']);
        AuditService::log('document.delete', 'document', $d['public_id'], ['reason' => $reason]);
    }

    public static function row(int $id): ?array
    {
        return DB::connection()->one('SELECT * FROM documents WHERE id = :id', ['id' => $id]);
    }

    /** Write a non-confidential public image (team logo, approved photo, sponsor logo). */
    public static function publishImage(string $folder, array $accepted): string
    {
        if (!in_array($folder, ['logos', 'players', 'sponsors', 'branding'], true)) {
            throw new \InvalidArgumentException('folder');
        }
        $dir = Config::publicPath('media/' . $folder);
        @mkdir($dir, 0755, true);
        $name = strtolower(ulid()) . '.' . $accepted['ext'];
        file_put_contents($dir . '/' . $name, $accepted['data'], LOCK_EX);
        return '/media/' . $folder . '/' . $name;
    }

    public static function unpublishImage(?string $path): void
    {
        if ($path && preg_match('#^/media/(logos|players|sponsors|branding)/[a-z0-9]{26}\.(jpg|png)$#', $path)) {
            @unlink(Config::publicPath(ltrim($path, '/')));
        }
    }
}
