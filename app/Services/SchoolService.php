<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\RuleException;

/**
 * School directory with normalised identities and aliases so spelling variants
 * ("MRSM Kuala Klawang", "Maktab Rendah Sains MARA Kuala Klawang") resolve to
 * the same school and cannot bypass Import eligibility rules.
 */
final class SchoolService
{
    private const EXPANSIONS = [
        'MAKTAB RENDAH SAINS MARA' => 'MRSM',
        'SEKOLAH BERASRAMA PENUH' => 'SBP',
        'SEKOLAH MENENGAH KEBANGSAAN' => 'SMK',
        'SEKOLAH MENENGAH SAINS' => 'SMS',
        'SEKOLAH SAINS' => 'SS',
        'SEKOLAH MENENGAH' => 'SM',
        'KOLEJ' => 'KOLEJ',
    ];

    public static function normalize(string $name): string
    {
        $s = mb_strtoupper(trim($name));
        $s = preg_replace("/[.'’]+/u", '', $s) ?? $s; // M.R.S.M. -> MRSM
        $s = preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $s) ?? $s;
        $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
        foreach (self::EXPANSIONS as $long => $short) {
            $s = str_replace($long, $short, $s);
        }
        return trim($s);
    }

    /** Resolve a free-text or directory school to [school_id|null, normalised key]. */
    public static function resolve(?int $schoolId, ?string $text): array
    {
        $db = DB::connection();
        if ($schoolId) {
            $s = $db->one('SELECT id, name_normalized FROM schools WHERE id = :id AND is_active = 1', ['id' => $schoolId]);
            if (!$s) {
                throw new RuleException('school.unknown', [], 422);
            }
            return [(int)$s['id'], $s['name_normalized']];
        }
        $norm = self::normalize((string)$text);
        if (mb_strlen($norm) < 3) {
            throw new RuleException('school.unknown', [], 422);
        }
        $s = $db->one('SELECT id, name_normalized FROM schools WHERE name_normalized = :n', ['n' => $norm])
            ?? $db->one('SELECT s.id, s.name_normalized FROM school_aliases a JOIN schools s ON s.id = a.school_id WHERE a.alias_normalized = :n', ['n' => $norm]);
        return $s ? [(int)$s['id'], $s['name_normalized']] : [null, $norm];
    }

    public static function create(string $name, string $type, ?string $state): int
    {
        if (!in_array($type, ['SBP', 'MRSM', 'OTHER'], true)) {
            throw new RuleException('school.type', [], 422);
        }
        $db = DB::connection();
        $norm = self::normalize($name);
        if ($db->val('SELECT 1 FROM schools WHERE name_normalized = :n', ['n' => $norm]) || $db->val('SELECT 1 FROM school_aliases WHERE alias_normalized = :n', ['n' => $norm])) {
            throw new RuleException('school.duplicate');
        }
        $id = $db->insert('schools', ['name' => mb_strtoupper(trim($name)), 'name_normalized' => $norm, 'school_type' => $type, 'state' => $state, 'is_active' => 1, 'created_at' => now_utc()]);
        AuditService::log('school.create', 'school', $id, ['after' => ['name' => $name, 'type' => $type]]);
        return $id;
    }

    public static function addAlias(int $schoolId, string $alias): void
    {
        $db = DB::connection();
        $norm = self::normalize($alias);
        if ($db->val('SELECT 1 FROM schools WHERE name_normalized = :n', ['n' => $norm]) || $db->val('SELECT 1 FROM school_aliases WHERE alias_normalized = :n', ['n' => $norm])) {
            throw new RuleException('school.duplicate');
        }
        $db->insert('school_aliases', ['school_id' => $schoolId, 'alias' => mb_strtoupper(trim($alias)), 'alias_normalized' => $norm]);
        AuditService::log('school.alias_add', 'school', $schoolId, ['after' => ['alias' => $alias]]);
        // Re-evaluate Import eligibility where free-text schools now map to this school.
        foreach (EditionService::active() ? [EditionService::active()] : [] as $e) {
            EligibilityService::reevaluateEdition((int)$e['id']);
        }
    }

    public static function hostEligible(int $schoolId): bool
    {
        return in_array(DB::connection()->val('SELECT school_type FROM schools WHERE id = :id AND is_active = 1', ['id' => $schoolId]), ['SBP', 'MRSM'], true);
    }

    public static function name(?int $id, ?string $fallback = null): string
    {
        if ($id) {
            return (string)(DB::connection()->val('SELECT name FROM schools WHERE id = :id', ['id' => $id]) ?? $fallback ?? '');
        }
        return (string)$fallback;
    }
}
