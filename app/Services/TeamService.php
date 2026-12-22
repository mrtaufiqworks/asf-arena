<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;
use App\Integrations\Vault;

/**
 * Team registration with payment-first submission, slot capacity enforced at
 * approval under a category row lock (no oversubscription), waiting list,
 * one team per school per category and one team per Captain per edition.
 */
final class TeamService
{
    public const ACTIVE = ['submitted', 'approved', 'waitlisted'];

    /**
     * @param array $d validated: category_id, school_id, name, home_colour, away_colour, manager_name, manager_phone,
     *                 pay_kind, pay_method, pay_reference, idem, captain_jersey_home, captain_jersey_away, captain_spm_year
     */
    public static function register(array $d, array $logo, array $evidence, array $captain, string $via = 'captain', ?int $actorId = null): int
    {
        $db = DB::connection();
        $category = EditionService::category((int)$d['category_id']);
        $edition = EditionService::find((int)$category['edition_id']);
        if ($edition['status'] !== 'active') {
            throw new RuleException('edition.none_active');
        }
        if ($via === 'captain') {
            EditionService::requireWindow((int)$edition['id'], 'team');
        }
        if (!SchoolService::hostEligible((int)$d['school_id'])) {
            throw new RuleException('team.school_not_eligible', [], 422);
        }
        $identity = $db->one('SELECT * FROM identities WHERE id = :id', ['id' => $captain['identity_id']]) ?? throw new RuleException('team.captain_identity_missing');
        if ((int)$identity['birth_year'] !== (int)$category['birth_year']) {
            throw new RuleException('team.captain_wrong_year', ['year' => $category['birth_year']], 422);
        }
        if (IdentityService::isBlacklisted((int)$identity['id'])) {
            throw new RuleException('team.captain_blacklisted', [], 403);
        }
        $rules = RulesService::for((int)$edition['id'], (int)$category['id']);
        $payKind = $d['pay_kind'];
        $amount = $payKind === 'full' ? (int)$rules['fee_sen'] : (int)$rules['deposit_sen'];

        $teamId = $db->tx(function (DB $db) use ($d, $category, $edition, $identity, $captain, $logo, $evidence, $rules, $payKind, $amount, $via, $actorId) {
            // Serialise registrations for this category (capacity & duplicates).
            $db->lockOne('SELECT id FROM categories WHERE id = :id', ['id' => $category['id']]);
            if ($db->val('SELECT 1 FROM teams WHERE category_id = :c AND school_key = :s', ['c' => $category['id'], 's' => $d['school_id']])) {
                throw new RuleException('team.school_already_registered', [], 409);
            }
            if ($db->val('SELECT 1 FROM teams WHERE edition_id = :e AND captain_key = :u', ['e' => $edition['id'], 'u' => $captain['id']])) {
                throw new RuleException('team.captain_has_team', [], 409);
            }
            if ($db->val("SELECT 1 FROM player_registrations WHERE edition_id = :e AND identity_key = :i", ['e' => $edition['id'], 'i' => $identity['id']])) {
                throw new RuleException('player.already_registered_edition', [], 409);
            }
            $approved = (int)$db->val("SELECT COUNT(*) FROM teams WHERE category_id = :c AND status = 'approved'", ['c' => $category['id']]);
            $status = $approved >= (int)$category['max_teams'] ? 'waitlisted' : 'submitted';
            $seq = (int)$db->val('SELECT COALESCE(MAX(registration_seq),0) FROM teams WHERE category_id = :c', ['c' => $category['id']]) + 1;
            $mgrRef = Vault::newRef();
            $logoPath = DocumentService::publishImage('logos', $logo);
            $teamId = $db->insert('teams', [
                'public_id' => ulid(), 'edition_id' => $edition['id'], 'category_id' => $category['id'], 'school_id' => $d['school_id'],
                'name' => mb_strtoupper($d['name']), 'logo_path' => $logoPath, 'home_colour' => $d['home_colour'], 'away_colour' => $d['away_colour'],
                'manager_name' => mb_strtoupper($d['manager_name']), 'manager_vault_ref' => $mgrRef, 'captain_user_id' => $captain['id'],
                'status' => $status, 'registration_seq' => $seq, 'school_key' => $d['school_id'], 'captain_key' => $captain['id'],
                'fee_snapshot_sen' => (int)$rules['fee_sen'], 'deposit_snapshot_sen' => (int)$rules['deposit_sen'],
                'balance_deadline' => $d['balance_deadline'] ?? null, 'submitted_at' => now_utc(), 'created_via' => $via,
                'created_at' => now_utc(), 'updated_at' => now_utc(),
            ]);
            OutboxService::vaultPut($db, 'team', $mgrRef, ['manager_phone' => $d['manager_phone']]);
            if ($evidence) {
                PaymentService::submit($db, $teamId, $payKind, $amount, $d['pay_method'], $d['pay_reference'] ?? null, $evidence, (int)($actorId ?? $captain['id']), (string)$d['idem']);
            }
            // Captain's own player registration (auto-linked to existing identity).
            PlayerService::createCaptainRegistration($db, $teamId, $identity, $captain, $d);
            AuditService::log('team.registered', 'team', $teamId, ['edition_id' => (int)$edition['id'], 'after' => ['name' => $d['name'], 'school_id' => $d['school_id'], 'status' => $status, 'via' => $via]]);
            return $teamId;
        });
        OutboxService::flushPending();
        NotificationService::notifyAdmins('team_submitted', ['team' => mb_strtoupper($d['name'])], '/admin/teams', 'team' . $teamId);
        return $teamId;
    }

