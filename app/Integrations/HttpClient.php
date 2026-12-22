<?php
declare(strict_types=1);

namespace App\Integrations;

/**
 * Outbound HTTPS client restricted to an allowlist of hosts (SSRF protection).
 * Retries 429/5xx with exponential backoff and jitter.
 */
final class HttpClient
{
    public const ALLOWED_HOSTS = [
        'oauth2.googleapis.com', 'challenges.cloudflare.com', 'sheets.googleapis.com', 'www.googleapis.com', 'accounts.google.com',
        // Web Push services (endpoint hosts used by browsers)
        'fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com', 'wns2-par02p.notify.windows.com',
    ];

    /** @return array{status:int,body:string,headers:array} */
    public static function request(string $method, string $url, array $headers = [], ?string $body = null, int $retries = 3, int $timeout = 20): array
    {
        $parts = parse_url($url);
        $host = strtolower((string)($parts['host'] ?? ''));
        $okHost = in_array($host, self::ALLOWED_HOSTS, true) || str_ends_with($host, '.notify.windows.com') || str_ends_with($host, '.push.apple.com');
        if (($parts['scheme'] ?? '') !== 'https' || !$okHost) {
            throw new \RuntimeException('Outbound host not allowed');
        }
        $attempt = 0;
        while (true) {
            $attempt++;
            $ch = curl_init($url);
            $respHeaders = [];
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$respHeaders) {
                    $p = explode(':', $line, 2);
                    if (count($p) === 2) {
                        $respHeaders[strtolower(trim($p[0]))] = trim($p[1]);
                    }
                    return strlen($line);
                },
            ]);
            if ($body !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            }
            $resp = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = curl_error($ch);
            unset($ch); // curl_close() is a no-op since PHP 8.0 and deprecated in 8.5
            $retryable = $resp === false || $status === 429 || $status >= 500;
            if (!$retryable || $attempt > $retries) {
                if ($resp === false) {
                    throw new \RuntimeException('HTTP transport error: ' . substr($err, 0, 120));
                }
                return ['status' => $status, 'body' => (string)$resp, 'headers' => $respHeaders];
            }
            usleep((int)(min(8, 2 ** ($attempt - 1)) * 1_000_000 * (0.5 + mt_rand() / mt_getrandmax() / 2)));
        }
    }
}
