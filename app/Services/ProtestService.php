<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;

/**
 * Match protests: within 1 hour of match completion, RM800 fee (refunded when
 * upheld), evidence uploads (images, documents, short video), Admin decision.
 */
final class ProtestService
{
    public static function submit(array $team, int $matchId, string $reason, string $method, ?string $reference, array $feeEvidence, array $evidence, int $userId, string $idem): int
    {
        $db = DB::connection();
        $m = MatchService::find($matchId);
        MatchService::teamSide($m, (int)$team['id']);
        $rules = RulesService::for((int)$m['edition_id'], (int)$m['category_id']);
        $completedAt = $m['ended_at'] ?? $m['finalized_at'];
        if (!$completedAt) {
            throw new RuleException('protest.match_not_completed');
        }
        if (strtotime($completedAt . ' UTC') + 60 * (int)$rules['protest_deadline_minutes'] < time()) {
            throw new RuleException('protest.deadline_passed', ['min' => $rules['protest_deadline_minutes']]);
        }
        $fee = (int)$rules['protest_fee_sen'];
        $id = $db->tx(function (DB $db) use ($team, $matchId, $reason, $method, $reference, $feeEvidence, $evidence, $userId, $fee, $idem) {
            try {
                $id = $db->insert('protests', ['public_id' => ulid(), 'team_id' => $team['id'], 'match_id' => $matchId, 'reason' => $reason, 'fee_sen' => $fee, 'status' => 'pending_payment', 'submitted_by' => $userId, 'created_at' => now_utc()]);
            } catch (\PDOException $e) {
                if (DB::isUniqueViolation($e)) {
                    throw new RuleException('protest.already_submitted', [], 409);
                }
                throw $e;
            }
            $sid = PaymentService::submit($db, (int)$team['id'], 'protest', $fee, $method, $reference, $feeEvidence, $userId, $idem, 'protest', $id);
            $db->update('protests', ['payment_submission_id' => $sid], 'id = :id', ['id' => $id]);
            foreach ($evidence as $f) {
                $doc = DocumentService::store($db, 'protest', $id, 'protest_evidence', $f, $userId);
                $db->insert('case_evidence', ['case_type' => 'protest', 'case_id' => $id, 'document_id' => $doc]);
            }
            return $id;
        });
        OutboxService::flushPending();
        AuditService::log('protest.submitted', 'protest', $id, ['edition_id' => (int)$team['edition_id'], 'after' => ['match' => $matchId]]);
        NotificationService::notifyAdmins('protest_submitted', ['team' => $team['name']], '/admin/discipline', 'pro' . $id);
        return $id;
    }

    /** Called inside the payment approval transaction. */
    public static function onFeePaid(DB $db, int $protestId): void
    {
        $p = $db->one('SELECT p.*, t.edition_id FROM protests p JOIN teams t ON t.id = p.team_id WHERE p.id = :id', ['id' => $protestId]);
        if (!$p || $p['status'] !== 'pending_payment') {
            return;
        }
        $db->insert('ledger_entries', ['team_id' => $p['team_id'], 'edition_id' => $p['edition_id'], 'entry_type' => 'charge_protest', 'amount_sen' => (int)$p['fee_sen'], 'source_type' => 'protest', 'source_id' => $protestId, 'note' => 'protest fee', 'created_by' => null, 'created_at' => now_utc()]);
        $db->update('protests', ['status' => 'under_review'], 'id = :id', ['id' => $protestId]);
    }

    public static function decide(int $protestId, bool $uphold, string $note): void
    {
        $admin = AuthService::require();
        $db = DB::connection();
        $p = $db->one('SELECT * FROM protests WHERE id = :id', ['id' => $protestId]) ?? throw new HttpException(404);
        if ($p['status'] !== 'under_review') {
            throw new RuleException('protest.not_reviewable');
        }
        $db->tx(function (DB $db) use ($p, $uphold, $note, $admin) {
            $db->update('protests', ['status' => $uphold ? 'upheld' : 'rejected', 'decision_note' => $note, 'decided_by' => $admin['id'], 'decided_at' => now_utc()], 'id = :id', ['id' => $p['id']]);
            if ($uphold) {
                PaymentService::createRefund($db, (int)$p['team_id'], 'protest', (int)$p['id'], (int)$p['fee_sen'], 'Protest upheld', (int)$admin['id']);
            }
        });
        AuditService::log('protest.' . ($uphold ? 'upheld' : 'rejected'), 'protest', $p['public_id'], ['reason' => $note]);
        NotificationService::notifyTeamCaptain((int)$p['team_id'], 'protest_decided', ['result' => t('status.' . ($uphold ? 'upheld' : 'rejected'))], '/captain/discipline', 'prod' . $protestId);
    }
}
