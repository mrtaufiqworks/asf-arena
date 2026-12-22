<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    public string $method;
    public string $path;
    public array $query;
    public array $body;
    public array $files;
    public array $server;
    public array $cookies;
    public array $params = [];
    public array $attributes = [];
    public string $id;
    private ?array $json = null;

    public function __construct(array $server, array $query, array $post, array $files, array $cookies, ?string $rawBody = null)
    {
        $this->server = $server;
        $this->method = strtoupper($server['REQUEST_METHOD'] ?? 'GET');
        $uri = $server['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path = '/' . trim(rawurldecode($path), '/');
        // Reject traversal / NUL / control characters in the path outright.
        if (preg_match('#(\.\.|\x00|[\x00-\x1F])#', $path)) {
            $path = '/__invalid__';
        }
        $this->path = $path;
        $this->query = $query;
        $this->files = $files;
        $this->cookies = $cookies;
        $ct = $server['CONTENT_TYPE'] ?? '';
        if (str_starts_with($ct, 'application/json')) {
            $raw = $rawBody ?? (string)file_get_contents('php://input', false, null, 0, 1_048_576);
            $decoded = json_decode($raw, true, 32);
            $this->json = is_array($decoded) ? $decoded : [];
            $this->body = $this->json;
        } else {
            $this->body = $post;
        }
        $this->id = bin2hex(random_bytes(16));
    }

    public static function capture(): self
    {
        return new self($_SERVER, $_GET, $_POST, $_FILES, $_COOKIE);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function str(string $key, string $default = ''): string
    {
        $v = $this->input($key, $default);
        return is_scalar($v) ? trim((string)$v) : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $v = $this->input($key);
        return (is_scalar($v) && preg_match('/^-?\d{1,12}$/', (string)$v)) ? (int)$v : $default;
    }

    public function only(array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            if (array_key_exists($k, $this->body)) {
                $out[$k] = $this->body[$k];
            }
        }
        return $out;
    }

    public function file(string $key): ?array
    {
        $f = $this->files[$key] ?? null;
        if (!is_array($f) || !isset($f['error']) || is_array($f['error'])) {
            return null;
        }
        return $f['error'] === UPLOAD_ERR_NO_FILE ? null : $f;
    }

    /** Normalised list for <input type=file multiple name="x[]">. */
    public function fileList(string $key): array
    {
        $f = $this->files[$key] ?? null;
        if (!is_array($f) || !isset($f['name'])) {
            return [];
        }
        if (!is_array($f['name'])) {
            return $f['error'] === UPLOAD_ERR_NO_FILE ? [] : [$f];
        }
        $out = [];
        foreach ($f['name'] as $i => $n) {
            if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = ['name' => $n, 'type' => $f['type'][$i] ?? '', 'tmp_name' => $f['tmp_name'][$i] ?? '', 'error' => $f['error'][$i], 'size' => $f['size'][$i] ?? 0];
        }
        return $out;
    }

    public function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return $this->server[$key] ?? null;
    }

    public function ip(): string
    {
        $peer = $this->server['REMOTE_ADDR'] ?? '0.0.0.0';
        $hdr = Config::trustedProxyHeader();
        if ($hdr) {
            $trusted = array_filter(array_map('trim', explode(',', (string)Env::get('TRUSTED_PROXIES', ''))));
            foreach ($trusted as $cidr) {
                if (\App\Helpers\Net::inCidr($peer, $cidr)) {
                    $fwd = $this->header($hdr);
                    if ($fwd && filter_var($fwd, FILTER_VALIDATE_IP)) {
                        return $fwd;
                    }
                }
            }
        }
        return $peer;
    }

    public function userAgent(): string
    {
        return substr((string)($this->server['HTTP_USER_AGENT'] ?? ''), 0, 255);
    }

    public function isHttps(): bool
    {
        return (!empty($this->server['HTTPS']) && $this->server['HTTPS'] !== 'off') || (($this->server['SERVER_PORT'] ?? '') === '443');
    }

    public function wantsJson(): bool
    {
        return str_starts_with($this->path, '/api/') || str_contains((string)$this->header('Accept'), 'application/json');
    }

    public function isWrite(): bool
    {
        return !in_array($this->method, ['GET', 'HEAD', 'OPTIONS'], true);
    }
}
