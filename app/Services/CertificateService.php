<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\RuleException;
use App\Helpers\MyKad;
use App\Integrations\Vault;
use App\Security\Crypto;
use App\Security\RateLimiter;

/**
 * Digital certificates (participation, winner, award) with non-guessable
 * verification references. Players without accounts retrieve them with
 * MyKad + e-mailed one-time code; responses never reveal whether a MyKad exists.
 */
final class CertificateService
{
    public static function generate(int $editionId): int
    {
        $db = DB::connection();
        $created = 0;
        $db->tx(function (DB $db) use ($editionId, &$created) {
            $regs = $db->all("SELECT p.*, t.name AS team_name, t.id AS team_id, c.code AS cat FROM player_registrations p JOIN teams t ON t.id = p.team_id JOIN categories c ON c.id = p.category_id WHERE p.edition_id = :e AND p.status = 'approved' AND t.status = 'approved'", ['e' => $editionId]);
            $awards = $db->all("SELECT * FROM awards WHERE edition_id = :e AND status = 'published'", ['e' => $editionId]);
            foreach ($regs as $r) {
                $created += self::issue($db, $r, 'participation', null, t('cert.participation'));
                foreach ($awards as $a) {
                    if ($a['team_id'] && (int)$a['team_id'] === (int)$r['team_id'] && in_array($a['atype'], AwardService::TEAM_TYPES, true)) {
                        $created += self::issue($db, $r, 'winner', (int)$a['id'], t('award.' . $a['atype']) . ' — ' . strtoupper((string)$a['division']));
                    }
                    if ($a['registration_id'] && (int)$a['registration_id'] === (int)$r['id']) {
                        $created += self::issue($db, $r, 'award', (int)$a['id'], t('award.' . $a['atype']));
                    }
                    if ($a['atype'] === 'fair_play' && $a['team_id'] && (int)$a['team_id'] === (int)$r['team_id']) {
                        $created += self::issue($db, $r, 'winner', (int)$a['id'], t('award.fair_play'));
                    }
                }
            }
        });
        AuditService::log('certificate.generated', 'edition', $editionId, ['edition_id' => $editionId, 'after' => ['created' => $created]]);
        return $created;
    }

    private static function issue(DB $db, array $reg, string $type, ?int $awardId, string $title): int
    {
        $exists = $db->val('SELECT 1 FROM certificates WHERE registration_id = :r AND ctype = :t AND ' . ($awardId ? 'award_id = :a' : 'award_id IS NULL'), array_filter(['r' => $reg['id'], 't' => $type, 'a' => $awardId], fn($v) => $v !== null));
        if ($exists) {
            return 0;
        }
        $db->insert('certificates', [
            'public_id' => ulid(), 'verify_ref' => bin2hex(random_bytes(16)), 'edition_id' => $reg['edition_id'], 'identity_id' => $reg['identity_id'],
            'registration_id' => $reg['id'], 'ctype' => $type, 'award_id' => $awardId, 'title' => mb_substr($title, 0, 160), 'status' => 'published', 'issued_at' => now_utc(),
        ]);
        return 1;
    }

    public static function setPublished(int $editionId, bool $on): void
    {
        DB::connection()->update('editions', ['certificates_published' => $on ? 1 : 0, 'updated_at' => now_utc()], 'id = :id', ['id' => $editionId]);
        AuditService::log($on ? 'certificate.published' : 'certificate.unpublished', 'edition', $editionId, ['edition_id' => $editionId]);
        if ($on) {
            foreach (DB::connection()->all("SELECT DISTINCT captain_user_id FROM teams WHERE edition_id = :e AND status = 'approved' AND captain_user_id IS NOT NULL", ['e' => $editionId]) as $c) {
                NotificationService::notify((int)$c['captain_user_id'], 'certificates_ready', [], '/certificates', 'cert' . $editionId);
            }
        }
    }

