<?php
declare(strict_types=1);
/**
 * cPanel cron entry point. Recommended cron (every minute):
 *   * * * * * /usr/local/bin/php /home/USER/asf_arena/scripts/cron.php >/dev/null 2>&1
 * Runs: outbox (Vault/Drive sync), delivery (email/push), reminders, retention,
 * backup (daily), cleanup (expired sessions/tokens), overdue (payment deadlines).
 *   php scripts/cron.php --only=outbox,delivery
 */
require __DIR__ . '/_cli.php';

use App\Services\JobService;

$only = cli_opt('only');
$jobs = $only ? array_map('trim', explode(',', $only)) : JobService::JOBS;
$res = JobService::run($jobs);
cli_out(json_encode($res, JSON_UNESCAPED_SLASHES));
