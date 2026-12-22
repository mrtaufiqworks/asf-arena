<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

final class ErrorHandler
{
    public static function register(): void
    {
        error_reporting(E_ALL);
        // Command-line scripts must always show what went wrong (on stderr); web requests never do unless debugging.
        ini_set('display_errors', PHP_SAPI === 'cli' ? 'stderr' : (Config::debug() ? '1' : '0'));
        ini_set('log_errors', '0');
        set_error_handler(static function (int $no, string $str, string $file, int $line): bool {
            if (!(error_reporting() & $no)) {
                return false;
            }
            // Deprecations (e.g. after a PHP upgrade on the host) are logged, never fatal.
            if ($no === E_DEPRECATED || $no === E_USER_DEPRECATED || stripos($str, 'deprecated') !== false || stripos($str, 'will be required in PHP') !== false) {
                try {
                    Logger::warning('PHP deprecation', ['message' => $str, 'file' => basename($file), 'line' => $line]);
                } catch (\Throwable) {
                }
                return true;
            }
            throw new \ErrorException($str, 0, $no, $file, $line);
        });
        // Fatal errors (e.g. out of memory) cannot be caught: log them and return a
        // generic 500 page without internal details.
        register_shutdown_function(static function (): void {
            $err = error_get_last();
            if (!$err || !in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
                return;
            }
            try {
                Logger::error('Fatal error', ['message' => $err['message'], 'file' => basename($err['file']), 'line' => $err['line']]);
            } catch (\Throwable) {
            }
            if (PHP_SAPI !== 'cli' && !headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/html; charset=utf-8');
                header('Cache-Control: no-store');
                echo '<!doctype html><meta charset="utf-8"><title>ASF ARENA</title><h1>500</h1><p>Ralat sistem. Sila cuba lagi. / System error. Please try again.</p>';
            }
        });
    }

    /** Convert any exception into a safe response (no stack traces or DB errors leak). */
    public static function toResponse(Throwable $e, Request $req): Response
    {
        $json = $req->wantsJson();
        if ($e instanceof ValidationException) {
            $errs = array_map(fn($m) => is_array($m) ? $m : [$m], $e->errors);
            $tr = [];
            foreach ($errs as $f => $list) {
                $tr[$f] = array_map(fn($k) => t($k), $list);
            }
            if ($json) {
                return Response::json(['ok' => false, 'error' => t('err.validation'), 'fields' => $tr], 422);
            }
            flash_errors($tr, $req->body);
            return Response::redirect(safe_back($req));
        }
        if ($e instanceof RuleException) {
            $msg = t($e->key, $e->params);
            if ($json) {
                return Response::json(['ok' => false, 'error' => $msg, 'code' => $e->key], $e->status);
            }
            flash('error', $msg);
            flash_old($req->body);
            $to = safe_back($req);
            if ($req->method === 'GET' && strtok($to, '?') === $req->path) {
                $to = home_path(); // a refused page must not redirect to itself
            }
            return Response::redirect($to);
        }
        if ($e instanceof StepUpRequired) {
            if ($json) {
                return Response::json(['ok' => false, 'error' => t('auth.stepup_required'), 'code' => 'step_up'], 403);
            }
            return Response::redirect('/account/step-up?next=' . rawurlencode($req->method === 'GET' ? $req->path : safe_back($req)));
        }
        if ($e instanceof HttpException) {
            $status = $e->status;
            if ($status === 401 && !$json) {
                return Response::redirect('/login');
            }
            if (!$json && isset($e->extra['redirect'])) {
                if ($e->getMessage() !== '') {
                    flash('info', t($e->getMessage()));
                }
                return Response::redirect((string)$e->extra['redirect']);
            }
            $msg = $e->getMessage() !== '' ? t($e->getMessage()) : t('err.http_' . $status);
            if ($json) {
                return Response::json(['ok' => false, 'error' => $msg], $status);
            }
            return Response::html(View::render('errors/error', ['status' => $status, 'message' => $msg], 'layouts/public'), $status);
        }
        Logger::error('Unhandled exception', [
            'type' => get_class($e),
            'message' => $e->getMessage(),
            'file' => basename($e->getFile()) . ':' . $e->getLine(),
            'path' => $req->path,
        ]);
        if (Config::debug()) {
            $msg = get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
        } else {
            $msg = t('err.http_500') . ' (Ref: ' . substr($req->id, 0, 8) . ')';
        }
        if ($json) {
            return Response::json(['ok' => false, 'error' => $msg], 500);
        }
        try {
            return Response::html(View::render('errors/error', ['status' => 500, 'message' => $msg], 'layouts/public'), 500);
        } catch (Throwable) {
            return Response::html('<h1>Error</h1>', 500);
        }
    }
}