    /** Always returns the same generic outcome. Sends an OTP only when appropriate. */
    public static function requestOtp(string $mykad, string $ip): void
    {
        if (!RateLimiter::hit('cert_otp_ip', $ip, 10, 3600)) {
            throw new RuleException('auth.throttled', [], 429);
        }
        $canon = MyKad::normalize($mykad);
        if ($canon === null) {
            return;
        }
        $fp = Crypto::mykadFingerprint($canon);
        if (!RateLimiter::hit('cert_otp_id', $fp, 3, 900)) {
            return; // silent cooldown per identity
        }
        $db = DB::connection();
        $identity = $db->one('SELECT * FROM identities WHERE mykad_fp = :f', ['f' => $fp]);
        if (!$identity) {
            usleep(random_int(150000, 350000));
            return;
        }
        $has = $db->val('SELECT 1 FROM certificates c JOIN editions e ON e.id = c.edition_id WHERE c.identity_id = :i AND c.status = \'published\' AND e.certificates_published = 1', ['i' => $identity['id']]);
        $last = $db->val("SELECT created_at FROM email_tokens WHERE identity_id = :i AND purpose = 'cert_otp' ORDER BY id DESC LIMIT 1", ['i' => $identity['id']]);
        if ($last && strtotime($last . ' UTC') > time() - 60) {
            return; // resend cooldown
        }
        $email = Vault::get('identity', $identity['vault_ref'])['email'] ?? null;
        if (!$email) {
            return;
        }
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $db->insert('email_tokens', ['identity_id' => $identity['id'], 'purpose' => 'cert_otp', 'token_hash' => Crypto::tokenHash('cert|' . $identity['id'] . '|' . $code), 'expires_at' => gmdate('Y-m-d H:i:s', time() + 600), 'created_at' => now_utc()]);
        NotificationService::emailDirect($email, $has ? 'cert_otp' : 'privacy_otp', ['code' => $code]);
    }

    /** Verifies the OTP; on success binds the identity to the session for 15 minutes. */
    public static function verifyOtp(string $mykad, string $code, string $ip): int
    {
        if (!RateLimiter::hit('cert_verify_ip', $ip, 20, 900)) {
            throw new RuleException('auth.throttled', [], 429);
        }
        $canon = MyKad::normalize($mykad);
        $db = DB::connection();
        $identity = $canon ? $db->one('SELECT * FROM identities WHERE mykad_fp = :f', ['f' => Crypto::mykadFingerprint($canon)]) : null;
        if (!$identity || !preg_match('/^\d{6}$/', $code)) {
            throw new RuleException('otp.invalid', [], 401);
        }
        $row = $db->one("SELECT * FROM email_tokens WHERE identity_id = :i AND purpose = 'cert_otp' AND used_at IS NULL ORDER BY id DESC LIMIT 1", ['i' => $identity['id']]);
        if (!$row || $row['expires_at'] < now_utc() || (int)$row['attempts'] >= 5) {
            throw new RuleException('otp.invalid', [], 401);
        }
        if (!hash_equals($row['token_hash'], Crypto::tokenHash('cert|' . $identity['id'] . '|' . $code))) {
            $db->run('UPDATE email_tokens SET attempts = attempts + 1 WHERE id = :id', ['id' => $row['id']]);
            throw new RuleException('otp.invalid', [], 401);
        }
        $db->update('email_tokens', ['used_at' => now_utc()], 'id = :id', ['id' => $row['id']]);
        \App\Core\Session::regenerate();
        $_SESSION['cert_identity'] = (int)$identity['id'];
        $_SESSION['cert_identity_at'] = time();
        AuditService::log('certificate.otp_verified', 'identity', $identity['public_id'], ['actor_role' => 'public']);
        return (int)$identity['id'];
    }

    public static function sessionIdentity(): ?int
    {
        $id = (int)($_SESSION['cert_identity'] ?? 0);
        if ($id && time() - (int)($_SESSION['cert_identity_at'] ?? 0) < 900) {
            return $id;
        }
        unset($_SESSION['cert_identity'], $_SESSION['cert_identity_at']);
        return null;
    }

