<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;
use App\Integrations\Vault;
use App\Security\Crypto;
use App\Security\RateLimiter;

/**
 * Player registration (Captain direct, secure invitation, Admin), verification,
 * squad confirmation/locking and controlled amendments.
 */
final class PlayerService
{
    public const ACTIVE = ['draft', 'submitted', 'approved', 'rejected', 'ineligible'];
    public const POSITIONS = ['GK', 'DF', 'MF', 'FW'];

    /** Shared guard: team may register players now? */
    public static function assertCanAddPlayers(array $team, bool $byAdmin = false): void
    {
        if (!in_array($team['status'], ['submitted', 'approved'], true)) {
            throw new RuleException('player.team_not_active');
        }
        if (!PaymentService::summary($team)['deposit_verified']) {
            throw new RuleException('player.deposit_unverified');
        }
        if (in_array($team['squad_status'], ['approved', 'locked'], true)) {
            throw new RuleException('player.squad_locked');
        }
        if (!$byAdmin) {
            $e = (int)$team['edition_id'];
            if (!EditionService::windowOpen($e, 'player', (int)$team['id']) && !EditionService::windowOpen($e, 'amendment', (int)$team['id'])) {
                throw new RuleException('window.closed_player');
            }
        }
    }

    /**
     * @param array $d validated fields (see PlayerController::RULES)
     * @param array $files ['spm_cert'=>accepted, 'photo'=>accepted, 'mykad_copy'=>accepted|null]
     */
    public static function register(array $team, array $d, array $files, string $via, int $actorId): int
    {
        $db = DB::connection();
        $byAdmin = $via === 'admin';
        self::assertCanAddPlayers($team, $byAdmin);
        $cat = EditionService::category((int)$team['category_id']);
        $rules = RulesService::for((int)$team['edition_id'], (int)$cat['id']);
        $birthYear = \App\Helpers\MyKad::birthYear($d['mykad']);
        if ($birthYear !== (int)$cat['birth_year']) {
            throw new RuleException('player.wrong_birth_year', ['year' => $cat['birth_year']], 422);
        }
        [$schoolId, $norm] = SchoolService::resolve($d['original_school_id'] ?: null, $d['original_school_text'] ?: null);
        $classification = EligibilityService::classify((int)$team['school_id'], $schoolId, $norm);
        if ($classification === 'alumni' && $schoolId === null) {
            throw new RuleException('school.unknown', [], 422);
        }
        $inAmendment = !$byAdmin && !EditionService::windowOpen((int)$team['edition_id'], 'player', (int)$team['id']);

        $regId = $db->tx(function (DB $db) use ($team, $d, $files, $via, $actorId, $schoolId, $norm, $classification, $rules, $inAmendment) {
            $db->lockOne('SELECT id FROM teams WHERE id = :id', ['id' => $team['id']]);
            $count = (int)$db->val("SELECT COUNT(*) FROM player_registrations WHERE team_id = :t AND status IN ('draft','submitted','approved','rejected','ineligible')", ['t' => $team['id']]);
            if ($count >= (int)$rules['squad_max']) {
                throw new RuleException('player.squad_full', ['max' => $rules['squad_max']]);
            }
            if ($classification === 'import') {
                $imports = (int)$db->val("SELECT COUNT(*) FROM player_registrations WHERE team_id = :t AND classification = 'import' AND status IN ('draft','submitted','approved','rejected')", ['t' => $team['id']]);
                if ($imports >= (int)$rules['import_max']) {
                    throw new RuleException('player.import_quota', ['max' => $rules['import_max']]);
                }
            }
            $ident = IdentityService::resolve($db, $d['mykad'], $d['full_name'], $d['email'], $d['phone']);
            if (IdentityService::isBlacklisted($ident['id'])) {
                throw new RuleException('player.blacklisted', [], 403);
            }
            $ref = Vault::newRef();
            try {
                $regId = $db->insert('player_registrations', [
                    'public_id' => ulid(), 'edition_id' => $team['edition_id'], 'category_id' => $team['category_id'], 'team_id' => $team['id'],
                    'identity_id' => $ident['id'], 'vault_ref' => $ref, 'classification' => $classification,
                    'original_school_id' => $schoolId, 'original_school_text' => $schoolId ? null : mb_strtoupper((string)$d['original_school_text']),
                    'original_school_norm' => $norm, 'spm_year' => $d['spm_year'], 'jersey_home' => $d['jersey_home'], 'jersey_away' => $d['jersey_away'],
                    'position_primary' => $d['position_primary'] ?: null, 'position_secondary' => $d['position_secondary'] ?: null,
                    'status' => 'submitted', 'eligibility_status' => 'pending', 'sync_status' => 'pending',
                    'publish_consent' => (int)$d['consent_publication'], 'submitted_via' => $inAmendment ? 'amendment' : $via,
                    'identity_key' => $ident['id'], 'home_key' => $d['jersey_home'], 'away_key' => $d['jersey_away'],
                    'created_at' => now_utc(), 'updated_at' => now_utc(),
                ]);
            } catch (\PDOException $e) {
                throw self::mapUnique($e);
            }
            self::storePrivate($db, $regId, $ref, $d);
            self::storeDocs($db, $regId, $files, $actorId);
            self::recordConsents($db, $ident['id'], (int)$team['edition_id'], $d, $via);
            $reg = $db->one('SELECT * FROM player_registrations WHERE id = :id', ['id' => $regId]);
            $res = EligibilityService::evaluate($reg);
            if ($ident['name_mismatch']) {
                $res['reasons'][] = 'elig.identity_name_check';
            }
            $db->update('player_registrations', ['eligibility_status' => $res['status'], 'eligibility_reasons' => json_encode($res['reasons'])], 'id = :id', ['id' => $regId]);
            AuditService::log('player.registered', 'player_registration', $reg['public_id'], ['edition_id' => (int)$team['edition_id'], 'after' => ['team' => $team['public_id'], 'classification' => $classification, 'via' => $via]]);
            return $regId;
        });
        OutboxService::flushPending();
        return $regId;
    }

