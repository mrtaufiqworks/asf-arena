<?php
declare(strict_types=1);
/**
 * Apply pending database migrations and seed reference data (permissions, settings).
 *   php scripts/migrate.php            # apply
 *   php scripts/migrate.php --status   # list applied migrations
 */
require __DIR__ . '/_cli.php';

use App\Core\DB;
use App\Core\Migrator;
use App\Services\PermissionService;

$db = DB::connection();
if (cli_opt('status')) {
    foreach ($db->all('SELECT version, applied_at FROM schema_migrations ORDER BY version') as $r) {
        cli_out($r['version'] . '  ' . $r['applied_at']);
    }
    exit(0);
}
$applied = Migrator::migrate($db);
PermissionService::seed($db);
cli_out($applied ? 'Applied: ' . implode(', ', $applied) : 'Nothing to migrate.');
cli_out('Permissions seeded (role defaults).');
