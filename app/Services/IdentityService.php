<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\RuleException;
use App\Helpers\MyKad;
use App\Integrations\Vault;
use App\Security\Crypto;

/**
 * One identity per person across editions, keyed by an HMAC fingerprint of the
 * canonical MyKad. The MyKad itself is stored only (encrypted) in the vault.
 */
final class IdentityService
{
    /**
     * @return array{id:int,new:bool,name_mismatch:bool,birth_year:int}
     */
    public static function resolve(DB $db, string $mykad, string $fullName, ?string $email, ?string $phone): array
    {
        $canon = MyKad::normalize($mykad) ?? throw new RuleException('val.mykad', [], 422);
        $fp = Crypto::mykadFingerprint($canon);
        $birthYear = MyKad::birthYear($canon);
        $row = $db->lockOne('SELECT * FROM identities WHERE mykad_fp = :fp', ['fp' => $fp]);
        if ($row) {
            $fields = array_filter(['email' => $email, 'phone' => $phone], fn($v) => $v !== null && $v !== '');
            if ($fields) {
                $db->update('identities', ['sync_status' => 'pending', 'updated_at' => now_utc()], 'id = :id', ['id' => $row['id']]);
                OutboxService::vaultPut($db, 'identity', $row['vault_ref'], $fields, ['identities', (int)$row['id']]);
            }
            return ['id' => (int)$row['id'], 'new' => false, 'name_mismatch' => self::nameKey($row['full_name']) !== self::nameKey($fullName), 'birth_year' => (int)$row['birth_year']];
        }
        $ref = Vault::newRef();
        try {
            $id = $db->insert('identities', [
                'public_id' => ulid(), 'mykad_fp' => $fp, 'fp_key_version' => \App\Security\Keyring::instance()->current('fp'),
                'birth_year' => $birthYear, 'full_name' => mb_strtoupper($fullName), 'vault_ref' => $ref,
                'sync_status' => 'pending', 'created_at' => now_utc(), 'updated_at' => now_utc(),
            ]);
        } catch (\PDOException $e) {
            if (DB::isUniqueViolation($e)) {
                throw new RuleException('err.concurrent_retry', [], 409);
            }
            throw $e;
        }
        OutboxService::vaultPut($db, 'identity', $ref, ['mykad' => $canon, 'email' => $email, 'phone' => $phone], ['identities', $id]);
        return ['id' => $id, 'new' => true, 'name_mismatch' => false, 'birth_year' => $birthYear];
    }

    public static function findByMyKad(string $mykad): ?array
    {
        $canon = MyKad::normalize($mykad);
        if ($canon === null) {
            return null;
        }
        return DB::connection()->one('SELECT * FROM identities WHERE mykad_fp = :fp', ['fp' => Crypto::mykadFingerprint($canon)]);
    }

    public static function nameKey(string $n): string
    {
        return preg_replace('/[^A-Z]/', '', mb_strtoupper($n)) ?? '';
    }

    public static function isBlacklisted(int $identityId): bool
    {
        return (bool)DB::connection()->val('SELECT 1 FROM blacklists WHERE identity_id = :i AND revoked_at IS NULL AND starts_at <= :n AND ends_at >= :n', ['i' => $identityId, 'n' => now_utc()]);
    }
}
