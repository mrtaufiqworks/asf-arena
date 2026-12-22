<?php
declare(strict_types=1);
/**
 * Create an encrypted, verified database backup (ASFB1 format, AES-256-GCM).
 *   php scripts/backup.php           # create + verify
 *   php scripts/backup.php --list
 *   php scripts/backup.php --verify=FILE
 */
require __DIR__ . '/_cli.php';

use App\Core\DB;
use App\Services\BackupService;

if (cli_opt('list')) {
    foreach (DB::connection()->all('SELECT file_name, size_bytes, status, created_at FROM backups ORDER BY id DESC LIMIT 50') as $b) {
        cli_out(sprintf('%-48s %10d  %-9s %s', $b['file_name'], $b['size_bytes'], $b['status'], $b['created_at']));
    }
    exit(0);
}
if ($f = cli_opt('verify')) {
    cli_out(BackupService::verify(basename($f)) ? 'OK: backup decrypts and verifies.' : 'FAILED verification.');
    exit(0);
}
$r = BackupService::create();
cli_out(json_encode($r, JSON_UNESCAPED_SLASHES));