    /** Approve with capacity check under lock; requires a verified deposit or full payment. */
    public static function approve(int $teamId): string
    {
        $admin = AuthService::require();
        $db = DB::connection();
        $result = $db->tx(function (DB $db) use ($teamId, $admin) {
            $team = $db->lockOne('SELECT * FROM teams WHERE id = :id', ['id' => $teamId]) ?? throw new HttpException(404);
            if (!in_array($team['status'], ['submitted', 'waitlisted'], true)) {
                throw new RuleException('team.not_pending');
            }
            $cat = $db->lockOne('SELECT * FROM categories WHERE id = :id', ['id' => $team['category_id']]);
            if (PaymentService::approvedPaid($teamId) < (int)$team['deposit_snapshot_sen']) {
                throw new RuleException('team.deposit_unverified');
            }
            $approved = (int)$db->val("SELECT COUNT(*) FROM teams WHERE category_id = :c AND status = 'approved'", ['c' => $cat['id']]);
            if ($approved >= (int)$cat['max_teams']) {
                $db->update('teams', ['status' => 'waitlisted', 'updated_at' => now_utc()], 'id = :id', ['id' => $teamId]);
                return 'waitlisted';
            }
            // Consistent, auditable ordering: earlier verified submissions first.
            $ahead = (int)$db->val("SELECT COUNT(*) FROM teams t WHERE t.category_id = :c AND t.status = 'waitlisted' AND t.registration_seq < :s AND (SELECT COALESCE(SUM(amount_sen),0) FROM payment_submissions p WHERE p.team_id = t.id AND p.status = 'approved' AND p.kind IN ('deposit','full','balance')) >= t.deposit_snapshot_sen", ['c' => $cat['id'], 's' => $team['registration_seq']]);
            if ($team['status'] === 'waitlisted' && $ahead > 0 && ($approved + $ahead) >= (int)$cat['max_teams']) {
                throw new RuleException('team.waitlist_order');
            }
            $db->update('teams', ['status' => 'approved', 'approved_at' => now_utc(), 'approved_by' => $admin['id'], 'updated_at' => now_utc(), 'version' => (int)$team['version'] + 1], 'id = :id', ['id' => $teamId]);
            PaymentService::chargeFee($db, $team, (int)$admin['id']);
            return 'approved';
        });
        $team = self::find($teamId);
        AuditService::log('team.' . $result, 'team', $team['public_id'], ['edition_id' => (int)$team['edition_id']]);
        if ($result === 'approved') {
            NotificationService::notifyTeamCaptain($teamId, 'team_approved', ['team' => $team['name']], '/captain', 'teamok' . $teamId);
            EligibilityService::onSchoolParticipating((int)$team['category_id'], (int)$team['school_id']);
        } else {
            NotificationService::notifyTeamCaptain($teamId, 'team_waitlisted', ['team' => $team['name']], '/captain', 'teamwl' . $teamId);
        }
        return $result;
    }

    public static function reject(int $teamId, string $reason): void
    {
        $db = DB::connection();
        $team = self::find($teamId);
        if (!in_array($team['status'], ['submitted', 'waitlisted'], true)) {
            throw new RuleException('team.not_pending');
        }
        $db->tx(function (DB $db) use ($teamId, $reason) {
            $db->update('teams', ['status' => 'rejected', 'school_key' => null, 'captain_key' => null, 'status_reason' => $reason, 'updated_at' => now_utc()], 'id = :id', ['id' => $teamId]);
            PlayerService::releaseTeamRegistrations($db, $teamId, 'removed');
        });
        AuditService::log('team.rejected', 'team', $team['public_id'], ['edition_id' => (int)$team['edition_id'], 'reason' => $reason]);
        NotificationService::notifyTeamCaptain($teamId, 'team_rejected', ['reason' => $reason], '/captain', 'teamrej' . $teamId);
    }

