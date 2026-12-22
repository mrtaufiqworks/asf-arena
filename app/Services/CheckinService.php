<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;
use App\Helpers\MyKad;
use App\Helpers\Net;
use App\Security\Crypto;
use App\Security\RateLimiter;

/**
 * ASF daily check-in: Admin/Marshal opens a session and displays a QR that
 * rotates every N seconds (HMAC of session secret + time slot, verified
 * server-side). A valid scan creates a separate single-use, 60-second scan
 * session bound to the device; the player shares location (≤ radius) and
 * enters their MyKad. One check-in per player per day and per device per day.
 * Not tamper-proof: physical Marshal verification remains a control.
 */
final class CheckinService
{
    public static function open(int $venueId, string $closesAtUtc): int
    {
        $u = AuthService::require();
        $edition = EditionService::requireActive();
        $db = DB::connection();
        $venue = $db->one('SELECT * FROM venues WHERE id = :id AND edition_id = :e', ['id' => $venueId, 'e' => $edition['id']]) ?? throw new HttpException(404);
        if ($venue['lat'] === null || $venue['lng'] === null) {
            throw new RuleException('checkin.venue_no_location');
        }
        if ($closesAtUtc <= now_utc()) {
            throw new RuleException('val.datetime', [], 422);
        }
        $id = $db->insert('checkin_sessions', [
            'public_id' => ulid(), 'edition_id' => $edition['id'], 'venue_id' => $venueId, 'checkin_day' => kl_today(),
            'secret_enc' => Crypto::encrypt(base64_encode(random_bytes(32)), 'checkin:' . $venueId), 'status' => 'open',
            'opened_by' => $u['id'], 'opened_at' => now_utc(), 'closes_at' => $closesAtUtc,
        ]);
        AuditService::log('checkin.session_opened', 'checkin_session', $id, ['edition_id' => (int)$edition['id']]);
        return $id;
    }

    public static function close(int $sessionId): void
    {
        DB::connection()->update('checkin_sessions', ['status' => 'closed', 'closed_at' => now_utc()], "id = :id AND status = 'open'", ['id' => $sessionId]);
        AuditService::log('checkin.session_closed', 'checkin_session', $sessionId);
    }

    public static function session(int $id): array
    {
        return DB::connection()->one('SELECT * FROM checkin_sessions WHERE id = :id', ['id' => $id]) ?? throw new HttpException(404);
    }

    private static function rotate(array $session): int
    {
        return (int)RulesService::for((int)$session['edition_id'])['qr_rotate_seconds'];
    }

    private static function sign(array $session, int $slot): string
    {
        $secret = base64_decode(Crypto::decrypt($session['secret_enc'], 'checkin:' . $session['venue_id']));
        return substr(hash_hmac('sha256', $session['public_id'] . '|' . $slot . '|' . $session['checkin_day'], $secret), 0, 24);
    }

    /** Current QR token for authorised display; server controls rotation. */
    public static function currentToken(array $session, ?int $now = null): array
    {
        if (!self::isOpen($session)) {
            throw new RuleException('checkin.session_closed');
        }
        $now ??= time();
        $rot = self::rotate($session);
        $slot = intdiv($now, $rot);
        return ['token' => $session['public_id'] . '-' . $slot . '-' . self::sign($session, $slot), 'expires_in' => $rot - ($now % $rot), 'rotate' => $rot];
    }

    public static function isOpen(array $s): bool
    {
        return $s['status'] === 'open' && $s['closes_at'] > now_utc() && $s['checkin_day'] === kl_today();
    }

    /**
     * Validate a scanned QR token and open a scan session. Returns the raw scan token
     * (kept in the player's server session) and its deadline.
     */
    public static function scan(string $qrToken, string $deviceId, string $ip, ?int $now = null): array
    {
        if (!RateLimiter::hit('checkin_scan', $ip, 120, 600)) {
            throw new RuleException('auth.throttled', [], 429);
        }
        $now ??= time();
        if (!preg_match('/^([0-9A-HJKMNP-TV-Z]{26})-(\d{1,12})-([a-f0-9]{24})$/', $qrToken, $m)) {
            throw new RuleException('checkin.qr_invalid', [], 410);
        }
        $db = DB::connection();
        $session = $db->one('SELECT * FROM checkin_sessions WHERE public_id = :p', ['p' => $m[1]]);
        if (!$session || !self::isOpen($session)) {
            throw new RuleException('checkin.qr_invalid', [], 410);
        }
        $slot = (int)$m[2];
        $current = intdiv($now, self::rotate($session));
        // Accept the current slot and the immediately previous one (scan at rotation boundary).
        if ($slot > $current || $slot < $current - 1 || !hash_equals(self::sign($session, $slot), $m[3])) {
            throw new RuleException('checkin.qr_invalid', [], 410);
        }
        $entrySeconds = (int)RulesService::for((int)$session['edition_id'])['checkin_entry_seconds'];
        $scanToken = random_token(32);
        $db->insert('checkin_scans', [
            'session_id' => $session['id'], 'scan_token_hash' => Crypto::tokenHash($scanToken), 'qr_slot' => $slot,
            'device_hash' => self::deviceHash($deviceId), 'created_at' => gmdate('Y-m-d H:i:s', $now),
            'location_deadline' => gmdate('Y-m-d H:i:s', $now + $entrySeconds), 'entry_deadline' => gmdate('Y-m-d H:i:s', $now + $entrySeconds),
        ]);
        return ['scan_token' => $scanToken, 'deadline' => $now + $entrySeconds, 'seconds' => $entrySeconds];
    }

