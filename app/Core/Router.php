<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Router with per-route middleware. Route parameters are constrained:
 * {id} digits, {pid} public ULID-style ids, {token} url-safe tokens, {slug}.
 */
final class Router
{
    private array $routes = [];
    private array $groupStack = [];

    private const PATTERNS = [
        'id' => '\d{1,12}',
        'pid' => '[0-9A-HJKMNP-TV-Z]{26}',
        'token' => '[A-Za-z0-9_-]{20,100}',
        'slug' => '[a-z0-9-]{1,60}',
        'year' => '\d{4}',
        'code' => '[A-Za-z0-9_-]{1,40}',
    ];

    public function group(array $middleware, callable $fn, string $prefix = ''): void
    {
        $this->groupStack[] = ['mw' => $middleware, 'prefix' => $prefix];
        $fn($this);
        array_pop($this->groupStack);
    }

    public function get(string $path, array $handler, array $mw = []): void { $this->add(['GET', 'HEAD'], $path, $handler, $mw); }
    public function post(string $path, array $handler, array $mw = []): void { $this->add(['POST'], $path, $handler, $mw); }

    public function add(array $methods, string $path, array $handler, array $mw = []): void
    {
        $prefix = '';
        $stackMw = [];
        foreach ($this->groupStack as $g) {
            $prefix .= $g['prefix'];
            $stackMw = array_merge($stackMw, $g['mw']);
        }
        $full = rtrim($prefix . $path, '/') ?: '/';
        $regex = preg_replace_callback('/\{([a-z]+)\}/', function ($m) {
            $p = self::PATTERNS[$m[1]] ?? '[^/]+';
            return '(?P<' . $m[1] . '>' . $p . ')';
        }, $full);
        $this->routes[] = ['methods' => $methods, 'path' => $full, 'regex' => '#^' . $regex . '$#', 'handler' => $handler, 'mw' => array_merge($stackMw, $mw)];
    }

    /** @return array{0:array,1:array}|null|string  route + params, null (404) or 'METHOD' (405) */
    public function match(string $method, string $path): array|string|null
    {
        $methodMismatch = false;
        foreach ($this->routes as $r) {
            if (preg_match($r['regex'], $path, $m)) {
                if (!in_array($method, $r['methods'], true)) {
                    $methodMismatch = true;
                    continue;
                }
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                return [$r, $params];
            }
        }
        return $methodMismatch ? 'METHOD' : null;
    }

    public function routes(): array { return $this->routes; }
}
