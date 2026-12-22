<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;

/**
 * Manual payment verification (bank transfer / QR; no gateway) with an
 * append-only signed ledger (charges +, payments −) in integer sen.
 */
final class PaymentService
{
    public const KINDS = ['deposit', 'full', 'balance', 'fine', 'protest'];

    /** Submit a payment with one or more evidence uploads (already accepted by UploadGuard). */
    public static function submit(DB $db, int $teamId, string $kind, int $amountSen, string $method, ?string $reference, array $evidence, int $userId, string $idempotencyKey, ?string $relatedType = null, ?int $relatedId = null): int
    {
        if (!in_array($kind, self::KINDS, true) || !in_array($method, ['bank', 'qr'], true)) {
            throw new RuleException('payment.invalid', [], 422);
        }
        if ($amountSen <= 0 || $amountSen > 100_000_00) {
            throw new RuleException('payment.amount_invalid', [], 422);
        }
        if (!$evidence) {
            throw new RuleException('payment.evidence_required', [], 422);
        }
        $idem = hash('sha256', 'pay|' . $teamId . '|' . $idempotencyKey);
        $existing = $db->one('SELECT id FROM payment_submissions WHERE idempotency_key = :k', ['k' => $idem]);
        if ($existing) {
            return (int)$existing['id']; // duplicate submission (double click / retry)
        }
        $sid = $db->insert('payment_submissions', [
            'public_id' => ulid(), 'team_id' => $teamId, 'kind' => $kind, 'amount_sen' => $amountSen, 'method' => $method,
            'reference_text' => $reference ? mb_substr($reference, 0, 80) : null, 'related_type' => $relatedType, 'related_id' => $relatedId,
            'status' => 'pending', 'idempotency_key' => $idem, 'submitted_by' => $userId, 'submitted_at' => now_utc(),
        ]);
        foreach ($evidence as $file) {
            $docId = DocumentService::store($db, 'payment', $sid, 'payment_evidence', $file, $userId);
            $db->insert('payment_evidence', ['submission_id' => $sid, 'document_id' => $docId]);
        }
        AuditService::log('payment.submitted', 'payment', $sid, ['after' => ['kind' => $kind, 'amount_sen' => $amountSen, 'method' => $method]]);
        return $sid;
    }

    public static function approve(int $submissionId, ?string $note): void
    {
        $admin = AuthService::require();
        $db = DB::connection();
        $teamId = $db->tx(function (DB $db) use ($submissionId, $note, $admin) {
            $s = $db->lockOne('SELECT * FROM payment_submissions WHERE id = :id', ['id' => $submissionId]) ?? throw new HttpException(404);
            if ($s['status'] !== 'pending') {
                throw new RuleException('payment.already_reviewed');
            }
            $team = $db->one('SELECT * FROM teams WHERE id = :id', ['id' => $s['team_id']]);
            $db->update('payment_submissions', ['status' => 'approved', 'reviewed_by' => $admin['id'], 'reviewed_at' => now_utc(), 'review_note' => $note], 'id = :id', ['id' => $submissionId]);
            $db->insert('ledger_entries', [
                'team_id' => $s['team_id'], 'edition_id' => $team['edition_id'], 'entry_type' => 'payment', 'amount_sen' => -(int)$s['amount_sen'],
                'source_type' => 'payment_submission', 'source_id' => $submissionId, 'note' => $s['kind'], 'created_by' => $admin['id'], 'created_at' => now_utc(),
            ]);
            self::issueReceipt($db, $s, (int)$team['edition_id']);
            if ($s['kind'] === 'fine' && $s['related_type'] === 'fine' && $s['related_id']) {
                $db->update('financial_penalties', ['status' => 'paid'], "id = :id AND status = 'outstanding'", ['id' => $s['related_id']]);
            }
            if ($s['kind'] === 'protest' && $s['related_id']) {
                ProtestService::onFeePaid($db, (int)$s['related_id']);
            }
            return (int)$s['team_id'];
        });
        AuditService::log('payment.approved', 'payment', $submissionId, ['reason' => $note]);
        NotificationService::notifyTeamCaptain($teamId, 'payment_verified', [], '/captain/payments', 'payok' . $submissionId);
    }