    public static function deviceHash(string $deviceId): string
    {
        return hash_hmac('sha256', 'device|' . $deviceId, \App\Security\Keyring::instance()->key('device'));
    }

    private static function scanRow(string $scanToken): array
    {
        $row = DB::connection()->one('SELECT s.*, c.venue_id, c.edition_id, c.checkin_day, c.status AS session_status, c.closes_at, c.public_id AS session_pid FROM checkin_scans s JOIN checkin_sessions c ON c.id = s.session_id WHERE s.scan_token_hash = :h', ['h' => Crypto::tokenHash($scanToken)]);
        if (!$row || $row['used_at'] !== null) {
            throw new RuleException('checkin.scan_expired', [], 410);
        }
        return $row;
    }

    public static function locate(string $scanToken, float $lat, float $lng, float $accuracy, string $deviceId): array
    {
        $row = self::scanRow($scanToken);
        if ($row['location_deadline'] < now_utc()) {
            throw new RuleException('checkin.scan_expired', [], 410);
        }
        if (!hash_equals($row['device_hash'], self::deviceHash($deviceId))) {
            throw new RuleException('checkin.scan_expired', [], 410);
        }
        $venue = DB::connection()->one('SELECT * FROM venues WHERE id = :id', ['id' => $row['venue_id']]);
        $radius = (int)($venue['checkin_radius_m'] ?: RulesService::for((int)$row['edition_id'])['checkin_radius_m']);
        $dist = Net::distanceMetres($lat, $lng, (float)$venue['lat'], (float)$venue['lng']);
        $ok = $accuracy <= 500 && $dist <= $radius;
        DB::connection()->update('checkin_scans', ['location_ok' => $ok ? 1 : 0, 'distance_m' => (int)round($dist)], 'id = :id', ['id' => $row['id']]);
        if (!$ok) {
            throw new RuleException($accuracy > 500 ? 'checkin.location_imprecise' : 'checkin.outside_radius', ['m' => $radius], 403);
        }
        return ['ok' => true];
    }

