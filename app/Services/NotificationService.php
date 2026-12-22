<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\DB;
use App\Core\I18n;
use App\Core\Logger;
use App\Integrations\Mailer;
use App\Integrations\Vault;
use App\Integrations\WebPush;

/**
 * In-app notifications + queued e-mail + content-free Web Push.
 * Dedupe keys prevent duplicates. Notification text never contains personal data.
 */
final class NotificationService
{
    public static function notify(int $userId, string $type, array $params = [], ?string $link = null, ?string $dedupe = null, bool $email = true): void
    {
        $db = DB::connection();
        $u = $db->one('SELECT id, locale, status FROM users WHERE id = :id', ['id' => $userId]);
        if (!$u || $u['status'] === 'disabled') {
            return;
        }
        $prev = I18n::locale();
        I18n::setLocale($u['locale'] ?: 'ms');
        $title = t('notif.' . $type . '.title', $params);
        $body = t('notif.' . $type . '.body', $params);
        I18n::setLocale($prev);
        $key = hash('sha256', $userId . '|' . $type . '|' . ($dedupe ?? bin2hex(random_bytes(8))));
        try {
            $db->insert('notifications', [
                'user_id' => $userId, 'ntype' => $type, 'title' => mb_substr($title, 0, 160), 'body' => mb_substr($body, 0, 500),
                'link' => $link, 'dedupe_key' => $key, 'created_at' => now_utc(),
            ]);
        } catch (\PDOException $e) {
            if (DB::isUniqueViolation($e)) {
                return; // already notified
            }
            throw $e;
        }
        if ($email) {
            self::queue('email', $userId, $type, ['title' => $title, 'body' => $body, 'link' => $link], $key);
        }
        if (SettingsService::moduleEnabled('push')) {
            self::queue('push', $userId, $type, [], $key . 'p');
        }
    }

    public static function notifyTeamCaptain(int $teamId, string $type, array $params = [], ?string $link = null, ?string $dedupe = null): void
    {
        $cap = DB::connection()->val('SELECT captain_user_id FROM teams WHERE id = :id', ['id' => $teamId]);
        if ($cap) {
            self::notify((int)$cap, $type, $params, $link, $dedupe);
        }
    }

    public static function notifyAdmins(string $type, array $params = [], ?string $link = null, ?string $dedupe = null): void
    {
        foreach (DB::connection()->all("SELECT id FROM users WHERE role IN ('admin','super_admin') AND status = 'active'") as $a) {
            self::notify((int)$a['id'], $type, $params, $link, $dedupe, false);
        }
    }

    private static function queue(string $channel, int $userId, string $template, array $payload, string $dedupe): void
    {
        try {
            DB::connection()->insert('delivery_queue', [
                'channel' => $channel, 'user_id' => $userId, 'template' => $template,
                'payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'dedupe_key' => hash('sha256', $channel . $dedupe),
                'status' => 'pending', 'next_attempt_at' => now_utc(), 'created_at' => now_utc(),
            ]);
        } catch (\PDOException $e) {
            if (!DB::isUniqueViolation($e)) {
                throw $e;
            }
        }
    }

    /** Immediate transactional e-mail (verification, reset, OTP). Failures are logged, not leaked. */
    public static function emailDirect(string $to, string $template, array $params): bool
    {
        $subject = t('mail.' . $template . '.subject', $params);
        $body = t('mail.' . $template . '.body', $params) . "\n\n— ASF ARENA\n" . Config::appUrl();
        try {
            Mailer::send($to, $subject, $body);
            return true;
        } catch (\Throwable $e) {
            Logger::error('Mail send failed', ['template' => $template, 'err' => $e->getMessage()]);
            return false;
        }
    }