    /**
     * Withdrawal / cancellation. Payments already made are forfeited (no refund) per ASF rules.
     * $type: withdrawn | cancelled | disqualified
     */
    public static function terminate(int $teamId, string $type, string $reason): void
    {
        if (!in_array($type, ['withdrawn', 'cancelled', 'disqualified'], true)) {
            throw new HttpException(400);
        }
        $admin = AuthService::require();
        $db = DB::connection();
        $team = self::find($teamId);
        if (!in_array($team['status'], self::ACTIVE, true)) {
            throw new RuleException('team.not_active');
        }
        $db->tx(function (DB $db) use ($team, $type, $reason, $admin) {
            $db->update('teams', ['status' => $type, 'school_key' => null, 'captain_key' => null, 'status_reason' => $reason, 'updated_at' => now_utc()], 'id = :id', ['id' => $team['id']]);
            if ($type === 'disqualified') {
                $db->insert('sanctions', ['edition_id' => $team['edition_id'], 'target_type' => 'team', 'target_id' => $team['id'], 'stype' => 'disqualify', 'reason' => $reason, 'created_by' => $admin['id'], 'created_at' => now_utc()]);
            } else {
                // Keep player records for history; they no longer hold the edition slot.
                PlayerService::releaseTeamRegistrations($db, (int)$team['id'], 'withdrawn');
            }
        });
        AuditService::log('team.' . $type, 'team', $team['public_id'], ['edition_id' => (int)$team['edition_id'], 'reason' => $reason, 'after' => ['forfeited_sen' => PaymentService::approvedPaid((int)$team['id'])]]);
        NotificationService::notifyTeamCaptain((int)$team['id'], 'team_' . $type, ['reason' => $reason], '/captain', 'term' . $team['id']);
        NotificationService::notifyAdmins('waitlist_slot', ['category' => (string)$team['category_id']], '/admin/teams?status=waitlisted', 'slot' . $team['id']);
    }

    public static function find(int $id): array
    {
        return DB::connection()->one('SELECT * FROM teams WHERE id = :id', ['id' => $id]) ?? throw new HttpException(404);
    }

    public static function byPublicId(string $pid): array
    {
        return DB::connection()->one('SELECT * FROM teams WHERE public_id = :p', ['p' => $pid]) ?? throw new HttpException(404);
    }

    /** The current Captain's team in the active edition (or a given edition). */
    public static function forCaptain(int $userId, ?int $editionId = null): ?array
    {
        $editionId ??= (int)(EditionService::active()['id'] ?? 0);
        return DB::connection()->one("SELECT * FROM teams WHERE captain_user_id = :u AND edition_id = :e AND status NOT IN ('rejected') ORDER BY id DESC LIMIT 1", ['u' => $userId, 'e' => $editionId]);
    }

    public static function slots(array $category): array
    {
        $db = DB::connection();
        $approved = (int)$db->val("SELECT COUNT(*) FROM teams WHERE category_id = :c AND status = 'approved'", ['c' => $category['id']]);
        $pending = (int)$db->val("SELECT COUNT(*) FROM teams WHERE category_id = :c AND status = 'submitted'", ['c' => $category['id']]);
        $wait = (int)$db->val("SELECT COUNT(*) FROM teams WHERE category_id = :c AND status = 'waitlisted'", ['c' => $category['id']]);
        return ['max' => (int)$category['max_teams'], 'approved' => $approved, 'pending' => $pending, 'waitlisted' => $wait, 'remaining' => max(0, (int)$category['max_teams'] - $approved)];
    }

    /** Admin edit of non-locked fields; name/logo cannot change after approval except by Admin with reason. */
    public static function update(int $teamId, array $data, string $reason): void
    {
        $team = self::find($teamId);
        $allowed = ['home_colour', 'away_colour', 'manager_name', 'name', 'balance_deadline'];
        $upd = array_intersect_key($data, array_flip($allowed));
        if (isset($upd['name'])) {
            $upd['name'] = mb_strtoupper($upd['name']);
        }
        if (isset($upd['manager_name'])) {
            $upd['manager_name'] = mb_strtoupper($upd['manager_name']);
        }
        $upd['updated_at'] = now_utc();
        $upd['version'] = (int)$team['version'] + 1;
        $n = DB::connection()->update('teams', $upd, 'id = :id AND version = :v', ['id' => $teamId, 'v' => $team['version']]);
        if ($n === 0) {
            throw new RuleException('err.stale', [], 409);
        }
        AuditService::log('team.updated', 'team', $team['public_id'], ['edition_id' => (int)$team['edition_id'], 'reason' => $reason, 'before' => array_intersect_key($team, $upd), 'after' => $upd]);
    }

