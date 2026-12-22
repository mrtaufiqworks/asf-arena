<?php
declare(strict_types=1);

namespace App\Integrations;

use App\Core\Config;
use App\Core\Env;

/**
 * Stores already-encrypted document blobs. Drivers: Google Drive (private
 * folder, no sharing links ever created) or local private storage (tests).
 */
final class DocumentStore
{
    private static ?DocumentStoreDriver $driver = null;

    public static function driver(): DocumentStoreDriver
    {
        if (self::$driver === null) {
            $d = Env::get('DOCUMENT_DRIVER', 'google');
            if ($d === 'local' && Config::isProduction() && !Env::bool('ALLOW_LOCAL_DOCUMENTS_IN_PRODUCTION')) {
                throw new \RuntimeException('Local document driver is not permitted in production');
            }
            self::$driver = $d === 'local' ? new LocalDocumentDriver(Config::storage('private/documents')) : new DriveDocumentDriver();
        }
        return self::$driver;
    }

    public static function setDriver(?DocumentStoreDriver $d): void { self::$driver = $d; }
}

interface DocumentStoreDriver
{
    public function name(): string;
    /** @return string store reference */
    public function put(string $objectName, string $encryptedBlob): string;
    public function get(string $ref): string;
    public function delete(string $ref): void;
    public function health(): array;
}

final class LocalDocumentDriver implements DocumentStoreDriver
{
    public function __construct(private string $dir)
    {
    }

    public function name(): string { return 'local'; }

    private function path(string $ref): string
    {
        if (!preg_match('/^[A-Za-z0-9]{26}\.bin$/', $ref)) {
            throw new \InvalidArgumentException('ref');
        }
        return $this->dir . '/' . substr($ref, -8, 2) . '/' . $ref;
    }

    public function put(string $objectName, string $encryptedBlob): string
    {
        if (Env::bool('DOCSTORE_SIMULATE_OUTAGE')) {
            throw new \RuntimeException('Document store unavailable (simulated)');
        }
        $ref = $objectName . '.bin';
        $p = $this->path($ref);
        @mkdir(dirname($p), 0700, true);
        file_put_contents($p, $encryptedBlob, LOCK_EX);
        @chmod($p, 0600);
        return $ref;
    }

    public function get(string $ref): string
    {
        $p = $this->path($ref);
        if (!is_file($p)) {
            throw new \RuntimeException('Document not found');
        }
        return (string)file_get_contents($p);
    }

    public function delete(string $ref): void
    {
        $p = $this->path($ref);
        if (is_file($p)) {
            file_put_contents($p, random_bytes(max(1, (int)filesize($p))));
            unlink($p);
        }
    }

    public function health(): array
    {
        return ['driver' => 'local', 'ok' => is_dir($this->dir) || @mkdir($this->dir, 0700, true)];
    }
}

final class DriveDocumentDriver implements DocumentStoreDriver
{
    private string $folderId;

    public function __construct()
    {
        $this->folderId = (string)Env::get('GOOGLE_DRIVE_FOLDER_ID', '');
        if (!preg_match('/^[A-Za-z0-9_-]{10,80}$/', $this->folderId)) {
            throw new \RuntimeException('GOOGLE_DRIVE_FOLDER_ID not configured');
        }
    }

    public function name(): string { return 'gdrive'; }

    public function put(string $objectName, string $encryptedBlob): string
    {
        $boundary = 'asf' . bin2hex(random_bytes(8));
        $meta = json_encode(['name' => $objectName . '.bin', 'parents' => [$this->folderId], 'mimeType' => 'application/octet-stream']);
        $body = "--$boundary\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n$meta\r\n--$boundary\r\nContent-Type: application/octet-stream\r\n\r\n$encryptedBlob\r\n--$boundary--";
        $r = HttpClient::request('POST', 'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id', [
            'Authorization: Bearer ' . GoogleAuth::accessToken(),
            'Content-Type: multipart/related; boundary=' . $boundary,
        ], $body, 3, 120);
        $j = json_decode($r['body'], true) ?: [];
        if ($r['status'] >= 300 || empty($j['id'])) {
            throw new \RuntimeException('Drive upload failed ' . $r['status']);
        }
        return (string)$j['id'];
    }

    public function get(string $ref): string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{10,80}$/', $ref)) {
            throw new \InvalidArgumentException('ref');
        }
        $r = HttpClient::request('GET', 'https://www.googleapis.com/drive/v3/files/' . $ref . '?alt=media', ['Authorization: Bearer ' . GoogleAuth::accessToken()], null, 3, 120);
        if ($r['status'] !== 200) {
            throw new \RuntimeException('Drive download failed ' . $r['status']);
        }
        return $r['body'];
    }

    public function delete(string $ref): void
    {
        if (!preg_match('/^[A-Za-z0-9_-]{10,80}$/', $ref)) {
            throw new \InvalidArgumentException('ref');
        }
        $r = HttpClient::request('DELETE', 'https://www.googleapis.com/drive/v3/files/' . $ref, ['Authorization: Bearer ' . GoogleAuth::accessToken()]);
        if ($r['status'] >= 300 && $r['status'] !== 404) {
            throw new \RuntimeException('Drive delete failed ' . $r['status']);
        }
    }

    public function health(): array
    {
        try {
            $r = HttpClient::request('GET', 'https://www.googleapis.com/drive/v3/files/' . $this->folderId . '?fields=id,trashed', ['Authorization: Bearer ' . GoogleAuth::accessToken()], null, 1);
            return ['driver' => 'google_drive', 'ok' => $r['status'] === 200];
        } catch (\Throwable $e) {
            return ['driver' => 'google_drive', 'ok' => false, 'error' => substr($e->getMessage(), 0, 120)];
        }
    }
}