    private static function storePrivate(DB $db, int $regId, string $ref, array $d): void
    {
        OutboxService::vaultPut($db, 'registration', $ref, [
            'spm_no' => $d['spm_no'], 'emergency_name' => $d['emergency_name'], 'emergency_phone' => $d['emergency_phone'],
            'health_declaration' => $d['health_declaration'], 'health_notes' => $d['health_notes'] ?? '', 'email' => $d['email'], 'phone' => $d['phone'],
        ], ['player_registrations', $regId]);
    }

    private static function storeDocs(DB $db, int $regId, array $files, int $actorId): void
    {
        $upd = [];
        if (!empty($files['spm_cert'])) {
            $upd['spm_document_id'] = DocumentService::store($db, 'player_registration', $regId, 'spm_cert', $files['spm_cert'], $actorId);
        }
        if (!empty($files['photo'])) {
            $upd['photo_document_id'] = DocumentService::store($db, 'player_registration', $regId, 'player_photo', $files['photo'], $actorId);
        }
        if (!empty($files['mykad_copy'])) {
            $upd['mykad_document_id'] = DocumentService::store($db, 'player_registration', $regId, 'mykad_copy', $files['mykad_copy'], $actorId);
        }
        if ($upd) {
            $db->update('player_registrations', $upd, 'id = :id', ['id' => $regId]);
        }
    }

    private static function recordConsents(DB $db, int $identityId, int $editionId, array $d, string $via): void
    {
        $ver = (string)SettingsService::get('consent_text_version', '1');
        foreach (['data_processing' => 'consent_data', 'rules' => 'consent_rules', 'health' => 'consent_health', 'publication' => 'consent_publication'] as $type => $field) {
            if (array_key_exists($field, $d)) {
                $db->insert('consents', ['identity_id' => $identityId, 'edition_id' => $editionId, 'ctype' => $type, 'granted' => (int)(bool)$d[$field], 'text_version' => $ver, 'recorded_at' => now_utc(), 'recorded_via' => $via]);
            }
        }
    }

