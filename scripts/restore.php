<?php
declare(strict_types=1);
/**
 * Restore an encrypted backup into the CURRENT database (replaces table contents).
 * Always restore into Testing first and verify before touching Production.
 *   php scripts/restore.php --file=asf-backup-YYYYMMDD-HHMMSS.asfb --confirm="RESTORE <file>"
 *   Production additionally requires --force-production
 */
require __DIR__ . '/_cli.php';

use App\Core\Config;
use App\Services\BackupService;

$file = basename((string)cli_opt('file', ''));
if ($file === '') {
    cli_fail('Usage: php scripts/restore.php --file=NAME --confirm="RESTORE NAME" [--force-production]');
}
if (cli_opt('confirm') !== 'RESTORE ' . $file) {
    cli_fail('Confirmation phrase missing or wrong. Expected --confirm="RESTORE ' . $file . '"');
}
if (Config::isProduction() && !cli_opt('force-production')) {
    cli_fail('Refusing to restore into PRODUCTION without --force-production. Restore into Testing first.');
}
if (!BackupService::verify($file)) {
    cli_fail('Backup failed verification; nothing was changed.');
}
$counts = BackupService::restore($file);
cli_out('Restored ' . array_sum($counts) . ' rows across ' . count($counts) . ' tables.');
cli_out('Next: php scripts/cron.php --only=outbox  (re-sync pending vault/document jobs) and review /admin/system/health');
