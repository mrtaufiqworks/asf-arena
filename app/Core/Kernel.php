<?php
declare(strict_types=1);

namespace App\Core;

use App\Security\SecurityHeaders;
use App\Services\AuthService;
use App\Services\PermissionService;
use App\Services\SettingsService;
use App\Services\EditionService;
use App\Security\RateLimiter;
use Throwable;

/**
 * HTTP kernel: session, locale, maintenance mode, routing, middleware
 * (deny-by-default authorization), CSRF/Origin checks and security headers.
 */
final class Kernel
{
    public function __construct(private Router $router)
    {
    }

    public function handle(Request $req): Response
    {
        \App\Core\Ctx::$v['ASF_REQUEST_ID'] = $req->id;
        \App\Core\Ctx::$v['ASF_ROUTER'] = $this->router;
        $private = true;
        try {
            \App\Core\Ctx::$v['ASF_IP_HASH'] = ip_hash($req->ip());
            $match = $this->router->match($req->method, $req->path);
            if ($match === null) {
                Session::start();
                $this->locale($req);
                throw new HttpException(404);
            }
            if ($match === 'METHOD') {
                throw new HttpException(405);
            }
            [$route, $params] = $match;
            $req->params = $params;
            $mw = $route['mw'];
            $stateless = in_array('stateless', $mw, true);
            if (!$stateless) {
                Session::start();
            }
            $this->locale($req);
            $private = !in_array('public_cache', $mw, true);

            if ($this->maintenanceBlocks($req)) {
                $res = Response::html(View::render('errors/maintenance', [], 'layouts/public'), 503);
                $res->header('Retry-After', '600');
                SecurityHeaders::apply($req, $res, true);
                return $res;
            }

            if ($req->isWrite()) {
                $this->verifyOrigin($req);
                if (!$stateless) {
                    $this->verifyCsrf($req);
                }
            }
            foreach ($mw as $m) {
                $this->runMiddleware($m, $req);
            }
            \App\Core\Ctx::$v['ASF_OLD'] = $_SESSION['old'] ?? [];
            \App\Core\Ctx::$v['ASF_ERRORS'] = $_SESSION['errors'] ?? [];
            unset($_SESSION['old'], $_SESSION['errors']);

            [$class, $method] = $route['handler'];
            $controller = new $class();
            $res = $controller->$method($req);
            if (!$res instanceof Response) {
                throw new \LogicException('Controller must return Response');
            }
        } catch (Throwable $e) {
            $res = ErrorHandler::toResponse($e, $req);
        }
        SecurityHeaders::apply($req, $res, $private);
        $res->headers['X-Request-Id'] = substr($req->id, 0, 16);
        return $res;
    }

    private function locale(Request $req): void
    {
        $q = $req->query['lang'] ?? null;
        if (is_string($q) && in_array($q, ['ms', 'en'], true)) {
            $_SESSION['locale'] = $q;
        }
        $l = $_SESSION['locale'] ?? (AuthService::user()['locale'] ?? null) ?? 'ms';
        I18n::setLocale((string)$l);
    }

    private function maintenanceBlocks(Request $req): bool
    {
        if (!SettingsService::bool('maintenance_mode')) {
            return false;
        }
        // Staff can still sign in and operate; everyone else sees the maintenance page.
        if (preg_match('#^/(login|logout|account/mfa|account/step-up)(/|$)#', $req->path)) {
            return false;
        }
        $u = AuthService::user();
        return !($u && in_array($u['role'], ['super_admin', 'admin'], true));
    }

    private function verifyOrigin(Request $req): void
    {
        $origin = $req->header('Origin');
        if ($origin === null || $origin === '' || $origin === 'null') {
            // Some browsers omit Origin on same-origin form posts; fall back to Referer host.
            $ref = $req->header('Referer');
            if ($ref === null) {
                return; // CSRF token still required
            }
            $origin = $ref;
        }
        $host = parse_url($origin, PHP_URL_HOST);
        $allowed = [Config::host(), (string)($req->server['HTTP_HOST'] ?? '')];
        $allowed = array_map(fn($h) => strtolower(preg_replace('/:\d+$/', '', $h)), $allowed);
        if (!$host || !in_array(strtolower($host), $allowed, true)) {
            throw new HttpException(403, 'err.origin');
        }
    }

    private function verifyCsrf(Request $req): void
    {
        $token = (string)($req->body['_csrf'] ?? $req->header('X-CSRF-Token') ?? '');
        $expected = (string)($_SESSION['csrf'] ?? '');
        if ($expected === '' || !hash_equals($expected, $token)) {
            \App\Core\Logger::security('CSRF rejected', ['path' => $req->path]);
            throw new HttpException(419, 'err.csrf');
        }
    }

    private function runMiddleware(string $m, Request $req): void
    {
        [$name, $arg] = array_pad(explode(':', $m, 2), 2, '');
        switch ($name) {
            case 'stateless':
            case 'public_cache':
                return;
            case 'guest':
                if ($u = AuthService::user()) {
                    // Already signed in: send the user to their own home instead of an error page.
                    throw new HttpException(403, '', ['redirect' => match ($u['role']) { 'captain' => '/captain', 'marshal' => '/marshal', default => '/admin' }]);
                }
                return;
            case 'auth':
                $u = AuthService::user();
                if (!$u) {
                    throw new HttpException(401);
                }
                if (in_array($u['role'], ['super_admin', 'admin'], true) && !(int)$u['mfa_enabled'] && !str_starts_with($req->path, '/account/mfa') && $req->path !== '/logout') {
                    throw new HttpException(403, 'auth.mfa_required_setup', ['redirect' => '/account/mfa']);
                }
                return;
            case 'role':
                $u = AuthService::user();
                if (!$u || !in_array($u['role'], explode(',', $arg), true)) {
                    throw new HttpException(403);
                }
                return;
            case 'perm':
                $u = AuthService::user();
                if (!$u || !PermissionService::has($u, $arg)) {
                    throw new HttpException(403);
                }
                return;
            case 'stepup':
                AuthService::requireStepUp();
                return;
            case 'throttle':
                [$scope, $max, $win, $by] = array_pad(explode(',', $arg), 4, '');
                // "session" limits per browser session instead of per IP: at a venue many players
                // share one Wi-Fi / mobile-carrier IP and must not block each other.
                $key = ($by === 'session' && session_id() !== '') ? 'sid:' . hash('sha256', session_id()) : $req->ip();
                if (!RateLimiter::hit('route:' . $scope, $key, (int)$max, (int)($win ?: 60))) {
                    throw new HttpException(429);
                }
                return;
            case 'turnstile':
                if (!\App\Security\Turnstile::verify((string)($req->body['cf-turnstile-response'] ?? ''), $req->ip())) {
                    throw new \App\Core\RuleException('turnstile.failed', [], 422);
                }
                return;
            case 'module':
                if (!SettingsService::moduleEnabled($arg)) {
                    throw new HttpException(503, 'err.module_disabled');
                }
                return;
            default:
                throw new \LogicException('Unknown middleware ' . $name);
        }
    }
}