    /** Final step: MyKad entry within the deadline. Generic failures prevent identity probing. */
    public static function submit(string $scanToken, string $mykadInput, string $deviceId, string $ip): array
    {
        if (!RateLimiter::hit('checkin_submit', $ip . '|' . self::deviceHash($deviceId), 12, 600)) {
            throw new RuleException('auth.throttled', [], 429);
        }
        $db = DB::connection();
        // Step 1 (committed on its own): consume the single-use scan session (replay protection).
        $row = $db->tx(function (DB $db) use ($scanToken, $deviceId) {
            $row = $db->lockOne('SELECT s.*, c.edition_id, c.checkin_day, c.status AS session_status, c.closes_at FROM checkin_scans s JOIN checkin_sessions c ON c.id = s.session_id WHERE s.scan_token_hash = :h', ['h' => Crypto::tokenHash($scanToken)]);
            if (!$row || $row['used_at'] !== null || $row['entry_deadline'] < now_utc() || $row['session_status'] !== 'open' || $row['closes_at'] < now_utc()) {
                throw new RuleException('checkin.scan_expired', [], 410);
            }
            if (!hash_equals($row['device_hash'], self::deviceHash($deviceId)) || !(int)$row['location_ok']) {
                throw new RuleException('checkin.location_required', [], 403);
            }
            $db->update('checkin_scans', ['used_at' => now_utc()], 'id = :id AND used_at IS NULL', ['id' => $row['id']]);
            return $row;
        });
        $fail = function (string $why) use ($db, $row) {
            $db->update('checkin_scans', ['outcome' => $why], 'id = :id', ['id' => $row['id']]);
            AuditService::log('checkin.self_failed', 'checkin_scan', $row['id'], ['edition_id' => (int)$row['edition_id'], 'outcome' => 'failure', 'reason' => $why]);
            return new RuleException('checkin.failed_generic', [], 422);
        };
        // Step 2: identity & attendance.
        return (function () use ($db, $row, $mykadInput, $fail) {
            $canon = MyKad::normalize($mykadInput);
            if ($canon === null) {
                throw $fail('format');
            }
            $identity = $db->one('SELECT id FROM identities WHERE mykad_fp = :fp', ['fp' => Crypto::mykadFingerprint($canon)]);
            if (!$identity) {
                throw $fail('unknown');
            }
            $reg = $db->one("SELECT p.*, t.squad_status FROM player_registrations p JOIN teams t ON t.id = p.team_id WHERE p.identity_id = :i AND p.edition_id = :e AND p.status = 'approved' AND t.status = 'approved'", ['i' => $identity['id'], 'e' => $row['edition_id']]);
            if (!$reg || !in_array($reg['squad_status'], ['locked', 'approved'], true)) {
                throw $fail('not_in_approved_squad');
            }
            $day = $row['checkin_day'];
            if ($db->val('SELECT 1 FROM attendance WHERE checkin_day = :d AND registration_id = :r', ['d' => $day, 'r' => $reg['id']])) {
                $db->update('checkin_scans', ['outcome' => 'already'], 'id = :id', ['id' => $row['id']]);
                return ['status' => 'already'];
            }
            if ($db->val('SELECT 1 FROM attendance WHERE checkin_day = :d AND device_key = :k', ['d' => $day, 'k' => $row['device_hash']])) {
                throw $fail('device_used');
            }
            try {
                $db->insert('attendance', [
                    'edition_id' => $row['edition_id'], 'checkin_day' => $day, 'registration_id' => $reg['id'], 'team_id' => $reg['team_id'],
                    'method' => 'self', 'session_id' => $row['session_id'], 'device_key' => $row['device_hash'], 'created_at' => now_utc(),
                ]);
            } catch (\PDOException $e) {
                if (DB::isUniqueViolation($e)) {
                    throw $fail('duplicate');
                }
                throw $e;
            }
            $db->update('checkin_scans', ['outcome' => 'success'], 'id = :id', ['id' => $row['id']]);
            AuditService::log('checkin.self', 'player_registration', $reg['public_id'], ['edition_id' => (int)$row['edition_id']]);
            return ['status' => 'ok'];
        })();
    }

    public static function manual(int $regId, string $reason): void
    {
        $u = AuthService::require();
        $edition = EditionService::requireActive();
        $db = DB::connection();
        $reg = $db->one("SELECT p.*, t.squad_status, t.status AS team_status FROM player_registrations p JOIN teams t ON t.id = p.team_id WHERE p.id = :id AND p.edition_id = :e", ['id' => $regId, 'e' => $edition['id']]) ?? throw new HttpException(404);
        if ($reg['status'] !== 'approved' || $reg['team_status'] !== 'approved' || !in_array($reg['squad_status'], ['locked', 'approved'], true)) {
            throw new RuleException('checkin.not_in_squad');
        }
        try {
            $db->insert('attendance', [
                'edition_id' => $edition['id'], 'checkin_day' => kl_today(), 'registration_id' => $regId, 'team_id' => $reg['team_id'],
                'method' => 'manual', 'recorded_by' => $u['id'], 'reason' => $reason, 'created_at' => now_utc(),
            ]);
        } catch (\PDOException $e) {
            if (DB::isUniqueViolation($e)) {
                throw new RuleException('checkin.already', [], 409);
            }
            throw $e;
        }
        AuditService::log('checkin.manual', 'player_registration', $reg['public_id'], ['edition_id' => (int)$edition['id'], 'reason' => $reason]);
    }

    public static function checkedIn(int $regId, string $day): ?array
    {
        return DB::connection()->one('SELECT * FROM attendance WHERE registration_id = :r AND checkin_day = :d', ['r' => $regId, 'd' => $day]);
    }

    public static function teamStatus(int $teamId, string $day): array
    {
        return DB::connection()->all("SELECT p.id, p.public_id, p.jersey_home, p.jersey_away, p.designation, i.full_name, a.created_at AS checked_at, a.method FROM player_registrations p JOIN identities i ON i.id = p.identity_id LEFT JOIN attendance a ON a.registration_id = p.id AND a.checkin_day = :d WHERE p.team_id = :t AND p.status = 'approved' ORDER BY p.jersey_home", ['t' => $teamId, 'd' => $day]);
    }
}
