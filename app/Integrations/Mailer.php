<?php
declare(strict_types=1);

namespace App\Integrations;

use App\Core\Config;
use App\Core\Env;

/**
 * Minimal SMTP client (implicit TLS on 465 or STARTTLS on 587, AUTH LOGIN).
 * Uses the hosting provider's mailbox (no paid service).
 * MAIL_DRIVER=file writes .eml files to storage/mail — testing only; refused in production.
 */
final class Mailer
{
    /** @var array<int,array> captured messages when MAIL_DRIVER=memory (tests) */
    public static array $memory = [];

    public static function send(string $to, string $subject, string $text, ?string $html = null): void
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to . $subject)) {
            throw new \InvalidArgumentException('Invalid mail header');
        }
        $driver = Env::get('MAIL_DRIVER', 'smtp');
        if ($driver !== 'smtp' && Config::isProduction()) {
            throw new \RuntimeException('Non-SMTP mail driver is not permitted in production');
        }
        $from = (string)Env::get('MAIL_FROM', 'no-reply@example.com');
        $fromName = (string)Env::get('MAIL_FROM_NAME', 'ASF ARENA');
        $msg = self::build($from, $fromName, $to, $subject, $text, $html);
        if ($driver === 'memory') {
            self::$memory[] = ['to' => $to, 'subject' => $subject, 'text' => $text];
            return;
        }
        if ($driver === 'file') {
            $dir = Config::storage('mail');
            @mkdir($dir, 0700, true);
            file_put_contents($dir . '/' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.eml', $msg);
            return;
        }
        self::smtp($from, $to, $msg);
    }

    private static function build(string $from, string $fromName, string $to, string $subject, string $text, ?string $html): string
    {
        $b = 'b' . bin2hex(random_bytes(12));
        $h = [
            'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
            'From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . (substr(strrchr($from, '@') ?: '@example.com', 1)) . '>',
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated',
        ];
        if ($html === null) {
            $h[] = 'Content-Type: text/plain; charset=UTF-8';
            $h[] = 'Content-Transfer-Encoding: base64';
            return implode("\r\n", $h) . "\r\n\r\n" . chunk_split(base64_encode($text));
        }
        $h[] = 'Content-Type: multipart/alternative; boundary="' . $b . '"';
        return implode("\r\n", $h) . "\r\n\r\n--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($text))
            . "--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$b--\r\n";
    }

    private static function smtp(string $from, string $to, string $msg): void
    {
        $host = (string)Env::get('SMTP_HOST', '');
        $port = Env::int('SMTP_PORT', 465);
        $secure = Env::get('SMTP_SECURE', $port === 465 ? 'ssl' : 'tls');
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
        $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new \RuntimeException('SMTP connect failed');
        }
        stream_set_timeout($fp, 20);
        $read = function () use ($fp): string {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $data;
        };
        $cmd = function (string $c, array $expect) use ($fp, $read): string {
            fwrite($fp, $c . "\r\n");
            $r = $read();
            if (!in_array((int)substr($r, 0, 3), $expect, true)) {
                throw new \RuntimeException('SMTP error ' . substr($r, 0, 3));
            }
            return $r;
        };
        try {
            $read();
            $ehloHost = Config::host() ?: 'localhost';
            $cmd('EHLO ' . $ehloHost, [250]);
            if ($secure === 'tls') {
                $cmd('STARTTLS', [220]);
                if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                    throw new \RuntimeException('STARTTLS failed');
                }
                $cmd('EHLO ' . $ehloHost, [250]);
            }
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode((string)Env::get('SMTP_USER')), [334]);
            $cmd(base64_encode((string)Env::get('SMTP_PASS')), [235]);
            $cmd('MAIL FROM:<' . $from . '>', [250]);
            $cmd('RCPT TO:<' . $to . '>', [250, 251]);
            $cmd('DATA', [354]);
            $body = preg_replace('/^\./m', '..', $msg);
            $cmd($body . "\r\n.", [250]);
            $cmd('QUIT', [221]);
        } finally {
            fclose($fp);
        }
    }
}
