<?php
declare(strict_types=1);

namespace App\Validators;

/** Centralised validation rules for player registration forms (Captain, invitation, Admin). */
final class PlayerRules
{
    public const FULL = [
        'full_name' => 'required|name',
        'mykad' => 'required|mykad',
        'phone' => 'required|phone',
        'email' => 'required|email',
        'original_school_id' => 'nullable|int',
        'original_school_text' => 'nullable|string|max:150',
        'spm_year' => 'required|year',
        'spm_no' => 'required|string|max:40',
        'jersey_home' => 'required|jersey',
        'jersey_away' => 'required|jersey',
        'position_primary' => 'nullable|in:GK,DF,MF,FW',
        'position_secondary' => 'nullable|in:GK,DF,MF,FW',
        'emergency_name' => 'required|name',
        'emergency_phone' => 'required|phone',
        'health_declaration' => 'required|in:fit,fit_with_condition',
        'health_notes' => 'nullable|string|max:500',
        'consent_data' => 'accepted',
        'consent_rules' => 'accepted',
        'consent_health' => 'accepted',
        'consent_publication' => 'bool',
    ];

    /** Captain completing their own auto-created registration (identity already known). */
    public static function captainSelf(): array
    {
        $r = self::FULL;
        unset($r['full_name'], $r['mykad'], $r['original_school_id'], $r['original_school_text'], $r['jersey_home'], $r['jersey_away']);
        return $r;
    }

    /** Correction of a rejected registration (identity fields are not editable). */
    public static function resubmit(): array
    {
        $r = self::FULL;
        unset($r['full_name'], $r['mykad']);
        return $r;
    }

    public static function checkSchool(array $d): void
    {
        if (empty($d['original_school_id']) && trim((string)($d['original_school_text'] ?? '')) === '') {
            throw new \App\Core\ValidationException(['original_school_id' => ['val.school_required']]);
        }
    }
}
