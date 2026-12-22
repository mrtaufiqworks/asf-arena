<?php
declare(strict_types=1);

namespace App\Core;

/**
 * JSON-lines application log in storage/logs (outside the web root).
 * Values for sensitive keys are redacted; MyKad-like digit runs are masked.
 */
final class Logger
{
    private const SENSITIVE = ['password', 'pass', 'otp', 'code', 'token', 'secret', 'mykad', 'ic', 'phone', 'email', 'key', 'authorization', 'cookie', 'spm_no', 'emergency', 'health'];

    public static function log(string $level, string $message, array $context = []): void
    {
        $dir = Config::storage('logs');
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $line = json_encode([
            'ts' => gmdate('c'),
            'level' => $level,
            'msg' => self::scrub($message),
            'ctx' => self::redact($context),
            'rid' => \App\Core\Ctx::$v['ASF_REQUEST_ID'] ?? null,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        @file_put_contents($dir . '/app-' . gmdate('Y-m-d') . '.log', $line . "\n", FILE_APPEND | LOCK_EX);
    }

    public static function error(string $m, array $c = []): void { self::log('error', $m, $c); }
    public static function warning(string $m, array $c = []): void { self::log('warning', $m, $c); }
    public static function info(string $m, array $c = []): void { self::log('info', $m, $c); }
    public static function security(string $m, array $c = []): void { self::log('security', $m, $c); }

    public static function redact(array $data): array
    {
        $out = [];
        foreach ($data as $k => $v) {
            $lk = strtolower((string)$k);
            $hit = false;
            foreach (self::SENSITIVE as $s) {
                if (str_contains($lk, $s)) {
                    $hit = true;
                    break;
                }
            }
            if ($hit) {
                $out[$k] = '[redacted]';
            } elseif (is_array($v)) {
                $out[$k] = self::redact($v);
            } elseif (is_string($v)) {
                $out[$k] = self::scrub($v);
            } else {
                $out[$k] = $v;
            }
        }
        return $out;
    }

    public static function scrub(string $s): string
    {
        // Mask 12-digit MyKad-like sequences (with or without hyphens) and e-mail addresses.
        $s = preg_replace('/\b\d{6}-?\d{2}-?\d{4}\b/', '[mykad]', $s) ?? $s;
        $s = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $s) ?? $s;
        return mb_substr($s, 0, 2000);
    }
}
