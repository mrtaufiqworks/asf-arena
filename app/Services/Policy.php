<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpException;

/**
 * Object-level authorization (prevents IDOR / BOLA / cross-team and cross-edition
 * access). Every controller resolves resources through these helpers.
 */
final class Policy
{
    /** Captain may only act on their own team (in the given/active edition). */
    public static function captainTeam(array $user, ?int $editionId = null): array
    {
        if ($user['role'] !== 'captain') {
            throw new HttpException(403);
        }
        $team = TeamService::forCaptain((int)$user['id'], $editionId);
        if (!$team) {
            // No team yet: send the captain to team registration instead of a 404.
            throw new HttpException(403, 'captain.no_team', ['redirect' => '/captain/team/register']);
        }
        return $team;
    }

    public static function captainOwnsTeam(array $user, int $teamId): bool
    {
        return $user['role'] === 'captain' && (int)DB::connection()->val('SELECT captain_user_id FROM teams WHERE id = :t', ['t' => $teamId]) === (int)$user['id'];
    }

    /** Registration must belong to the Captain's team; otherwise 404 (no existence leak). */
    public static function captainRegistration(array $user, int $regId): array
    {
        $team = self::captainTeam($user);
        $reg = DB::connection()->one('SELECT * FROM player_registrations WHERE id = :id AND team_id = :t', ['id' => $regId, 't' => $team['id']]);
        return $reg ?? throw new HttpException(404);
    }

    public static function canOperateMatch(array $user, array $match): bool
    {
        if (PermissionService::has($user, 'match.operate_any')) {
            return true;
        }
        if (!PermissionService::has($user, 'match.operate')) {
            return false;
        }
        return (bool)DB::connection()->val('SELECT 1 FROM marshal_assignments WHERE match_id = :m AND user_id = :u', ['m' => $match['id'], 'u' => $user['id']]);
    }

    public static function requireMatchOperator(array $user, int $matchId): array
    {
        $m = DB::connection()->one('SELECT * FROM matches WHERE id = :id', ['id' => $matchId]) ?? throw new HttpException(404);
        if (!self::canOperateMatch($user, $m)) {
            throw new HttpException(403);
        }
        $active = EditionService::active();
        if (!$active || (int)$active['id'] !== (int)$m['edition_id']) {
            if (!PermissionService::has($user, 'match.admin')) {
                throw new HttpException(403);
            }
        }
        return $m;
    }

    /** Captain of one of the two teams in a match. */
    public static function captainMatchTeam(array $user, int $matchId): array
    {
        $team = self::captainTeam($user);
        $m = DB::connection()->one('SELECT * FROM matches WHERE id = :id', ['id' => $matchId]) ?? throw new HttpException(404);
        if ((int)$m['home_team_id'] !== (int)$team['id'] && (int)$m['away_team_id'] !== (int)$team['id']) {
            throw new HttpException(404);
        }
        return [$m, $team];
    }
}