    private static function mapUnique(\PDOException $e): \Throwable
    {
        if (!DB::isUniqueViolation($e)) {
            return $e;
        }
        $m = $e->getMessage();
        return match (true) {
            str_contains($m, 'home_key') || str_contains($m, 'uq_preg_home_jersey') => new RuleException('player.jersey_home_taken', [], 409),
            str_contains($m, 'away_key') || str_contains($m, 'uq_preg_away_jersey') => new RuleException('player.jersey_away_taken', [], 409),
            str_contains($m, 'identity_key') || str_contains($m, 'uq_preg_identity_edition') => new RuleException('player.already_registered_edition', [], 409),
            default => new RuleException('err.concurrent_retry', [], 409),
        };
    }

    /** Captain's own registration created at team submission (draft until completed). */
    public static function createCaptainRegistration(DB $db, int $teamId, array $identity, array $captain, array $d): int
    {
        $team = $db->one('SELECT * FROM teams WHERE id = :id', ['id' => $teamId]);
        $norm = (string)$db->val('SELECT name_normalized FROM schools WHERE id = :id', ['id' => $team['school_id']]);
        try {
            $id = $db->insert('player_registrations', [
                'public_id' => ulid(), 'edition_id' => $team['edition_id'], 'category_id' => $team['category_id'], 'team_id' => $teamId,
                'identity_id' => $identity['id'], 'vault_ref' => Vault::newRef(), 'classification' => 'alumni',
                'original_school_id' => $team['school_id'], 'original_school_norm' => $norm, 'spm_year' => $d['captain_spm_year'],
                'jersey_home' => $d['captain_jersey_home'], 'jersey_away' => $d['captain_jersey_away'], 'designation' => 'captain',
                'status' => 'draft', 'eligibility_status' => 'pending', 'sync_status' => 'pending', 'submitted_via' => 'auto_captain',
                'identity_key' => $identity['id'], 'home_key' => $d['captain_jersey_home'], 'away_key' => $d['captain_jersey_away'],
                'created_at' => now_utc(), 'updated_at' => now_utc(),
            ]);
        } catch (\PDOException $e) {
            throw self::mapUnique($e);
        }
        return $id;
    }

    /** Captain completes remaining mandatory player information for their own (draft) registration. */
    public static function completeDraft(int $regId, array $d, array $files, int $actorId): void
    {
        $db = DB::connection();
        $reg = self::find($regId);
        if (!in_array($reg['status'], ['draft', 'rejected'], true)) {
            throw new RuleException('player.not_editable');
        }
        $db->tx(function (DB $db) use ($reg, $d, $files, $actorId) {
            $db->update('player_registrations', [
                'spm_year' => $d['spm_year'], 'position_primary' => $d['position_primary'] ?: null, 'position_secondary' => $d['position_secondary'] ?: null,
                'publish_consent' => (int)$d['consent_publication'], 'status' => 'submitted', 'sync_status' => 'pending', 'rejection_reason' => null,
                'updated_at' => now_utc(), 'version' => (int)$reg['version'] + 1,
            ], 'id = :id', ['id' => $reg['id']]);
            self::storePrivate($db, (int)$reg['id'], $reg['vault_ref'], $d);
            self::storeDocs($db, (int)$reg['id'], $files, $actorId);
            self::recordConsents($db, (int)$reg['identity_id'], (int)$reg['edition_id'], $d, 'captain');
            OutboxService::vaultPut($db, 'identity', (string)$db->val('SELECT vault_ref FROM identities WHERE id = :i', ['i' => $reg['identity_id']]), ['email' => $d['email'], 'phone' => $d['phone']], ['identities', (int)$reg['identity_id']]);
        });
        OutboxService::flushPending();
        EligibilityService::refresh($regId, false);
        AuditService::log('player.completed', 'player_registration', $reg['public_id'], ['edition_id' => (int)$reg['edition_id']]);
    }

