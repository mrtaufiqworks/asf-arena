<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\RuleException;
use App\Services\CheckinService;

/**
 * Player-facing self check-in. The scan token lives only in the server session;
 * the device identifier is a random HttpOnly cookie (hashed server-side).
 */
final class CheckinController extends Controller
{
    private const DEVICE_COOKIE = 'asf_dev';

    private function deviceId(Request $r, ?Response $res = null): string
    {
        $id = (string)($r->cookies[self::DEVICE_COOKIE] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{32,64}$/', $id)) {
            $id = random_token(32);
            \App\Core\Ctx::$v['ASF_SET_DEVICE'] = $id;
        }
        return $id;
    }

    private function withDeviceCookie(Response $res): Response
    {
        if (!empty(\App\Core\Ctx::$v['ASF_SET_DEVICE']) && PHP_SAPI !== 'cli') {
            setcookie(self::DEVICE_COOKIE, \App\Core\Ctx::$v['ASF_SET_DEVICE'], ['expires' => time() + 400 * 86400, 'path' => '/', 'secure' => Config::sessionSecure(), 'httponly' => true, 'samesite' => 'Lax']);
        }
        return $res;
    }

    public function scan(Request $r): Response
    {
        $device = $this->deviceId($r);
        try {
            $s = CheckinService::scan((string)$r->params['token'], $device, $r->ip());
        } catch (RuleException $e) {
            return $this->withDeviceCookie($this->view('checkin/result', ['title' => t('checkin.title'), 'ok' => false, 'message' => t($e->key)], 'layouts/bare'));
        }
        \App\Core\Session::regenerate();
        $_SESSION['scan'] = ['t' => $s['scan_token'], 'deadline' => $s['deadline']];
        return $this->withDeviceCookie(Response::redirect('/checkin'));
    }

    public function form(Request $r): Response
    {
        $scan = $_SESSION['scan'] ?? null;
        if (!$scan || $scan['deadline'] < time()) {
            unset($_SESSION['scan']);
            return $this->view('checkin/result', ['title' => t('checkin.title'), 'ok' => false, 'message' => t('checkin.scan_expired')], 'layouts/bare');
        }
        return $this->view('checkin/form', ['title' => t('checkin.title'), 'remaining' => $scan['deadline'] - time(), 'scripts' => ['checkin.js']], 'layouts/bare');
    }

    public function locate(Request $r): Response
    {
        $scan = $_SESSION['scan'] ?? null;
        if (!$scan) {
            throw new RuleException('checkin.scan_expired', [], 410);
        }
        $d = $this->validate($r, ['lat' => 'required|lat', 'lng' => 'required|lng', 'accuracy' => 'required|int']);
        CheckinService::locate($scan['t'], (float)$d['lat'], (float)$d['lng'], (float)$d['accuracy'], $this->deviceId($r));
        return $this->json(['ok' => true]);
    }

    public function submit(Request $r): Response
    {
        $scan = $_SESSION['scan'] ?? null;
        unset($_SESSION['scan']); // single use regardless of outcome
        if (!$scan) {
            return $this->view('checkin/result', ['title' => t('checkin.title'), 'ok' => false, 'message' => t('checkin.scan_expired')], 'layouts/bare');
        }
        $mykad = (string)($r->body['mykad'] ?? '');
        try {
            $res = CheckinService::submit($scan['t'], $mykad, $this->deviceId($r), $r->ip());
            $msg = $res['status'] === 'already' ? t('checkin.already_today') : t('checkin.success');
            return $this->view('checkin/result', ['title' => t('checkin.title'), 'ok' => true, 'message' => $msg], 'layouts/bare');
        } catch (RuleException $e) {
            return $this->view('checkin/result', ['title' => t('checkin.title'), 'ok' => false, 'message' => t($e->key)], 'layouts/bare');
        }
    }
}