    /** Cron worker. */
    public static function processQueue(int $limit = 50): array
    {
        $db = DB::connection();
        $rows = $db->all("SELECT * FROM delivery_queue WHERE status = 'pending' AND next_attempt_at <= :n ORDER BY id LIMIT " . (int)$limit, ['n' => now_utc()]);
        $sent = 0;
        $failed = 0;
        foreach ($rows as $r) {
            try {
                if ($r['channel'] === 'email') {
                    $u = $db->one('SELECT vault_ref FROM users WHERE id = :id', ['id' => $r['user_id']]);
                    $email = $u ? (Vault::get('account', $u['vault_ref'])['email'] ?? null) : null;
                    if ($email) {
                        $p = json_decode($r['payload_json'], true) ?: [];
                        $text = $p['body'] . ($p['link'] ? "\n\n" . Config::appUrl() . $p['link'] : '') . "\n\n— ASF ARENA";
                        Mailer::send($email, $p['title'], $text);
                    }
                } elseif ($r['channel'] === 'push' && WebPush::configured()) {
                    foreach ($db->all('SELECT id, endpoint FROM push_subscriptions WHERE user_id = :u', ['u' => $r['user_id']]) as $s) {
                        $status = WebPush::send($s['endpoint']);
                        if (in_array($status, [404, 410], true)) {
                            $db->run('DELETE FROM push_subscriptions WHERE id = :id', ['id' => $s['id']]);
                        }
                    }
                }
                $db->update('delivery_queue', ['status' => 'sent', 'sent_at' => now_utc(), 'payload_json' => '{}'], 'id = :id', ['id' => $r['id']]);
                $sent++;
            } catch (\Throwable $e) {
                $att = (int)$r['attempts'] + 1;
                $db->update('delivery_queue', [
                    'attempts' => $att, 'status' => $att >= 6 ? 'failed' : 'pending',
                    'next_attempt_at' => gmdate('Y-m-d H:i:s', time() + 60 * (2 ** min($att, 6))),
                    'last_error' => substr(Logger::scrub($e->getMessage()), 0, 250),
                ], 'id = :id', ['id' => $r['id']]);
                $failed++;
            }
        }
        return ['sent' => $sent, 'failed' => $failed];
    }

    public static function unreadCount(int $userId): int
    {
        return (int)DB::connection()->val('SELECT COUNT(*) FROM notifications WHERE user_id = :u AND read_at IS NULL', ['u' => $userId]);
    }

    /** Announcement fan-out to an audience. */
    public static function announce(int $announcementId): int
    {
        $db = DB::connection();
        $a = $db->one('SELECT * FROM announcements WHERE id = :id', ['id' => $announcementId]);
        if (!$a) {
            return 0;
        }
        $ids = array_filter(array_map('intval', explode(',', (string)$a['audience_ids'])));
        $users = match ($a['audience']) {
            'all_users' => $db->all("SELECT id FROM users WHERE status = 'active'"),
            'captains' => $db->all("SELECT id FROM users WHERE role = 'captain' AND status = 'active'"),
            'marshals' => $ids ? $db->all('SELECT id FROM users WHERE role = \'marshal\' AND status = \'active\' AND id IN (' . implode(',', $ids) . ')') : $db->all("SELECT id FROM users WHERE role = 'marshal' AND status = 'active'"),
            'category' => $ids ? $db->all('SELECT DISTINCT captain_user_id AS id FROM teams WHERE captain_user_id IS NOT NULL AND category_id IN (' . implode(',', $ids) . ") AND status = 'approved'") : [],
            'teams' => $ids ? $db->all('SELECT DISTINCT captain_user_id AS id FROM teams WHERE captain_user_id IS NOT NULL AND id IN (' . implode(',', $ids) . ')') : [],
            default => [],
        };
        $n = 0;
        foreach ($users as $u) {
            if (!$u['id']) {
                continue;
            }
            self::notify((int)$u['id'], 'announcement', ['title' => locale() === 'en' ? $a['title_en'] : $a['title_ms']], '/announcements', 'ann' . $announcementId);
            $n++;
        }
        return $n;
    }
}