    /** Correct a rejected registration and resubmit (non-identity fields). */
    public static function resubmit(int $regId, array $d, array $files, int $actorId): void
    {
        $reg = self::find($regId);
        if ($reg['status'] !== 'rejected') {
            throw new RuleException('player.not_editable');
        }
        $team = TeamService::find((int)$reg['team_id']);
        [$schoolId, $norm] = SchoolService::resolve($d['original_school_id'] ?: null, $d['original_school_text'] ?: null);
        $classification = $reg['designation'] === 'captain' ? 'alumni' : EligibilityService::classify((int)$team['school_id'], $schoolId, $norm);
        $db = DB::connection();
        $db->tx(function (DB $db) use ($reg, $d, $files, $actorId, $schoolId, $norm, $classification) {
            try {
                $db->update('player_registrations', [
                    'classification' => $classification, 'original_school_id' => $schoolId, 'original_school_text' => $schoolId ? null : mb_strtoupper((string)$d['original_school_text']),
                    'original_school_norm' => $norm, 'spm_year' => $d['spm_year'], 'jersey_home' => $d['jersey_home'], 'jersey_away' => $d['jersey_away'],
                    'home_key' => $d['jersey_home'], 'away_key' => $d['jersey_away'], 'position_primary' => $d['position_primary'] ?: null,
                    'position_secondary' => $d['position_secondary'] ?: null, 'publish_consent' => (int)$d['consent_publication'],
                    'status' => 'submitted', 'rejection_reason' => null, 'sync_status' => 'pending', 'updated_at' => now_utc(), 'version' => (int)$reg['version'] + 1,
                ], 'id = :id AND version = :v', ['id' => $reg['id'], 'v' => $reg['version']]);
            } catch (\PDOException $e) {
                throw self::mapUnique($e);
            }
            self::storePrivate($db, (int)$reg['id'], $reg['vault_ref'], $d);
            self::storeDocs($db, (int)$reg['id'], $files, $actorId);
        });
        OutboxService::flushPending();
        EligibilityService::refresh($regId, false);
        AuditService::log('player.resubmitted', 'player_registration', $reg['public_id'], ['edition_id' => (int)$reg['edition_id']]);
    }

    /** Admin verifies each player individually. Refuses records whose private data has not synchronised. */
    public static function approve(int $regId): void
    {
        $admin = AuthService::require();
        $db = DB::connection();
        $reg = self::find($regId);
        if ($reg['status'] !== 'submitted') {
            throw new RuleException('player.not_pending');
        }
        $res = EligibilityService::refresh($regId, false);
        if ($res['status'] !== 'eligible') {
            throw new RuleException('player.ineligible_cannot_approve');
        }
        $reg = self::find($regId);
        $identitySync = $db->val('SELECT sync_status FROM identities WHERE id = :id', ['id' => $reg['identity_id']]);
        $docsPending = (int)$db->val("SELECT COUNT(*) FROM documents WHERE owner_type = 'player_registration' AND owner_id = :r AND deleted_at IS NULL AND sync_status <> 'synced'", ['r' => $regId]);
        if ($reg['sync_status'] !== 'synced' || $identitySync !== 'synced' || $docsPending > 0) {
            throw new RuleException('player.sync_pending');
        }
        if (!$reg['spm_document_id'] || !$reg['photo_document_id']) {
            throw new RuleException('player.documents_missing');
        }
        $publicPhoto = null;
        if ((int)$reg['publish_consent']) {
            try {
                $photo = DocumentService::fetch((int)$reg['photo_document_id'], 'publish approved photo');
                $publicPhoto = DocumentService::publishImage('players', ['data' => $photo['data'], 'ext' => 'jpg']);
            } catch (\Throwable) {
                $publicPhoto = null;
            }
        }
        $n = $db->update('player_registrations', ['status' => 'approved', 'approved_by' => $admin['id'], 'approved_at' => now_utc(), 'public_photo_path' => $publicPhoto, 'updated_at' => now_utc(), 'version' => (int)$reg['version'] + 1], "id = :id AND version = :v AND status = 'submitted'", ['id' => $regId, 'v' => $reg['version']]);
        if ($n === 0) {
            throw new RuleException('err.stale', [], 409);
        }
        AuditService::log('player.approved', 'player_registration', $reg['public_id'], ['edition_id' => (int)$reg['edition_id']]);
        NotificationService::notifyTeamCaptain((int)$reg['team_id'], 'player_approved', ['jersey' => $reg['jersey_home']], '/captain/squad', 'pok' . $regId . $reg['version']);
    }

