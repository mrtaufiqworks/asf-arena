<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\RuleException;
use App\Services\AuditService;
use App\Services\CertificateService;
use App\Services\PlayerService;
use App\Services\PrivacyService;
use App\Services\SchoolService;
use App\Services\TeamService;
use App\Validators\PlayerRules;

/** Player self-service without accounts: invitation registration, certificates, privacy requests. */
final class SelfServiceController extends Controller
{
    private function schools(): array
    {
        return array_column(DB::connection()->all('SELECT id, name FROM schools WHERE is_active = 1 ORDER BY name'), 'name', 'id');
    }

    public function joinForm(Request $r): Response
    {
        try {
            $inv = PlayerService::resolveInvitation((string)$r->params['token'], $r->ip());
        } catch (RuleException $e) {
            return $this->view('checkin/result', ['title' => t('invite.title'), 'ok' => false, 'message' => t($e->key)], 'layouts/bare');
        }
        $team = TeamService::find((int)$inv['team_id']);
        return $this->view('auth/join', ['title' => t('invite.join_title'), 'team' => $team, 'school' => SchoolService::name((int)$team['school_id']), 'schools' => $this->schools(), 'token' => $r->params['token']], 'layouts/bare');
    }

    public function join(Request $r): Response
    {
        $d = $this->validate($r, PlayerRules::FULL);
        PlayerRules::checkSchool($d);
        $files = ['spm_cert' => $this->upload($r, 'spm_cert', 'document'), 'photo' => $this->upload($r, 'photo', 'image'), 'mykad_copy' => $this->upload($r, 'mykad_copy', 'document', false)];
        PlayerService::registerViaInvitation((string)$r->params['token'], $d, $files, $r->ip());
        return $this->view('checkin/result', ['title' => t('invite.title'), 'ok' => true, 'message' => t('invite.registered')], 'layouts/bare');
    }

    // ------------------------------------------------------------ certificates

    public function certificates(Request $r): Response
    {
        if (isset($r->query['restart'])) {
            unset($_SESSION['cert_step']);
        }
        $id = CertificateService::sessionIdentity();
        return $this->view('public/certificates', ['title' => t('nav.certificates'), 'verified' => $id !== null, 'certs' => $id ? CertificateService::forIdentity($id) : [], 'step' => $_SESSION['cert_step'] ?? 'request'], 'layouts/public');
    }

    public function certificateRequest(Request $r): Response
    {
        $d = $this->validate($r, ['mykad' => 'required|mykad']);
        CertificateService::requestOtp($d['mykad'], $r->ip());
        $_SESSION['cert_step'] = 'verify';
        $_SESSION['cert_mykad_hint'] = substr($d['mykad'], -4);
        flash('info', t('cert.otp_generic'));
        return Response::redirect((string)($r->body['return'] ?? '') === 'privacy' ? '/privacy-request' : '/certificates');
    }

    public function certificateVerify(Request $r): Response
    {
        $d = $this->validate($r, ['mykad' => 'required|mykad', 'code' => 'required|regex:/^\d{6}$/']);
        CertificateService::verifyOtp($d['mykad'], $d['code'], $r->ip());
        unset($_SESSION['cert_step']);
        return Response::redirect((string)($r->body['return'] ?? '') === 'privacy' ? '/privacy-request' : '/certificates');
    }

    public function certificateDownload(Request $r): Response
    {
        $id = CertificateService::sessionIdentity() ?? throw new HttpException(401);
        $cert = DB::connection()->one("SELECT c.* FROM certificates c JOIN editions e ON e.id = c.edition_id WHERE c.public_id = :p AND c.identity_id = :i AND c.status = 'published' AND e.certificates_published = 1", ['p' => $r->params['pid'], 'i' => $id]) ?? throw new HttpException(404);
        AuditService::log('certificate.download', 'certificate', $cert['public_id'], ['actor_role' => 'public']);
        return Response::download(CertificateService::pdf($cert), 'certificate-' . strtolower($cert['ctype']) . '.pdf', 'application/pdf');
    }

    public function certificateLogout(Request $r): Response
    {
        unset($_SESSION['cert_identity'], $_SESSION['cert_identity_at'], $_SESSION['cert_step']);
        return Response::redirect('/certificates');
    }

    // ------------------------------------------------------------ privacy requests (OTP-verified)

    public function privacyForm(Request $r): Response
    {
        $id = CertificateService::sessionIdentity();
        return $this->view('public/privacy_request', ['title' => t('nav.data_request'), 'verified' => $id !== null, 'step' => $_SESSION['cert_step'] ?? 'request'], 'layouts/public');
    }

    public function privacySubmit(Request $r): Response
    {
        $id = CertificateService::sessionIdentity() ?? throw new HttpException(401);
        $d = $this->validate($r, ['rtype' => 'required|in:correction,deletion,access', 'details' => 'required|string|min:10|max:2000']);
        PrivacyService::submitRequest($id, $d['rtype'], $d['details'], 'otp');
        return $this->view('checkin/result', ['title' => t('nav.data_request'), 'ok' => true, 'message' => t('privacy.request_received')], 'layouts/bare');
    }
}
