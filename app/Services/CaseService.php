<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;

/** Disciplinary appeals and incident reports. Protests are in ProtestService. */
final class CaseService
{
    public static function appeal(array $team, int $suspensionId, string $reason, int $userId): int
    {
        $db = DB::connection();
        $s = $db->one('SELECT * FROM suspensions WHERE id = :id AND team_id = :t', ['id' => $suspensionId, 't' => $team['id']]) ?? throw new HttpException(404);
        if (!in_array($s['status'], ['active', 'served'], true)) {
            throw new RuleException('appeal.not_appealable');
        }
        if ($db->val("SELECT 1 FROM appeals WHERE suspension_id = :s AND status = 'under_review'", ['s' => $suspensionId])) {
            throw new RuleException('appeal.already_pending');
        }
        $id = $db->insert('appeals', ['public_id' => ulid(), 'team_id' => $team['id'], 'suspension_id' => $suspensionId, 'reason' => $reason, 'status' => 'under_review', 'submitted_by' => $userId, 'created_at' => now_utc()]);
        AuditService::log('appeal.submitted', 'appeal', $id, ['edition_id' => (int)$team['edition_id']]);
        NotificationService::notifyAdmins('appeal_submitted', ['team' => $team['name']], '/admin/discipline', 'app' . $id);
        return $id;
    }

    /** Appeals do not suspend the punishment; an upheld appeal overturns it. */
    public static function decideAppeal(int $id, bool $uphold, string $note): void
    {
        $admin = AuthService::require();
        $db = DB::connection();
        $a = $db->one('SELECT * FROM appeals WHERE id = :id', ['id' => $id]) ?? throw new HttpException(404);
        if ($a['status'] !== 'under_review') {
            throw new RuleException('account.not_pending');
        }
        $db->update('appeals', ['status' => $uphold ? 'upheld' : 'rejected', 'decision_note' => $note, 'decided_by' => $admin['id'], 'decided_at' => now_utc()], 'id = :id', ['id' => $id]);
        if ($uphold) {
            DisciplineService::overturn((int)$a['suspension_id'], t('appeal.upheld_prefix') . ': ' . $note);
        }
        AuditService::log('appeal.' . ($uphold ? 'upheld' : 'rejected'), 'appeal', $a['public_id'], ['reason' => $note]);
        NotificationService::notifyTeamCaptain((int)$a['team_id'], 'appeal_decided', ['result' => t('status.' . ($uphold ? 'upheld' : 'rejected'))], '/captain/discipline', 'appd' . $id);
    }

    public static function reportIncident(?int $matchId, string $type, string $description, array $evidence, int $userId): int
    {
        if (!in_array($type, ['fighting', 'impersonation', 'unauthorized_participation', 'misconduct', 'rule_violation', 'abandonment', 'other'], true)) {
            throw new HttpException(400);
        }
        $db = DB::connection();
        $edition = EditionService::requireActive();
        if ($matchId) {
            $m = MatchService::find($matchId);
            $u = AuthService::require();
            if (!Policy::canOperateMatch($u, $m)) {
                throw new HttpException(403);
            }
        }
        $id = $db->tx(function (DB $db) use ($matchId, $type, $description, $evidence, $userId, $edition) {
            $id = $db->insert('incidents', ['public_id' => ulid(), 'edition_id' => $edition['id'], 'match_id' => $matchId, 'itype' => $type, 'description' => $description, 'status' => 'open', 'reported_by' => $userId, 'created_at' => now_utc()]);
            foreach ($evidence as $f) {
                $doc = DocumentService::store($db, 'incident', $id, 'incident_evidence', $f, $userId);
                $db->insert('case_evidence', ['case_type' => 'incident', 'case_id' => $id, 'document_id' => $doc]);
            }
            return $id;
        });
        OutboxService::flushPending();
        AuditService::log('incident.reported', 'incident', $id, ['edition_id' => (int)$edition['id'], 'after' => ['type' => $type, 'match' => $matchId]]);
        NotificationService::notifyAdmins('incident_reported', ['type' => t('incident.' . $type)], '/admin/discipline', 'inc' . $id);
        return $id;
    }

    public static function closeIncident(int $id, string $note): void
    {
        $admin = AuthService::require();
        DB::connection()->update('incidents', ['status' => 'closed', 'decision_note' => $note, 'decided_by' => $admin['id']], 'id = :id', ['id' => $id]);
        AuditService::log('incident.closed', 'incident', $id, ['reason' => $note]);
    }
}