    public static function reject(int $regId, string $reason): void
    {
        $reg = self::find($regId);
        if (!in_array($reg['status'], ['submitted', 'approved', 'ineligible'], true)) {
            throw new RuleException('player.not_pending');
        }
        DB::connection()->update('player_registrations', ['status' => 'rejected', 'rejection_reason' => $reason, 'updated_at' => now_utc(), 'version' => (int)$reg['version'] + 1], 'id = :id', ['id' => $regId]);
        self::reopenSquadIfNeeded((int)$reg['team_id']);
        AuditService::log('player.rejected', 'player_registration', $reg['public_id'], ['edition_id' => (int)$reg['edition_id'], 'reason' => $reason]);
        NotificationService::notifyTeamCaptain((int)$reg['team_id'], 'player_rejected', ['jersey' => $reg['jersey_home'], 'reason' => $reason], '/captain/squad', 'prej' . $regId . $reg['version']);
    }

    /** Captain removes during Player Registration; Admin may remove any time with reason. Never hard-deletes. */
    public static function remove(int $regId, string $reason, bool $byAdmin): void
    {
        $reg = self::find($regId);
        if ($reg['designation'] === 'captain') {
            throw new RuleException('player.cannot_remove_captain');
        }
        $team = TeamService::find((int)$reg['team_id']);
        if (!$byAdmin) {
            if (in_array($team['squad_status'], ['approved', 'locked', 'captain_confirmed'], true)) {
                throw new RuleException('player.squad_locked');
            }
            EditionService::requireWindow((int)$team['edition_id'], 'player', (int)$team['id']);
        }
        DB::connection()->update('player_registrations', ['status' => 'removed', 'identity_key' => null, 'home_key' => null, 'away_key' => null, 'rejection_reason' => $reason, 'updated_at' => now_utc()], 'id = :id', ['id' => $regId]);
        DocumentService::unpublishImage($reg['public_photo_path']);
        if ($byAdmin) {
            self::reopenSquadIfNeeded((int)$reg['team_id']);
        }
        AuditService::log('player.removed', 'player_registration', $reg['public_id'], ['edition_id' => (int)$reg['edition_id'], 'reason' => $reason]);
    }

    public static function disqualify(int $regId, string $reason): void
    {
        $admin = AuthService::require();
        $reg = self::find($regId);
        $db = DB::connection();
        $db->insert('sanctions', ['edition_id' => $reg['edition_id'], 'target_type' => 'player', 'target_id' => $regId, 'stype' => 'disqualify', 'reason' => $reason, 'created_by' => $admin['id'], 'created_at' => now_utc()]);
        EligibilityService::refresh($regId);
        AuditService::log('player.disqualified', 'player_registration', $reg['public_id'], ['edition_id' => (int)$reg['edition_id'], 'reason' => $reason]);
    }

    public static function releaseTeamRegistrations(DB $db, int $teamId, string $status): void
    {
        $db->run("UPDATE player_registrations SET status = :s, identity_key = NULL, home_key = NULL, away_key = NULL, updated_at = :n WHERE team_id = :t AND status IN ('draft','submitted','approved','rejected','ineligible')", ['s' => $status, 'n' => now_utc(), 't' => $teamId]);
    }

    private static function reopenSquadIfNeeded(int $teamId): void
    {
        DB::connection()->update('teams', ['squad_status' => 'open', 'updated_at' => now_utc()], "id = :id AND squad_status IN ('captain_confirmed')", ['id' => $teamId]);
    }

    // ------------------------------------------------------------ squad

    /** @return string[] blocking issue keys (empty when compliant) */
    public static function squadIssues(array $team): array
    {
        $db = DB::connection();
        $rules = RulesService::for((int)$team['edition_id'], (int)$team['category_id']);
        $rows = $db->all("SELECT * FROM player_registrations WHERE team_id = :t AND status IN ('draft','submitted','approved','rejected','ineligible')", ['t' => $team['id']]);
        $approved = array_filter($rows, fn($r) => $r['status'] === 'approved');
        $issues = [];
        if (count($approved) < (int)$rules['squad_min']) {
            $issues[] = 'squad.too_few';
        }
        if (count($rows) > (int)$rules['squad_max']) {
            $issues[] = 'squad.too_many';
        }
        if (count(array_filter($approved, fn($r) => $r['classification'] === 'import')) > (int)$rules['import_max']) {
            $issues[] = 'squad.too_many_imports';
        }
        if (count($rows) !== count($approved)) {
            $issues[] = 'squad.unresolved_players';
        }
        $cap = array_values(array_filter($rows, fn($r) => $r['designation'] === 'captain'));
        if (!$cap || $cap[0]['status'] !== 'approved' || $cap[0]['classification'] !== 'alumni') {
            $issues[] = 'squad.captain_not_ready';
        }
        foreach (['jersey_home', 'jersey_away'] as $set) {
            $nums = array_map(fn($r) => (int)$r[$set], $approved);
            if (count($nums) !== count(array_unique($nums))) {
                $issues[] = 'squad.jersey_duplicate';
            }
        }
        return array_values(array_unique($issues));
    }

