<?php
declare(strict_types=1);

namespace App\Security;

use App\Core\DB;

/**
 * Fixed-window rate limiter backed by the database (works on shared hosting,
 * no Redis). Bucket keys are hashed so no raw IP/e-mail is stored.
 */
final class RateLimiter
{
    /** Returns true when the action is allowed (and records the hit). */
    public static function hit(string $scope, string $subject, int $max, int $windowSeconds): bool
    {
        $db = DB::connection();
        $bucket = hash('sha256', $scope . '|' . $subject);
        $now = time();
        return (bool)$db->tx(function (DB $db) use ($bucket, $now, $max, $windowSeconds) {
            $row = $db->lockOne('SELECT window_start, hits FROM rate_limits WHERE bucket = :b', ['b' => $bucket]);
            if (!$row) {
                try {
                    $db->insert('rate_limits', ['bucket' => $bucket, 'window_start' => $now, 'hits' => 1]);
                } catch (\PDOException $e) {
                    if (!DB::isUniqueViolation($e)) {
                        throw $e;
                    }
                    $db->run('UPDATE rate_limits SET hits = hits + 1 WHERE bucket = :b', ['b' => $bucket]);
                }
                return true;
            }
            if ($now - (int)$row['window_start'] >= $windowSeconds) {
                $db->update('rate_limits', ['window_start' => $now, 'hits' => 1], 'bucket = :b', ['b' => $bucket]);
                return true;
            }
            if ((int)$row['hits'] >= $max) {
                return false;
            }
            $db->run('UPDATE rate_limits SET hits = hits + 1 WHERE bucket = :b', ['b' => $bucket]);
            return true;
        });
    }

    public static function tooMany(string $scope, string $subject, int $max, int $windowSeconds): bool
    {
        $row = DB::connection()->one('SELECT window_start, hits FROM rate_limits WHERE bucket = :b', ['b' => hash('sha256', $scope . '|' . $subject)]);
        return $row && (time() - (int)$row['window_start'] < $windowSeconds) && (int)$row['hits'] >= $max;
    }

    public static function clear(string $scope, string $subject): void
    {
        DB::connection()->run('DELETE FROM rate_limits WHERE bucket = :b', ['b' => hash('sha256', $scope . '|' . $subject)]);
    }

    public static function purge(): void
    {
        DB::connection()->run('DELETE FROM rate_limits WHERE window_start < :t', ['t' => time() - 86400 * 2]);
    }
}
