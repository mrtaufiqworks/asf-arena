<?php
declare(strict_types=1);

namespace App\Security;

use App\Core\Config;
use App\Core\Env;
use App\Core\Request;
use App\Core\Response;

final class SecurityHeaders
{
    public static function apply(Request $req, Response $res, bool $private): void
    {
        $ts = \App\Security\Turnstile::enabled() ? ' ' . Turnstile::HOST : '';
        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self'" . $ts,
            "frame-src 'self'" . $ts,
            "style-src 'self'",
            "img-src 'self' data: blob:",
            "font-src 'self'",
            "connect-src 'self'",
            "media-src 'self' blob:",
            "worker-src 'self'",
            "manifest-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            'upgrade-insecure-requests',
        ]);
        $res->headers['Content-Security-Policy'] ??= $csp;
        $res->headers['X-Content-Type-Options'] = 'nosniff';
        $res->headers['Referrer-Policy'] = 'strict-origin-when-cross-origin';
        $res->headers['Permissions-Policy'] = 'geolocation=(self), camera=(), microphone=(), payment=(), usb=()';
        $res->headers['X-Frame-Options'] = 'DENY';
        $res->headers['Cross-Origin-Opener-Policy'] = 'same-origin';
        $res->headers['Cross-Origin-Resource-Policy'] = 'same-origin';
        if (Config::isProduction() && Env::bool('HSTS_ENABLED') && $req->isHttps()) {
            $res->headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }
        if ($private) {
            $res->headers['Cache-Control'] = 'private, no-store, max-age=0';
            $res->headers['Pragma'] = 'no-cache';
        } else {
            $res->headers['Cache-Control'] ??= 'public, max-age=15';
        }
        // no-transform: stops proxies/CDNs (e.g. Cloudflare Web Analytics, Rocket Loader,
        // email obfuscation) from injecting third-party scripts that the CSP would block.
        if (stripos($res->headers['Cache-Control'], 'no-transform') === false) {
            $res->headers['Cache-Control'] .= ', no-transform';
        }
        if (!headers_sent()) {
            header_remove('X-Powered-By');
        }
    }
}
