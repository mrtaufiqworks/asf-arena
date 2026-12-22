<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;
use App\Security\Crypto;

/**
 * Personal data correction/deletion requests (PDPA principles) and the
 * Testing-environment data reset.
 */
final class PrivacyService
{
    public static function submitRequest(int $identityId, string $type, string $details, string $via): int
    {
        if (!in_array($type, ['correction', 'deletion', 'access'], true)) {
            throw new HttpException(400);
        }
        $pid = ulid();
        $id = DB::connection()->insert('data_requests', [
            'public_id' => $pid, 'identity_id' => $identityId, 'rtype' => $type,
            'details_enc' => Crypto::encrypt($details, 'datareq:' . $pid), 'status' => 'open', 'submitted_via' => $via, 'created_at' => now_utc(),
        ]);
        AuditService::log('privacy.request_submitted', 'data_request', $pid, ['after' => ['type' => $type]]);
        NotificationService::notifyAdmins('privacy_request', ['type' => t('privacy.' . $type)], '/admin/privacy', 'dr' . $id);
        return $id;
    }

    public static function details(array $req): string
    {
        AuditService::log('privacy.request_viewed', 'data_request', $req['public_id']);
        return Crypto::decrypt($req['details_enc'], 'datareq:' . $req['public_id']);
    }

    /**
     * Deletion: removes private vault data and confidential documents for the identity.
     * Authorised historical public records (name, team, statistics) are retained as
     * permitted competition records; this is stated in the Privacy Policy.
     */
    public static function close(int $id, string $outcome, bool $executeDeletion): void
    {
        $admin = AuthService::require();
        $db = DB::connection();
        $req = $db->one('SELECT * FROM data_requests WHERE id = :id', ['id' => $id]) ?? throw new HttpException(404);
        if ($req['status'] !== 'open') {
            throw new RuleException('account.not_pending');
        }
        if ($executeDeletion && $req['rtype'] === 'deletion') {
            $db->tx(function (DB $db) use ($req) {
                $identity = $db->one('SELECT * FROM identities WHERE id = :i', ['i' => $req['identity_id']]);
                foreach ($db->all('SELECT * FROM player_registrations WHERE identity_id = :i', ['i' => $identity['id']]) as $r) {
                    if (in_array($r['status'], ['submitted', 'approved', 'draft'], true) && EditionService::active() && (int)EditionService::active()['id'] === (int)$r['edition_id']) {
                        throw new RuleException('privacy.active_registration');
                    }
                    OutboxService::vaultDelete($db, 'registration', $r['vault_ref']);
                    foreach ($db->all("SELECT id FROM documents WHERE owner_type = 'player_registration' AND owner_id = :r AND deleted_at IS NULL", ['r' => $r['id']]) as $d) {
                        DocumentService::delete($db, (int)$d['id'], 'data deletion request');
                    }
                    $db->update('player_registrations', ['sync_status' => 'purged', 'publish_consent' => 0], 'id = :id', ['id' => $r['id']]);
                    DocumentService::unpublishImage($r['public_photo_path']);
                    $db->update('player_registrations', ['public_photo_path' => null], 'id = :id', ['id' => $r['id']]);
                }
                OutboxService::vaultPut($db, 'identity', $identity['vault_ref'], ['mykad' => null, 'email' => null, 'phone' => null]);
            });
            OutboxService::flushPending();
        }
        $db->update('data_requests', ['status' => 'closed', 'handled_by' => $admin['id'], 'handled_at' => now_utc(), 'outcome_note' => mb_substr($outcome, 0, 255), 'details_enc' => Crypto::encrypt('[closed]', 'datareq:' . $req['public_id'])], 'id = :id', ['id' => $id]);
        AuditService::log('privacy.request_closed', 'data_request', $req['public_id'], ['reason' => $outcome, 'after' => ['deletion_executed' => $executeDeletion]]);
    }

    /** Testing environment only: wipe tournament and non-staff data. Never runs in production. */
    public static function resetTestingData(): void
    {
        if (Config::isProduction() || \App\Core\Env::get('APP_ENV') !== 'testing') {
            throw new HttpException(403, 'err.testing_only');
        }
        $guard = (string)\App\Core\Env::get('TESTING_DB_GUARD', '');
        $dsn = (string)(\App\Core\Env::get('DB_DSN') ?: \App\Core\Env::get('DB_NAME', ''));
        if ($guard === '' || !str_contains($dsn, $guard)) {
            throw new HttpException(403, 'err.testing_only');
        }
        $db = DB::connection();
        $tables = ['penalty_kicks', 'penalty_shootouts', 'result_confirmations', 'substitution_items', 'substitution_opportunities', 'match_events', 'match_participation', 'match_player_states', 'lineup_players', 'lineups', 'suspension_service', 'suspensions', 'marshal_assignments', 'case_evidence', 'protests', 'appeals', 'incidents', 'certificates', 'awards', 'lots_draws', 'point_deductions', 'matches', 'group_memberships', 'comp_groups', 'attendance', 'checkin_scans', 'checkin_sessions', 'receipts', 'payment_evidence', 'ledger_entries', 'refunds', 'financial_penalties', 'payment_submissions', 'player_amendments', 'player_invitations', 'consents', 'player_registrations', 'team_window_overrides', 'captain_change_requests', 'teams', 'documents', 'integration_outbox', 'delivery_queue', 'notifications', 'sanctions', 'blacklists', 'data_requests'];
        $db->tx(function (DB $db) use ($tables) {
            foreach ($tables as $t) {
                $db->run("DELETE FROM $t");
            }
            $db->run("DELETE FROM push_subscriptions WHERE user_id IN (SELECT id FROM users WHERE role = 'captain')");
            $db->run("DELETE FROM auth_credentials WHERE user_id IN (SELECT id FROM users WHERE role = 'captain')");
            $db->run("DELETE FROM email_tokens WHERE user_id IN (SELECT id FROM users WHERE role = 'captain') OR identity_id IS NOT NULL");
            $db->run("DELETE FROM users WHERE role = 'captain'");
            $db->run('DELETE FROM identities');
        });
        AuditService::log('testing.reset', null, null, ['reason' => 'testing data reset']);
    }
}