    public static function reject(int $submissionId, string $note): void
    {
        $admin = AuthService::require();
        $db = DB::connection();
        $s = $db->tx(function (DB $db) use ($submissionId, $note, $admin) {
            $s = $db->lockOne('SELECT * FROM payment_submissions WHERE id = :id', ['id' => $submissionId]) ?? throw new HttpException(404);
            if ($s['status'] !== 'pending') {
                throw new RuleException('payment.already_reviewed');
            }
            $db->update('payment_submissions', ['status' => 'rejected', 'reviewed_by' => $admin['id'], 'reviewed_at' => now_utc(), 'review_note' => $note], 'id = :id', ['id' => $submissionId]);
            return $s;
        });
        AuditService::log('payment.rejected', 'payment', $submissionId, ['reason' => $note]);
        NotificationService::notifyTeamCaptain((int)$s['team_id'], 'payment_rejected', ['reason' => $note], '/captain/payments', 'payrej' . $submissionId);
    }

    private static function issueReceipt(DB $db, array $s, int $editionId): void
    {
        $year = (int)$db->val('SELECT year FROM editions WHERE id = :e', ['e' => $editionId]);
        for ($try = 0; $try < 5; $try++) {
            $n = (int)$db->val('SELECT COUNT(*) FROM receipts r JOIN teams t ON t.id = r.team_id WHERE t.edition_id = :e', ['e' => $editionId]) + 1 + $try;
            $no = sprintf('ASF%02d-%05d', $year % 100, $n);
            try {
                $db->insert('receipts', ['public_id' => ulid(), 'receipt_no' => $no, 'submission_id' => $s['id'], 'team_id' => $s['team_id'], 'amount_sen' => $s['amount_sen'], 'issued_at' => now_utc()]);
                return;
            } catch (\PDOException $e) {
                if (!DB::isUniqueViolation($e)) {
                    throw $e;
                }
            }
        }
        throw new RuleException('err.concurrent_retry');
    }

    /** Positive = team owes money. */
    public static function balance(int $teamId): int
    {
        return (int)DB::connection()->val('SELECT COALESCE(SUM(amount_sen),0) FROM ledger_entries WHERE team_id = :t', ['t' => $teamId]);
    }

    public static function approvedPaid(int $teamId): int
    {
        return (int)DB::connection()->val("SELECT COALESCE(SUM(amount_sen),0) FROM payment_submissions WHERE team_id = :t AND status = 'approved' AND kind IN ('deposit','full','balance')", ['t' => $teamId]);
    }

    /** Summary for dashboards. Before approval the fee is not yet charged, so expected outstanding is derived. */
    public static function summary(array $team): array
    {
        $paidFees = self::approvedPaid((int)$team['id']);
        $feeCharged = (bool)DB::connection()->val("SELECT 1 FROM ledger_entries WHERE team_id = :t AND entry_type = 'charge_fee'", ['t' => $team['id']]);
        $balance = self::balance((int)$team['id']);
        $outstanding = $feeCharged ? max(0, $balance) : max(0, (int)$team['fee_snapshot_sen'] - $paidFees);
        return [
            'fee' => (int)$team['fee_snapshot_sen'], 'deposit' => (int)$team['deposit_snapshot_sen'], 'paid_fees' => $paidFees,
            'outstanding' => $outstanding, 'deposit_verified' => $paidFees >= (int)$team['deposit_snapshot_sen'],
            'fully_paid' => $outstanding === 0 && $paidFees >= (int)$team['fee_snapshot_sen'],
            'fines_outstanding' => (int)DB::connection()->val("SELECT COALESCE(SUM(amount_sen),0) FROM financial_penalties WHERE team_id = :t AND status = 'outstanding'", ['t' => $team['id']]),
            'pending' => (int)DB::connection()->val("SELECT COUNT(*) FROM payment_submissions WHERE team_id = :t AND status = 'pending'", ['t' => $team['id']]),
        ];
    }

    public static function chargeFee(DB $db, array $team, int $actorId): void
    {
        try {
            $db->insert('ledger_entries', [
                'team_id' => $team['id'], 'edition_id' => $team['edition_id'], 'entry_type' => 'charge_fee', 'amount_sen' => (int)$team['fee_snapshot_sen'],
                'source_type' => 'team', 'source_id' => $team['id'], 'note' => 'registration fee', 'created_by' => $actorId, 'created_at' => now_utc(),
            ]);
        } catch (\PDOException $e) {
            if (!DB::isUniqueViolation($e)) {
                throw $e;
            }
        }
    }