    public static function captainConfirmSquad(array $team): void
    {
        EditionService::requireWindow((int)$team['edition_id'], 'final_squad', (int)$team['id']);
        if ($team['squad_status'] !== 'open') {
            throw new RuleException('squad.not_open');
        }
        $issues = self::squadIssues($team);
        if ($issues) {
            throw new RuleException($issues[0]);
        }
        DB::connection()->update('teams', ['squad_status' => 'captain_confirmed', 'squad_confirmed_at' => now_utc(), 'updated_at' => now_utc()], 'id = :id', ['id' => $team['id']]);
        AuditService::log('squad.captain_confirmed', 'team', $team['public_id'], ['edition_id' => (int)$team['edition_id']]);
        NotificationService::notifyAdmins('squad_confirmed', ['team' => $team['name']], '/admin/teams/' . $team['id'], 'sq' . $team['id'] . now_utc());
    }

    public static function approveSquad(int $teamId): void
    {
        $admin = AuthService::require();
        $team = TeamService::find($teamId);
        if ($team['squad_status'] !== 'captain_confirmed') {
            throw new RuleException('squad.not_confirmed');
        }
        if ($team['status'] !== 'approved') {
            throw new RuleException('team.not_approved');
        }
        $issues = self::squadIssues($team);
        if ($issues) {
            throw new RuleException($issues[0]);
        }
        DB::connection()->update('teams', ['squad_status' => 'locked', 'squad_approved_at' => now_utc(), 'squad_approved_by' => $admin['id'], 'updated_at' => now_utc()], 'id = :id', ['id' => $teamId]);
        AuditService::log('squad.approved_locked', 'team', $team['public_id'], ['edition_id' => (int)$team['edition_id']]);
        NotificationService::notifyTeamCaptain($teamId, 'squad_approved', [], '/captain/squad', 'sqok' . $teamId . now_utc());
    }

    public static function rejectSquad(int $teamId, string $reason): void
    {
        $team = TeamService::find($teamId);
        DB::connection()->update('teams', ['squad_status' => 'open', 'updated_at' => now_utc()], "id = :id AND squad_status = 'captain_confirmed'", ['id' => $teamId]);
        AuditService::log('squad.returned', 'team', $team['public_id'], ['edition_id' => (int)$team['edition_id'], 'reason' => $reason]);
        NotificationService::notifyTeamCaptain($teamId, 'squad_returned', ['reason' => $reason], '/captain/squad', 'sqrej' . $teamId . now_utc());
    }

    // ------------------------------------------------------------ amendments (after lock)

    public static function requestAmendment(array $team, ?int $regId, string $type, array $payload, string $reason, int $userId): int
    {
        if (!in_array($type, ['jersey', 'contact', 'position', 'add_player', 'remove_player'], true)) {
            throw new HttpException(400);
        }
        if ($regId) {
            $reg = self::find($regId);
            if ((int)$reg['team_id'] !== (int)$team['id']) {
                throw new HttpException(404);
            }
        }
        $stored = $type === 'contact' ? ['enc' => Crypto::encrypt(json_encode($payload), 'amend:' . $team['id'])] : $payload;
        $id = DB::connection()->insert('player_amendments', [
            'public_id' => ulid(), 'team_id' => $team['id'], 'registration_id' => $regId, 'atype' => $type,
            'payload_json' => json_encode($stored), 'reason' => $reason, 'status' => 'pending', 'requested_by' => $userId, 'created_at' => now_utc(),
        ]);
        AuditService::log('amendment.requested', 'team', $team['public_id'], ['edition_id' => (int)$team['edition_id'], 'after' => ['type' => $type]]);
        NotificationService::notifyAdmins('amendment_requested', ['team' => $team['name']], '/admin/amendments', 'amd' . $id);
        return $id;
    }

