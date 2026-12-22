<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Config;
use App\Core\DB;
use App\Integrations\DocumentStore;
use App\Services\BackupService;
use App\Services\DocumentService;
use App\Services\RetentionService;
use App\Services\SettingsService;
use Tests\Fixtures as F;
use Tests\TestCase;

final class AuditVerify
{
    public static function ok(): bool
    {
        return \App\Services\AuditService::verifyChain()['ok'];
    }
}

/** Backups, restore, retention and job-runner behaviour. */
final class OperationsTest extends TestCase
{
    public function testEncryptedBackupVerifiesAndRestores(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        F::approvedTeam($ed, $ed['c06'], F::school('SEK BACKUP'), $admin);
        $db = DB::connection();
        $teamsBefore = (int)$db->val('SELECT COUNT(*) FROM teams');
        $r = BackupService::create();
        $this->assertTrue($r['ok'], 'backup verified');
        $blob = (string)file_get_contents(BackupService::dir() . '/' . $r['file']);
        $this->assertSame('ASFB1', substr($blob, 0, 5));
        $this->assertNotContains('SEK BACKUP', $blob, 'backup content is encrypted');
        // Keys never travel inside backups.
        $plain = BackupService::decrypt($r['file']);
        $ring = json_decode((string)file_get_contents(Config::keyringPath()), true);
        $this->assertNotContains($ring['backup'], $plain);
        $this->assertNotContains($ring['enc']['keys']['1'], $plain);
        // Simulate data loss and restore.
        $original = (string)$db->val('SELECT name FROM teams ORDER BY id LIMIT 1');
        $db->run("UPDATE teams SET name = 'CORRUPTED'");
        $db->run('DELETE FROM announcements');
        $counts = BackupService::restore($r['file']);
        $this->assertSame($teamsBefore, $counts['teams']);
        $this->assertSame($original, (string)$db->val('SELECT name FROM teams ORDER BY id LIMIT 1'), 'data restored');
        $this->assertTrue(AuditVerify::ok(), 'audit chain intact after restore');
    }

    public function testTamperedBackupFailsVerification(): void
    {
        F::edition();
        $r = BackupService::create();
        $path = BackupService::dir() . '/' . $r['file'];
        $blob = (string)file_get_contents($path);
        $blob[strlen($blob) - 5] = chr(ord($blob[strlen($blob) - 5]) ^ 0x01);
        file_put_contents($path, $blob);
        $this->assertFalse(BackupService::verify($r['file']));
        $this->assertThrows(fn() => BackupService::restore($r['file']));
    }

    public function testDocumentRetentionDeletesAfterWindowUnlessHeld(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $b = F::approvedTeam($ed, $ed['c06'], F::school('SEK RETENTION'), $admin);
        F::lockedSquad($b, $admin, 11);
        $db = DB::connection();
        // Edition ended long ago → 180-day document window has passed.
        $db->update('editions', ['end_date' => gmdate('Y-m-d', time() - 200 * 86400)], 'id = :id', ['id' => $ed['id']]);
        $this->assertSame(180, SettingsService::int('retention_document_days', 180));
        $scheduled = RetentionService::scheduleForEdition((int)$ed['id']);
        $this->assertTrue($scheduled > 0);
        $held = (int)$db->val("SELECT id FROM documents WHERE owner_type = 'player_registration' AND deleted_at IS NULL ORDER BY id LIMIT 1");
        F::actingAs($admin);
        RetentionService::hold($held, true, 'open dispute');
        $total = (int)$db->val('SELECT COUNT(*) FROM documents WHERE deleted_at IS NULL AND delete_after IS NOT NULL');
        $res = RetentionService::run();
        $this->assertSame($total - 1, $res['documents'], 'all scheduled documents except the held one deleted');
        $this->assertNull($db->val('SELECT deleted_at FROM documents WHERE id = :id', ['id' => $held]));
        $gone = $db->one('SELECT * FROM documents WHERE deleted_at IS NOT NULL LIMIT 1');
        $this->assertThrows(fn() => DocumentService::fetch((int)$gone['id'], 'test'));
        $this->assertTrue((bool)$db->val("SELECT 1 FROM audit_logs WHERE action = 'retention.run'"));
    }

    public function testDocumentStorageIsEncryptedAtRest(): void
    {
        $ed = F::edition();
        $admin = F::user('admin');
        $b = F::approvedTeam($ed, $ed['c06'], F::school('SEK DOC'), $admin);
        $doc = DB::connection()->one("SELECT * FROM documents ORDER BY id LIMIT 1");
        $this->assertNotNull($doc);
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(Config::storage('private/documents'), \FilesystemIterator::SKIP_DOTS)) as $f) {
            $files[] = (string)$f;
        }
        $this->assertTrue(count($files) > 0, 'local document driver wrote files');
        foreach ($files as $f) {
            $raw = (string)file_get_contents($f);
            $this->assertSame('ASFD1', substr($raw, 0, 5), 'documents stored as encrypted blobs');
            $this->assertFalse(str_contains($raw, "\x89PNG") || str_contains($raw, 'JFIF') || str_contains($raw, '%PDF-'), 'no plaintext file signature');
        }
        F::actingAs($admin);
        $f = DocumentService::fetch((int)$doc['id'], 'test');
        $this->assertTrue(strlen($f['data']) > 0);
        $this->assertTrue((bool)DB::connection()->val("SELECT 1 FROM audit_logs WHERE action = 'document.access'"), 'document access audited');
    }

    public function testCronJobsRunAndAreRecorded(): void
    {
        F::edition();
        @mkdir(Config::storage('cache'), 0700, true);
        $r = \App\Services\JobService::run(['outbox', 'delivery', 'cleanup']);
        $this->assertTrue(isset($r['outbox'], $r['delivery'], $r['cleanup']));
        $this->assertSame(3, (int)DB::connection()->val("SELECT COUNT(*) FROM job_runs WHERE status = 'ok'"));
    }
}