    public static function addFine(int $teamId, int $amountSen, string $reason): int
    {
        $admin = AuthService::require();
        $db = DB::connection();
        $team = $db->one('SELECT * FROM teams WHERE id = :id', ['id' => $teamId]) ?? throw new HttpException(404);
        $id = $db->tx(function (DB $db) use ($team, $amountSen, $reason, $admin) {
            $id = $db->insert('financial_penalties', ['team_id' => $team['id'], 'amount_sen' => $amountSen, 'reason' => $reason, 'status' => 'outstanding', 'created_by' => $admin['id'], 'created_at' => now_utc()]);
            $db->insert('ledger_entries', ['team_id' => $team['id'], 'edition_id' => $team['edition_id'], 'entry_type' => 'charge_fine', 'amount_sen' => $amountSen, 'source_type' => 'fine', 'source_id' => $id, 'note' => mb_substr($reason, 0, 255), 'created_by' => $admin['id'], 'created_at' => now_utc()]);
            $db->insert('sanctions', ['edition_id' => $team['edition_id'], 'target_type' => 'team', 'target_id' => $team['id'], 'stype' => 'fine', 'ref_id' => $id, 'reason' => $reason, 'created_by' => $admin['id'], 'created_at' => now_utc()]);
            return $id;
        });
        AuditService::log('finance.fine_added', 'team', $team['public_id'], ['edition_id' => (int)$team['edition_id'], 'reason' => $reason, 'after' => ['amount_sen' => $amountSen]]);
        NotificationService::notifyTeamCaptain($teamId, 'fine_issued', ['amount' => money_rm($amountSen)], '/captain/payments', 'fine' . $id);
        return $id;
    }

    public static function waiveFine(int $fineId, string $reason): void
    {
        $admin = AuthService::require();
        $db = DB::connection();
        $db->tx(function (DB $db) use ($fineId, $reason, $admin) {
            $f = $db->lockOne('SELECT f.*, t.edition_id FROM financial_penalties f JOIN teams t ON t.id = f.team_id WHERE f.id = :id', ['id' => $fineId]) ?? throw new HttpException(404);
            if ($f['status'] !== 'outstanding') {
                throw new RuleException('payment.already_reviewed');
            }
            $db->update('financial_penalties', ['status' => 'waived'], 'id = :id', ['id' => $fineId]);
            $db->insert('ledger_entries', ['team_id' => $f['team_id'], 'edition_id' => $f['edition_id'], 'entry_type' => 'adjustment', 'amount_sen' => -(int)$f['amount_sen'], 'source_type' => 'fine_waiver', 'source_id' => $fineId, 'note' => mb_substr($reason, 0, 255), 'created_by' => $admin['id'], 'created_at' => now_utc()]);
        });
        AuditService::log('finance.fine_waived', 'fine', $fineId, ['reason' => $reason]);
    }

    /** Refund record (e.g. successful protest fee). Ledger: fee reversal (−) + cash refund (+). */
    public static function createRefund(DB $db, int $teamId, string $sourceType, int $sourceId, int $amountSen, string $note, int $actorId): int
    {
        $team = $db->one('SELECT * FROM teams WHERE id = :id', ['id' => $teamId]);
        $id = $db->insert('refunds', ['team_id' => $teamId, 'source_type' => $sourceType, 'source_id' => $sourceId, 'amount_sen' => $amountSen, 'status' => 'pending', 'note' => $note, 'created_by' => $actorId, 'created_at' => now_utc()]);
        $db->insert('ledger_entries', ['team_id' => $teamId, 'edition_id' => $team['edition_id'], 'entry_type' => 'adjustment', 'amount_sen' => -$amountSen, 'source_type' => $sourceType . '_reversal', 'source_id' => $sourceId, 'note' => $note, 'created_by' => $actorId, 'created_at' => now_utc()]);
        $db->insert('ledger_entries', ['team_id' => $teamId, 'edition_id' => $team['edition_id'], 'entry_type' => 'refund', 'amount_sen' => $amountSen, 'source_type' => 'refund', 'source_id' => $id, 'note' => $note, 'created_by' => $actorId, 'created_at' => now_utc()]);
        return $id;
    }

    public static function markRefundProcessed(int $refundId, string $note): void
    {
        $admin = AuthService::require();
        DB::connection()->update('refunds', ['status' => 'processed', 'processed_by' => $admin['id'], 'processed_at' => now_utc(), 'note' => $note], "id = :id AND status = 'pending'", ['id' => $refundId]);
        AuditService::log('finance.refund_processed', 'refund', $refundId, ['reason' => $note]);
    }

    /** All registration fees and fines settled (gate for match participation). */
    public static function clearedToPlay(array $team): bool
    {
        $s = self::summary($team);
        return $s['fully_paid'] && $s['fines_outstanding'] === 0 && self::balance((int)$team['id']) <= 0;
    }
}