    public static function setManagerPhone(int $teamId, string $phone): void
    {
        $team = self::find($teamId);
        $db = DB::connection();
        $db->tx(fn(DB $db) => OutboxService::vaultPut($db, 'team', $team['manager_vault_ref'], ['manager_phone' => $phone]));
        OutboxService::flushPending();
    }

    public static function reopenWindow(int $teamId, string $wtype, string $untilUtc, string $reason): void
    {
        if (!in_array($wtype, EditionService::WINDOWS, true)) {
            throw new HttpException(400);
        }
        $admin = AuthService::require();
        $team = self::find($teamId);
        DB::connection()->insert('team_window_overrides', ['team_id' => $teamId, 'wtype' => $wtype, 'open_until' => $untilUtc, 'reason' => $reason, 'created_by' => $admin['id'], 'created_at' => now_utc()]);
        if ($wtype === 'player' || $wtype === 'amendment') {
            DB::connection()->update('teams', ['squad_status' => 'open', 'updated_at' => now_utc()], "id = :id AND squad_status IN ('captain_confirmed','approved','locked')", ['id' => $teamId]);
        }
        AuditService::log('team.window_reopened', 'team', $team['public_id'], ['edition_id' => (int)$team['edition_id'], 'reason' => $reason, 'after' => ['window' => $wtype, 'until' => $untilUtc]]);
        NotificationService::notifyTeamCaptain($teamId, 'window_reopened', ['window' => t('window.' . $wtype)], '/captain/squad', 'reopen' . $teamId . $wtype . $untilUtc);
    }

    public static function requestCaptainChange(int $teamId, string $newEmail, string $reason): void
    {
        $u = AuthService::require();
        $db = DB::connection();
        $new = $db->one("SELECT * FROM users WHERE email_lookup = :l AND role = 'captain' AND status = 'active'", ['l' => \App\Security\Crypto::emailLookup($newEmail)]);
        // Generic outcome either way to avoid account enumeration.
        if ($new) {
            $db->insert('captain_change_requests', ['team_id' => $teamId, 'new_user_id' => $new['id'], 'reason' => $reason, 'status' => 'pending', 'requested_by' => $u['id'], 'created_at' => now_utc()]);
            NotificationService::notifyAdmins('captain_change', [], '/admin/teams', 'ccr' . $teamId . $new['id']);
        }
        AuditService::log('team.captain_change_requested', 'team', $teamId, ['reason' => $reason]);
    }

    /** Admin approves a Captain change; the new Captain must be an approved Alumni player of the team. */
    public static function decideCaptainChange(int $requestId, bool $approve, string $note): void
    {
        $admin = AuthService::require();
        $db = DB::connection();
        $req = $db->one('SELECT * FROM captain_change_requests WHERE id = :id', ['id' => $requestId]) ?? throw new HttpException(404);
        if ($req['status'] !== 'pending') {
            throw new RuleException('account.not_pending');
        }
        if ($approve) {
            $db->tx(function (DB $db) use ($req) {
                $team = $db->lockOne('SELECT * FROM teams WHERE id = :id', ['id' => $req['team_id']]);
                $newUser = $db->one('SELECT * FROM users WHERE id = :id', ['id' => $req['new_user_id']]);
                $reg = $db->one("SELECT * FROM player_registrations WHERE team_id = :t AND identity_id = :i AND status = 'approved'", ['t' => $team['id'], 'i' => $newUser['identity_id']]);
                if (!$reg || $reg['classification'] !== 'alumni') {
                    throw new RuleException('team.new_captain_must_be_alumni_player');
                }
                if ($db->val('SELECT 1 FROM teams WHERE edition_id = :e AND captain_key = :u AND id <> :t', ['e' => $team['edition_id'], 'u' => $newUser['id'], 't' => $team['id']])) {
                    throw new RuleException('team.captain_has_team');
                }
                $db->run("UPDATE player_registrations SET designation = NULL WHERE team_id = :t AND designation = 'captain'", ['t' => $team['id']]);
                $db->update('player_registrations', ['designation' => 'captain'], 'id = :id', ['id' => $reg['id']]);
                $db->update('teams', ['captain_user_id' => $newUser['id'], 'captain_key' => $newUser['id'], 'updated_at' => now_utc()], 'id = :id', ['id' => $team['id']]);
            });
        }
        $db->update('captain_change_requests', ['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $admin['id'], 'decided_at' => now_utc()], 'id = :id', ['id' => $requestId]);
        AuditService::log('team.captain_change_' . ($approve ? 'approved' : 'rejected'), 'team', (string)$req['team_id'], ['reason' => $note]);
    }

    public static function managerPhone(array $team): ?string
    {
        return Vault::get('team', $team['manager_vault_ref'])['manager_phone'] ?? null;
    }
}
