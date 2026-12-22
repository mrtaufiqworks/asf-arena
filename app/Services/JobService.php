<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\DB;
use App\Core\Logger;
use App\Security\RateLimiter;

/** cPanel Cron entry point (scripts/cron.php). Non-overlapping via flock. */
final class JobService
{
    public const JOBS = ['outbox', 'delivery', 'reminders', 'retention', 'backup', 'cleanup', 'overdue'];

    public static function run(array $jobs): array
    {
        $lock = fopen(Config::storage('cache/cron.lock'), 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            return ['skipped' => 'locked'];
        }
        $out = [];
        try {
            foreach ($jobs as $job) {
                if (!in_array($job, self::JOBS, true)) {
                    continue;
                }
                $db = DB::connection();
                $id = $db->insert('job_runs', ['job' => $job, 'started_at' => now_utc(), 'status' => 'running']);
                try {
                    $res = match ($job) {
                        'outbox' => OutboxService::processDue(),
                        'delivery' => NotificationService::processQueue(),
                        'reminders' => self::reminders(),
                        'retention' => RetentionService::run(),
                        'backup' => self::backupIfDue(),
                        'cleanup' => self::cleanup(),
                        'overdue' => self::overdue(),
                    };
                    $db->update('job_runs', ['finished_at' => now_utc(), 'status' => 'ok', 'note' => mb_substr(json_encode($res), 0, 500)], 'id = :id', ['id' => $id]);
                    $out[$job] = $res;
                } catch (\Throwable $e) {
                    Logger::error('Job failed', ['job' => $job, 'err' => $e->getMessage()]);
                    $db->update('job_runs', ['finished_at' => now_utc(), 'status' => 'failed', 'note' => mb_substr(Logger::scrub($e->getMessage()), 0, 500)], 'id = :id', ['id' => $id]);
                    $out[$job] = 'failed';
                }
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return $out;
    }

    private static function backupIfDue(): array
    {
        $last = DB::connection()->val("SELECT MAX(created_at) FROM backups WHERE status IN ('verified','created')");
        if ($last && strtotime($last . ' UTC') > time() - 20 * 3600) {
            return ['skipped' => 'recent'];
        }
        $r = BackupService::create();
        BackupService::prune();
        return ['file' => $r['file'], 'ok' => $r['ok']];
    }

    private static function cleanup(): array
    {
        $db = DB::connection();
        $s = $db->run('DELETE FROM sessions WHERE last_activity < :t', ['t' => time() - Config::sessionAbsolute()])->rowCount();
        RateLimiter::purge();
        $db->run("DELETE FROM job_runs WHERE started_at < :t", ['t' => gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
        $db->run("UPDATE checkin_sessions SET status = 'closed', closed_at = :n WHERE status = 'open' AND closes_at < :n", ['n' => now_utc()]);
        return ['sessions' => $s];
    }

    /** Payment deadlines, registration windows closing, upcoming matches. Deduplicated per day. */
    private static function reminders(): array
    {
        $db = DB::connection();
        $e = EditionService::active();
        if (!$e) {
            return ['skipped' => 'no active edition'];
        }
        $day = kl_today();
        $n = 0;
        foreach ($db->all("SELECT * FROM teams WHERE edition_id = :e AND status IN ('submitted','approved') AND balance_deadline IS NOT NULL AND balance_deadline <= :soon", ['e' => $e['id'], 'soon' => gmdate('Y-m-d H:i:s', time() + 3 * 86400)]) as $t) {
            if (PaymentService::summary($t)['outstanding'] > 0) {
                NotificationService::notifyTeamCaptain((int)$t['id'], 'balance_reminder', ['date' => kl($t['balance_deadline'], 'd M Y')], '/captain/payments', 'bal' . $t['id'] . $day);
                $n++;
            }
        }
        foreach (EditionService::WINDOWS as $w) {
            $win = EditionService::window((int)$e['id'], $w);
            if ($win && $win['ends_at'] > now_utc() && $win['ends_at'] <= gmdate('Y-m-d H:i:s', time() + 86400)) {
                foreach ($db->all("SELECT captain_user_id FROM teams WHERE edition_id = :e AND status IN ('submitted','approved') AND captain_user_id IS NOT NULL", ['e' => $e['id']]) as $c) {
                    NotificationService::notify((int)$c['captain_user_id'], 'window_closing', ['window' => t('window.' . $w), 'date' => kl($win['ends_at'])], '/captain', 'win' . $w . $win['ends_at']);
                    $n++;
                }
            }
        }
        foreach ($db->all("SELECT * FROM matches WHERE edition_id = :e AND status IN ('scheduled','preparation') AND scheduled_at BETWEEN :a AND :b", ['e' => $e['id'], 'a' => now_utc(), 'b' => gmdate('Y-m-d H:i:s', time() + 7200)]) as $m) {
            foreach (array_filter([$m['home_team_id'], $m['away_team_id']]) as $tid) {
                NotificationService::notifyTeamCaptain((int)$tid, 'match_upcoming', ['no' => (string)$m['match_no'], 'time' => kl($m['scheduled_at'], 'H:i')], '/captain/matches', 'up' . $m['id'] . $m['scheduled_at']);
                $n++;
            }
        }
        return ['sent' => $n];
    }

    /** Flag teams past their balance deadline (Admin decides on cancellation). */
    private static function overdue(): array
    {
        $db = DB::connection();
        $n = 0;
        foreach ($db->all("SELECT * FROM teams WHERE status IN ('submitted','approved') AND balance_deadline IS NOT NULL AND balance_deadline < :n", ['n' => now_utc()]) as $t) {
            if (PaymentService::summary($t)['outstanding'] > 0) {
                NotificationService::notifyAdmins('team_overdue', ['team' => $t['name']], '/admin/teams/' . $t['id'], 'od' . $t['id'] . kl_today());
                $n++;
            }
        }
        return ['overdue' => $n];
    }
}
