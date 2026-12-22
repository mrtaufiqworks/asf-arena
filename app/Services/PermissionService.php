<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * Deny-by-default RBAC. Effective permissions = role defaults (role_permissions)
 * + explicit per-user grants − explicit per-user denies. Super Admin holds all.
 * Object-level checks (team ownership, marshal assignment, edition scope) are
 * enforced separately by the Policy class.
 */
final class PermissionService
{
    public const ROLES = ['super_admin', 'admin', 'marshal', 'captain'];

    public const CATALOG = [
        'system.settings' => 'Global settings, branding, modules, maintenance',
        'system.users' => 'Create, suspend and manage staff accounts',
        'system.permissions' => 'Change user permissions',
        'system.audit' => 'View audit trail',
        'system.backup' => 'Backups and restore',
        'system.health' => 'System health, jobs and integrations',
        'system.security' => 'Security settings, sessions, MFA resets, key status',
        'system.testing_reset' => 'Reset testing data (testing environment only)',
        'edition.manage' => 'Editions, categories, rules, windows, duplication',
        'school.manage' => 'School directory and aliases',
        'venue.manage' => 'Venues and fields',
        'captain.approve' => 'Approve or reject Captain accounts',
        'team.manage' => 'Register, approve, edit and cancel teams',
        'player.verify' => 'Verify, reject and remove players; squads; amendments',
        'player.reveal_pii' => 'Reveal full personal information (step-up)',
        'document.view_confidential' => 'View confidential documents (step-up)',
        'document.delete' => 'Delete confidential documents (step-up)',
        'payment.verify' => 'Verify payments, fines and refunds',
        'match.schedule' => 'Groups, fixtures, venues, scheduling, brackets',
        'match.assign' => 'Assign Marshals',
        'match.operate' => 'Operate assigned matches',
        'match.operate_any' => 'Operate any match (administrative override)',
        'match.admin' => 'Walkovers, disputes, exceptions, interruptions, reopen results',
        'checkin.operate' => 'Open check-in sessions and display QR',
        'checkin.manual' => 'Manual check-in with reason',
        'discipline.manage' => 'Suspensions, sanctions, blacklists, appeals, protests, incidents',
        'incident.report' => 'Create incident reports',
        'award.manage' => 'Awards and Fair Play publication',
        'certificate.manage' => 'Generate and publish certificates',
        'content.manage' => 'Announcements, sponsors and public pages',
        'report.view' => 'View and export operational reports',
        'report.restricted' => 'Export restricted personal data (step-up)',
        'privacy.manage' => 'Data correction/deletion requests and retention',
    ];

    public const ROLE_DEFAULTS = [
        'admin' => [
            'edition.manage', 'school.manage', 'venue.manage', 'captain.approve', 'team.manage', 'player.verify',
            'player.reveal_pii', 'document.view_confidential', 'document.delete', 'payment.verify', 'match.schedule',
            'match.assign', 'match.operate', 'match.operate_any', 'match.admin', 'checkin.operate', 'checkin.manual',
            'discipline.manage', 'incident.report', 'award.manage', 'certificate.manage', 'content.manage',
            'report.view', 'report.restricted', 'privacy.manage', 'system.audit', 'system.health',
        ],
        'marshal' => ['match.operate', 'checkin.operate', 'checkin.manual', 'incident.report'],
        'captain' => [],
    ];

    private static array $cache = [];

    public static function has(array $user, string $permission): bool
    {
        if (($user['status'] ?? '') !== 'active') {
            return false;
        }
        if ($user['role'] === 'super_admin') {
            return isset(self::CATALOG[$permission]);
        }
        return in_array($permission, self::effective($user), true);
    }

    public static function effective(array $user): array
    {
        $id = (int)$user['id'];
        if (isset(self::$cache[$id])) {
            return self::$cache[$id];
        }
        $db = DB::connection();
        $perms = array_column($db->all('SELECT permission_code FROM role_permissions WHERE role = :r', ['r' => $user['role']]), 'permission_code');
        foreach ($db->all('SELECT permission_code, effect FROM user_permissions WHERE user_id = :u', ['u' => $id]) as $p) {
            if ($p['effect'] === 'grant') {
                // Captains can never receive staff permissions (prevents vertical escalation).
                if ($user['role'] !== 'captain') {
                    $perms[] = $p['permission_code'];
                }
            } else {
                $perms = array_values(array_diff($perms, [$p['permission_code']]));
            }
        }
        return self::$cache[$id] = array_values(array_unique($perms));
    }

    public static function flush(): void { self::$cache = []; }

    public static function seed(DB $db): void
    {
        foreach (self::CATALOG as $code => $desc) {
            if (!$db->val('SELECT 1 FROM permissions WHERE code = :c', ['c' => $code])) {
                $db->insert('permissions', ['code' => $code, 'description' => $desc]);
            }
        }
        foreach (self::ROLE_DEFAULTS as $role => $codes) {
            foreach ($codes as $c) {
                if (!$db->val('SELECT 1 FROM role_permissions WHERE role = :r AND permission_code = :c', ['r' => $role, 'c' => $c])) {
                    $db->insert('role_permissions', ['role' => $role, 'permission_code' => $c]);
                }
            }
        }
    }
}