    public static function forIdentity(int $identityId): array
    {
        return DB::connection()->all("SELECT c.*, e.name AS edition FROM certificates c JOIN editions e ON e.id = c.edition_id WHERE c.identity_id = :i AND c.status = 'published' AND e.certificates_published = 1 ORDER BY e.year DESC, c.ctype", ['i' => $identityId]);
    }

    public static function pdf(array $cert): string
    {
        $db = DB::connection();
        $reg = $db->one('SELECT p.*, i.full_name, t.name AS team, c.code AS cat, c.name AS cat_name FROM player_registrations p JOIN identities i ON i.id = p.identity_id JOIN teams t ON t.id = p.team_id JOIN categories c ON c.id = p.category_id WHERE p.id = :id', ['id' => $cert['registration_id']]);
        $e = EditionService::find((int)$cert['edition_id']);
        $pdf = new \App\Export\Pdf();
        $pdf->addPage(true);
        $pdf->fillColor(11, 31, 58);
        $pdf->rect(0, 0, 297, 210);
        $pdf->fillColor(255, 255, 255);
        $pdf->rect(10, 10, 277, 190);
        $pdf->fillColor(200, 162, 74);
        $pdf->rect(10, 10, 277, 3);
        $pdf->rect(10, 197, 277, 3);
        $logo = (string)SettingsService::get('logo_path', '');
        if ($logo && preg_match('#^/media/branding/[a-z0-9]{26}\.(jpg|png)$#', $logo) && is_file(Config::publicPath(ltrim($logo, '/')))) {
            $pdf->image((string)file_get_contents(Config::publicPath(ltrim($logo, '/'))), 138.5, 20, 20, 20);
        }
        $pdf->textColor(11, 31, 58);
        $pdf->font(true, 12);
        $pdf->textCenter(50, 'ALL STARS FIESTA — ' . strtoupper($e['name']));
        $pdf->font(true, 30);
        $pdf->textCenter(72, strtoupper($cert['title']));
        $pdf->font(false, 12);
        $pdf->textColor(90, 90, 90);
        $pdf->textCenter(88, t('cert.pdf_certifies'));
        $pdf->font(true, 24);
        $pdf->textColor(20, 20, 20);
        $pdf->textCenter(104, $reg['full_name']);
        $pdf->font(false, 13);
        $pdf->textColor(60, 60, 60);
        $pdf->textCenter(118, t('cert.pdf_represented', ['team' => $reg['team'], 'cat' => $reg['cat_name']]));
        $pdf->textCenter(127, 'ALL STARS FIESTA ' . $e['year']);
        $pdf->line(60, 165, 130, 165, 0.4, [120, 120, 120]);
        $pdf->line(167, 165, 237, 165, 0.4, [120, 120, 120]);
        $pdf->font(false, 9);
        $pdf->textCenter(171, t('cert.pdf_director'), 95);
        $pdf->textCenter(171, t('cert.pdf_chairman'), 202);
        $pdf->font(false, 8);
        $pdf->textColor(120, 120, 120);
        $pdf->textCenter(188, t('cert.pdf_verify') . ': ' . Config::appUrl() . '/verify-certificate/' . $cert['verify_ref'] . '   ·   ' . t('cert.issued') . ' ' . kl($cert['issued_at'], 'd M Y'));
        return $pdf->output();
    }

    /** Public verification exposes only what is needed to confirm authenticity. */
    public static function verify(string $ref): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $ref)) {
            return null;
        }
        return DB::connection()->one("SELECT c.title, c.ctype, c.issued_at, c.status, e.name AS edition, i.full_name FROM certificates c JOIN editions e ON e.id = c.edition_id JOIN identities i ON i.id = c.identity_id WHERE c.verify_ref = :r AND e.certificates_published = 1", ['r' => $ref]);
    }
}