    public static function decideAmendment(int $id, bool $approve, string $note): void
    {
        $admin = AuthService::require();
        $db = DB::connection();
        $a = $db->one('SELECT * FROM player_amendments WHERE id = :id', ['id' => $id]) ?? throw new HttpException(404);
        if ($a['status'] !== 'pending') {
            throw new RuleException('account.not_pending');
        }
        $payload = json_decode($a['payload_json'], true) ?: [];
        if ($approve) {
            $db->tx(function (DB $db) use ($a, $payload) {
                $reg = $a['registration_id'] ? $db->lockOne('SELECT * FROM player_registrations WHERE id = :id', ['id' => $a['registration_id']]) : null;
                switch ($a['atype']) {
                    case 'jersey':
                        $h = (int)$payload['home'];
                        $w = (int)$payload['away'];
                        if ($h < 0 || $h > 99 || $w < 0 || $w > 99) {
                            throw new RuleException('val.jersey');
                        }
                        try {
                            $db->update('player_registrations', ['jersey_home' => $h, 'jersey_away' => $w, 'home_key' => $h, 'away_key' => $w, 'updated_at' => now_utc()], 'id = :id', ['id' => $reg['id']]);
                        } catch (\PDOException $e) {
                            throw self::mapUnique($e);
                        }
                        break;
                    case 'position':
                        $db->update('player_registrations', ['position_primary' => in_array($payload['primary'] ?? '', self::POSITIONS, true) ? $payload['primary'] : null, 'position_secondary' => in_array($payload['secondary'] ?? '', self::POSITIONS, true) ? $payload['secondary'] : null], 'id = :id', ['id' => $reg['id']]);
                        break;
                    case 'contact':
                        $data = json_decode(Crypto::decrypt($payload['enc'], 'amend:' . $a['team_id']), true) ?: [];
                        $fields = array_intersect_key($data, array_flip(['emergency_name', 'emergency_phone', 'email', 'phone']));
                        OutboxService::vaultPut($db, 'registration', $reg['vault_ref'], $fields, ['player_registrations', (int)$reg['id']]);
                        break;
                    case 'remove_player':
                        if ($reg['designation'] === 'captain') {
                            throw new RuleException('player.cannot_remove_captain');
                        }
                        $db->update('player_registrations', ['status' => 'removed', 'identity_key' => null, 'home_key' => null, 'away_key' => null, 'updated_at' => now_utc()], 'id = :id', ['id' => $reg['id']]);
                        break;
                    case 'add_player':
                        // Approval opens the amendment window for this team for 48 hours.
                        $db->insert('team_window_overrides', ['team_id' => $a['team_id'], 'wtype' => 'amendment', 'open_until' => gmdate('Y-m-d H:i:s', time() + 172800), 'reason' => 'add_player amendment ' . $a['public_id'], 'created_by' => AuthService::require()['id'], 'created_at' => now_utc()]);
                        $db->update('teams', ['squad_status' => 'open', 'updated_at' => now_utc()], 'id = :id', ['id' => $a['team_id']]);
                        break;
                }
            });
            OutboxService::flushPending();
        }
        $db->update('player_amendments', ['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $admin['id'], 'decision_note' => $note, 'decided_at' => now_utc(), 'payload_json' => $a['atype'] === 'contact' ? '{}' : $a['payload_json']], 'id = :id', ['id' => $id]);
        AuditService::log('amendment.' . ($approve ? 'approved' : 'rejected'), 'amendment', $a['public_id'], ['reason' => $note]);
        NotificationService::notifyTeamCaptain((int)$a['team_id'], $approve ? 'amendment_approved' : 'amendment_rejected', [], '/captain/squad', 'amdd' . $id);
    }

    // ------------------------------------------------------------ invitations

    public static function createInvitation(array $team, string $label, int $userId): string
    {
        self::assertCanAddPlayers($team);
        $token = random_token(32);
        $ttl = SettingsService::int('invitation_ttl_hours', 72);
        DB::connection()->insert('player_invitations', [
            'public_id' => ulid(), 'team_id' => $team['id'], 'token_hash' => Crypto::tokenHash($token), 'label' => mb_substr($label, 0, 80),
            'created_by' => $userId, 'expires_at' => gmdate('Y-m-d H:i:s', time() + $ttl * 3600), 'created_at' => now_utc(),
        ]);
        AuditService::log('invitation.created', 'team', $team['public_id'], ['edition_id' => (int)$team['edition_id']]);
        return $token;
    }

    /** Resolves an invitation token or throws a generic error (no enumeration detail). */
    public static function resolveInvitation(string $token, string $ip): array
    {
        if (!RateLimiter::hit('invite', $ip, 30, 600)) {
            throw new RuleException('auth.throttled', [], 429);
        }
        $inv = DB::connection()->one('SELECT * FROM player_invitations WHERE token_hash = :h', ['h' => Crypto::tokenHash($token)]);
        if (!$inv || $inv['used_at'] || $inv['revoked_at'] || $inv['expires_at'] < now_utc()) {
            throw new RuleException('invite.invalid', [], 410);
        }
        return $inv;
    }

    public static function registerViaInvitation(string $token, array $d, array $files, string $ip): int
    {
        $inv = self::resolveInvitation($token, $ip);
        $db = DB::connection();
        // Claim the invitation atomically (replay protection: single use).
        $claimed = $db->update('player_invitations', ['used_at' => now_utc()], 'id = :id AND used_at IS NULL AND revoked_at IS NULL', ['id' => $inv['id']]);
        if ($claimed === 0) {
            throw new RuleException('invite.invalid', [], 410);
        }
        try {
            $team = TeamService::find((int)$inv['team_id']);
            $regId = self::register($team, $d, $files, 'invitation', (int)$inv['created_by']);
            $db->update('player_invitations', ['used_registration_id' => $regId], 'id = :id', ['id' => $inv['id']]);
            NotificationService::notifyTeamCaptain((int)$team['id'], 'invite_used', ['label' => (string)$inv['label']], '/captain/squad', 'inv' . $inv['id']);
            return $regId;
        } catch (\Throwable $e) {
            $db->update('player_invitations', ['used_at' => null], 'id = :id', ['id' => $inv['id']]); // release on failure
            throw $e;
        }
    }

    public static function revokeInvitation(int $invId, int $teamId): void
    {
        DB::connection()->update('player_invitations', ['revoked_at' => now_utc()], 'id = :id AND team_id = :t AND used_at IS NULL', ['id' => $invId, 't' => $teamId]);
        AuditService::log('invitation.revoked', 'invitation', $invId);
    }

    // ------------------------------------------------------------ queries

    public static function find(int $id): array
    {
        return DB::connection()->one('SELECT * FROM player_registrations WHERE id = :id', ['id' => $id]) ?? throw new HttpException(404);
    }

    public static function teamRoster(int $teamId, bool $activeOnly = true): array
    {
        $where = $activeOnly ? "AND p.status IN ('draft','submitted','approved','rejected','ineligible')" : '';
        return DB::connection()->all("SELECT p.*, i.full_name, i.public_id AS identity_pid FROM player_registrations p JOIN identities i ON i.id = p.identity_id WHERE p.team_id = :t $where ORDER BY p.jersey_home", ['t' => $teamId]);
    }

    /** Private fields for authorised viewers only (Captain of own team, Admin). Caller audits. */
    public static function privateDetails(array $reg): array
    {
        $identity = DB::connection()->one('SELECT vault_ref FROM identities WHERE id = :i', ['i' => $reg['identity_id']]);
        $i = Vault::get('identity', $identity['vault_ref']) ?? [];
        $r = Vault::get('registration', $reg['vault_ref']) ?? [];
        return array_merge($r, ['mykad' => $i['mykad'] ?? null, 'email' => $r['email'] ?? $i['email'] ?? null, 'phone' => $r['phone'] ?? $i['phone'] ?? null]);
    }
}
