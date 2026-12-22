<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\DB;
use App\Core\Env;
use App\Integrations\DocumentStore;
use App\Integrations\GoogleAuth;
use App\Integrations\Vault;
use App\Integrations\WebPush;
use App\Security\Keyring;
use App\Security\UploadGuard;

/** Restricted System Health view (technical detail is shown to administrators only). */
final class HealthService
{
    public static function report(bool $probeExternal = false): array
    {
        $checks = [];
        $add = function (string $name, bool $ok, string $detail = '', string $level = 'error') use (&$checks) {
            $checks[] = ['name' => $name, 'ok' => $ok, 'detail' => $detail, 'level' => $ok ? 'ok' : $level];
        };
        $add('PHP version >= 8.1', version_compare(PHP_VERSION, '8.1.0', '>='), PHP_VERSION);
        foreach (['pdo_mysql', 'openssl', 'mbstring', 'gd', 'fileinfo', 'curl', 'zip', 'zlib', 'json', 'iconv'] as $ext) {
            $add('Extension ' . $ext, extension_loaded($ext), '', $ext === 'pdo_mysql' && DB::connection()->driver() !== 'mysql' ? 'warn' : 'error');
        }
        $add('Argon2id available', defined('PASSWORD_ARGON2ID'), defined('PASSWORD_ARGON2ID') ? 'argon2id' : 'bcrypt fallback', 'warn');
        try {
            DB::connection()->val('SELECT 1');
            $add('Database reachable', true, DB::connection()->driver());
        } catch (\Throwable $e) {
            $add('Database reachable', false);
        }
        try {
            Keyring::instance();
            $kp = Config::keyringPath();
            $add('Keyring loaded', true);
            $add('Keyring outside public web root', !str_starts_with(realpath($kp) ?: $kp, realpath(Config::publicPath()) ?: '/__none__'));
            $perm = @fileperms($kp);
            $add('Keyring file permissions (0600/0400)', $perm !== false && ($perm & 0077) === 0, $perm ? substr(sprintf('%o', $perm), -4) : '', 'warn');
        } catch (\Throwable) {
            $add('Keyring loaded', false);
        }
        $add('Environment', true, Config::env());
        $add('Debug disabled in production', !(Config::isProduction() && Env::bool('APP_DEBUG')));
        $add('HTTPS application URL', str_starts_with(Config::appUrl(), 'https://'), Config::appUrl());
        $add('Secure session cookies', Config::sessionSecure(), '', Config::isProduction() ? 'error' : 'warn');
        $add('Vault driver', Env::get('VAULT_DRIVER', 'google') === 'google' || !Config::isProduction(), Env::get('VAULT_DRIVER', 'google'));
        $add('Document driver', Env::get('DOCUMENT_DRIVER', 'google') === 'google' || !Config::isProduction(), Env::get('DOCUMENT_DRIVER', 'google'));
        $add('Mail driver', Env::get('MAIL_DRIVER', 'smtp') === 'smtp' || !Config::isProduction(), Env::get('MAIL_DRIVER', 'smtp'));
        $add('Google credentials configured', GoogleAuth::isConfigured() || Env::get('VAULT_DRIVER') === 'local', '', 'warn');
        $add('Web Push (VAPID) configured', WebPush::configured(), '', 'warn');
        $add('Malware scanner (ClamAV)', UploadGuard::malwareScanningAvailable(), 'If unavailable: strict allowlist + re-encoding + PDF active-content rejection apply', 'warn');
        foreach (['logs', 'cache', 'private', 'backups'] as $d) {
            $p = Config::storage($d);
            @mkdir($p, 0700, true);
            $add('Storage writable: ' . $d, is_writable($p));
        }
        $db = DB::connection();
        $pending = (int)$db->val("SELECT COUNT(*) FROM integration_outbox WHERE status = 'pending'");
        $failed = (int)$db->val("SELECT COUNT(*) FROM integration_outbox WHERE status = 'failed'");
        $add('Integration outbox backlog', $pending < 50, $pending . ' pending', 'warn');
        $add('Failed integration jobs', $failed === 0, $failed . ' failed', 'warn');
        $lastCron = $db->val('SELECT MAX(started_at) FROM job_runs');
        $add('Cron running (last 15 min)', $lastCron && strtotime($lastCron . ' UTC') > time() - 900, $lastCron ? kl($lastCron) : 'never', 'warn');
        $lastBackup = $db->val("SELECT MAX(created_at) FROM backups WHERE status = 'verified'");
        $add('Verified backup in last 26h', $lastBackup && strtotime($lastBackup . ' UTC') > time() - 26 * 3600, $lastBackup ? kl($lastBackup) : 'none', 'warn');
        $chain = AuditService::verifyChain();
        $add('Audit chain integrity', $chain['ok'], $chain['checked'] . ' records' . ($chain['broken_at'] ? ', broken at #' . $chain['broken_at'] : ''));
        if ($probeExternal) {
            try {
                $h = Vault::driver()->health();
                $add('Vault reachable', (bool)$h['ok'], $h['driver'] . (isset($h['error']) ? ': ' . $h['error'] : ''));
            } catch (\Throwable $e) {
                $add('Vault reachable', false, substr($e->getMessage(), 0, 100));
            }
            try {
                $h = DocumentStore::driver()->health();
                $add('Document store reachable', (bool)$h['ok'], $h['driver'] . (isset($h['error']) ? ': ' . $h['error'] : ''));
            } catch (\Throwable $e) {
                $add('Document store reachable', false, substr($e->getMessage(), 0, 100));
            }
        }
        return $checks;
    }
}
