<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Authoritative server-side eligibility engine (ASF rules only):
 *  - exact configured birth year per category (Alumni and Import alike), from MyKad
 *  - Alumni = SPM-certificate school equals represented school; otherwise Import
 *  - Import's original school must not participate (approved team) in the SAME category
 *  - Captain must be Alumni
 *  - time-limited blacklist
 * Results are stored with reasons; the client never supplies eligibility.
 */
final class EligibilityService
{
    public static function classify(int $teamSchoolId, ?int $originalSchoolId, string $originalNorm): string
    {
        if ($originalSchoolId !== null && $originalSchoolId === $teamSchoolId) {
            return 'alumni';
        }
        $teamNorm = (string)DB::connection()->val('SELECT name_normalized FROM schools WHERE id = :id', ['id' => $teamSchoolId]);
        return $originalNorm === $teamNorm ? 'alumni' : 'import';
    }

    /** @return array{status:string,reasons:string[]} */
    public static function evaluate(array $reg): array
    {
        $db = DB::connection();
        $reasons = [];
        $cat = $db->one('SELECT * FROM categories WHERE id = :id', ['id' => $reg['category_id']]);
        $identity = $db->one('SELECT * FROM identities WHERE id = :id', ['id' => $reg['identity_id']]);
        $team = $db->one('SELECT * FROM teams WHERE id = :id', ['id' => $reg['team_id']]);
        if ((int)$identity['birth_year'] !== (int)$cat['birth_year']) {
            $reasons[] = 'elig.birth_year';
        }
        if (IdentityService::isBlacklisted((int)$identity['id'])) {
            $reasons[] = 'elig.blacklisted';
        }
        if ($reg['classification'] === 'import') {
            $participating = self::schoolParticipates((int)$reg['category_id'], $reg['original_school_id'] !== null ? (int)$reg['original_school_id'] : null, (string)$reg['original_school_norm'], (int)$team['id']);
            if ($participating) {
                $reasons[] = 'elig.import_school_participates';
            }
        }
        if ($reg['designation'] === 'captain' && $reg['classification'] !== 'alumni') {
            $reasons[] = 'elig.captain_must_be_alumni';
        }
        if (in_array($team['status'], ['withdrawn', 'cancelled', 'disqualified', 'rejected'], true)) {
            $reasons[] = 'elig.team_inactive';
        }
        if ($db->val("SELECT 1 FROM sanctions WHERE target_type = 'player' AND target_id = :r AND stype = 'disqualify'", ['r' => $reg['id']])) {
            $reasons[] = 'elig.disqualified';
        }
        return ['status' => $reasons ? 'ineligible' : 'eligible', 'reasons' => $reasons];
    }

    public static function schoolParticipates(int $categoryId, ?int $schoolId, string $norm, int $excludeTeamId): bool
    {
        $db = DB::connection();
        if ($schoolId === null) {
            $schoolId = $db->val('SELECT id FROM schools WHERE name_normalized = :n', ['n' => $norm]) ?: $db->val('SELECT school_id FROM school_aliases WHERE alias_normalized = :n', ['n' => $norm]);
        }
        if (!$schoolId) {
            return false; // ordinary SMK etc. not in the host directory
        }
        return (bool)$db->val("SELECT 1 FROM teams WHERE category_id = :c AND school_id = :s AND status = 'approved' AND id <> :t", ['c' => $categoryId, 's' => $schoolId, 't' => $excludeTeamId]);
    }

    /** Re-evaluate one registration; demotes an approved player who became ineligible. */
    public static function refresh(int $regId, bool $notify = true): array
    {
        $db = DB::connection();
        $reg = $db->one('SELECT * FROM player_registrations WHERE id = :id', ['id' => $regId]);
        if (!$reg || in_array($reg['status'], ['removed', 'withdrawn'], true)) {
            return ['status' => 'n/a', 'reasons' => []];
        }
        $res = self::evaluate($reg);
        $upd = ['eligibility_status' => $res['status'], 'eligibility_reasons' => json_encode($res['reasons']), 'updated_at' => now_utc()];
        $demoted = false;
        if ($res['status'] === 'ineligible' && $reg['status'] === 'approved') {
            $upd['status'] = 'ineligible';
            $demoted = true;
        } elseif ($res['status'] === 'eligible' && $reg['status'] === 'ineligible') {
            $upd['status'] = 'submitted'; // requires fresh Admin verification
        }
        $db->update('player_registrations', $upd, 'id = :id', ['id' => $regId]);
        if ($demoted) {
            $team = $db->one('SELECT * FROM teams WHERE id = :id', ['id' => $reg['team_id']]);
            if (in_array($team['squad_status'], ['approved', 'locked', 'captain_confirmed'], true)) {
                $db->update('teams', ['squad_status' => 'open', 'updated_at' => now_utc()], 'id = :id', ['id' => $team['id']]);
            }
            AuditService::log('eligibility.player_demoted', 'player_registration', $reg['public_id'], ['edition_id' => (int)$reg['edition_id'], 'after' => $res]);
            if ($notify) {
                NotificationService::notifyTeamCaptain((int)$reg['team_id'], 'player_ineligible', ['jersey' => $reg['jersey_home']], '/captain/squad', 'inelig' . $regId . implode(',', $res['reasons']));
                NotificationService::notifyAdmins('player_ineligible_admin', ['team' => $team['name']], '/admin/players?team=' . $team['id'], 'ineliga' . $regId . implode(',', $res['reasons']));
            }
        }
        return $res;
    }

    /** Triggered when a school's team is approved in a category: re-check Imports from that school. */
    public static function onSchoolParticipating(int $categoryId, int $schoolId): void
    {
        $db = DB::connection();
        $norm = (string)$db->val('SELECT name_normalized FROM schools WHERE id = :id', ['id' => $schoolId]);
        $aliases = array_column($db->all('SELECT alias_normalized FROM school_aliases WHERE school_id = :s', ['s' => $schoolId]), 'alias_normalized');
        $norms = array_merge([$norm], $aliases);
        [$ph, $params] = DB::in($norms, 'n');
        $rows = $db->all("SELECT id FROM player_registrations WHERE category_id = :c AND classification = 'import' AND status NOT IN ('removed','withdrawn') AND (original_school_id = :s OR original_school_norm IN ($ph))", array_merge(['c' => $categoryId, 's' => $schoolId], $params));
        foreach ($rows as $r) {
            self::refresh((int)$r['id']);
        }
    }

    public static function reevaluateEdition(int $editionId): int
    {
        $n = 0;
        foreach (DB::connection()->all("SELECT id FROM player_registrations WHERE edition_id = :e AND status NOT IN ('removed','withdrawn')", ['e' => $editionId]) as $r) {
            self::refresh((int)$r['id']);
            $n++;
        }
        return $n;
    }
}
