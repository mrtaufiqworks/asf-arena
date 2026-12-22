<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\I18n;

/** HTML-escape for element content and quoted attributes. */
function e(mixed $v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

function t(string $key, array $params = []): string
{
    return I18n::get($key, $params);
}

function locale(): string
{
    return I18n::locale();
}

function now_utc(): string
{
    return gmdate('Y-m-d H:i:s');
}

function now_ms(): int
{
    return (int)floor(microtime(true) * 1000);
}

/** Format a UTC 'Y-m-d H:i:s' as Malaysia time. */
function kl(?string $utc, string $fmt = 'd M Y, H:i'): string
{
    if (!$utc) {
        return '—';
    }
    try {
        $d = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
        return $d->setTimezone(new DateTimeZone(Config::timezone()))->format($fmt);
    } catch (Throwable) {
        return '—';
    }
}

/** For <input type="datetime-local"> values. */
function kl_input(?string $utc): string
{
    return $utc ? kl($utc, 'Y-m-d\TH:i') : '';
}

/** Malaysia local date-time string -> UTC 'Y-m-d H:i:s' (null if invalid). */
function kl_to_utc(string $local): ?string
{
    $local = str_replace('T', ' ', trim($local));
    foreach (['Y-m-d H:i:s', 'Y-m-d H:i'] as $f) {
        $d = DateTimeImmutable::createFromFormat('!' . $f, $local, new DateTimeZone(Config::timezone()));
        if ($d && $d->format($f) === $local) {
            return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        }
    }
    return null;
}

/** Today's date in Malaysia. */
function kl_today(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone(Config::timezone())))->format('Y-m-d');
}

function money_rm(int|string|null $sen): string
{
    $sen = (int)$sen;
    $neg = $sen < 0;
    $sen = abs($sen);
    return ($neg ? '-' : '') . 'RM' . number_format(intdiv($sen, 100)) . '.' . str_pad((string)($sen % 100), 2, '0', STR_PAD_LEFT);
}

function money_input(int|string|null $sen): string
{
    $sen = (int)$sen;
    return intdiv($sen, 100) . '.' . str_pad((string)($sen % 100), 2, '0', STR_PAD_LEFT);
}

/** 26-char, Crockford base32, time-ordered, cryptographically random identifier. */
function ulid(): string
{
    static $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
    $time = (int)floor(microtime(true) * 1000);
    $out = '';
    for ($i = 9; $i >= 0; $i--) {
        $out = $alphabet[$time % 32] . $out;
        $time = intdiv($time, 32);
    }
    $rand = random_bytes(10);
    $bits = '';
    foreach (str_split($rand) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alphabet[bindec($chunk)];
    }
    return $out;
}

/** URL-safe random token. */
function random_token(int $bytes = 32): string
{
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
}

function asset(string $path): string
{
    $file = Config::publicPath('assets/' . ltrim($path, '/'));
    $v = is_file($file) ? substr(md5((string)filemtime($file)), 0, 8) : '1';
    return '/assets/' . ltrim($path, '/') . '?v=' . $v;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Cloudflare Turnstile widget (empty string when not configured). */
function turnstile_field(string $class = ''): string
{
    if (!\App\Security\Turnstile::enabled()) {
        return '';
    }
    return \App\Core\View::partial('partials/turnstile', [
        'tsClass' => $class,
        'tsKey' => \App\Security\Turnstile::siteKey(),
        'tsLang' => \App\Core\I18n::locale() === 'en' ? 'en' : 'ms',
    ]);
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][$type] = $message;
}

function flash_old(array $input): void
{
    $safe = [];
    foreach ($input as $k => $v) {
        if (is_string($v) && !preg_match('/pass|mykad|otp|code|_csrf|token|turnstile|ic_no/i', (string)$k)) {
            $safe[$k] = mb_substr($v, 0, 500);
        }
    }
    $_SESSION['old'] = $safe;
}

function flash_errors(array $errors, array $input = []): void
{
    $_SESSION['errors'] = $errors;
    flash_old($input);
    $_SESSION['flash']['error'] = t('err.validation');
}

function take_flash(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    foreach ($f as $k => $v) {
        if (is_string($v) && preg_match('/^[a-z_]+\.[a-z0-9_.]+$/', $v)) {
            $f[$k] = t($v);
        }
    }
    return $f;
}

function old(string $key, mixed $default = ''): string
{
    return (string)(\App\Core\Ctx::$v['ASF_OLD'][$key] ?? $default);
}

function field_error(string $key): string
{
    $errs = \App\Core\Ctx::$v['ASF_ERRORS'][$key] ?? [];
    return $errs ? '<p class="field-error" role="alert">' . e(implode(' ', $errs)) . '</p>' : '';
}

function safe_back(\App\Core\Request $req): string
{
    $ref = (string)($req->header('Referer') ?? '');
    if ($ref !== '') {
        $p = parse_url($ref);
        $host = strtolower((string)preg_replace('/:\d+$/', '', (string)($req->server['HTTP_HOST'] ?? Config::host())));
        if (strtolower((string)($p['host'] ?? '')) === $host) {
            $path = ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
            if (preg_match('#^/(?![/\\\\])#', $path)) {
                return $path;
            }
        }
    }
    if ($req->method === 'GET') {
        // Never send a failed GET back to itself (that loops forever); go to the user's home page.
        return home_path();
    }
    // POST without a usable Referer: return to the same URL if it is also a page
    // (e.g. /signup), otherwise to the parent resource (action URLs only accept POST).
    $router = \App\Core\Ctx::$v['ASF_ROUTER'] ?? null;
    if ($router instanceof \App\Core\Router && is_array($router->match('GET', $req->path))) {
        return $req->path;
    }
    $parent = rtrim(dirname($req->path), '/');
    return $parent !== '' && $parent !== '.' ? $parent : '/';
}

function current_user(): ?array
{
    return \App\Services\AuthService::user();
}

function can(string $permission): bool
{
    $u = current_user();
    return $u !== null && \App\Services\PermissionService::has($u, $permission);
}

function setting(string $key, mixed $default = null): mixed
{
    return \App\Services\SettingsService::get($key, $default);
}

function mask_email(string $email): string
{
    if (!str_contains($email, '@')) {
        return '***';
    }
    [$u, $d] = explode('@', $email, 2);
    return mb_substr($u, 0, 1) . str_repeat('•', max(2, min(6, mb_strlen($u) - 1))) . '@' . $d;
}

function mask_phone(string $phone): string
{
    $d = preg_replace('/\D/', '', $phone) ?? '';
    return strlen($d) >= 4 ? substr($d, 0, 3) . '-•••' . substr($d, -3) : '•••';
}

function status_badge(string $status): string
{
    $map = [
        'approved' => 'ok', 'active' => 'ok', 'eligible' => 'ok', 'finalized' => 'ok', 'confirmed' => 'ok', 'verified' => 'ok', 'paid' => 'ok', 'upheld' => 'ok', 'published' => 'ok', 'locked' => 'ok', 'served' => 'muted',
        'pending' => 'warn', 'submitted' => 'warn', 'pending_approval' => 'warn', 'pending_verification' => 'warn', 'awaiting_result' => 'warn', 'awaiting_lineup' => 'warn', 'waitlisted' => 'warn', 'under_review' => 'warn', 'captain_confirmed' => 'warn', 'pending_sync' => 'warn', 'outstanding' => 'warn', 'open' => 'info',
        'rejected' => 'bad', 'ineligible' => 'bad', 'suspended' => 'bad', 'cancelled' => 'bad', 'disputed' => 'bad', 'withdrawn' => 'bad', 'disqualified' => 'bad', 'removed' => 'muted', 'abandoned' => 'bad', 'interrupted' => 'bad', 'sent_off' => 'bad',
        'first_half' => 'live', 'second_half' => 'live', 'half_time' => 'live', 'penalty_shootout' => 'live', 'live' => 'live',
    ];
    $cls = $map[$status] ?? 'muted';
    return '<span class="badge badge-' . $cls . '">' . e(t('status.' . $status)) . '</span>';
}

function json_attr(mixed $data): string
{
    return e(json_encode($data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE));
}

function icon(string $name, string $class = ''): string
{
    return '<svg class="icon ' . e($class) . '" aria-hidden="true" focusable="false"><use href="/assets/img/icons.svg#' . e($name) . '"></use></svg>';
}

function ip_hash(string $ip): string
{
    return hash_hmac('sha256', $ip, \App\Security\Keyring::instance()->key('fp_ip'));
}

/** Landing page for the signed-in user's role ("/" for visitors). */
function home_path(): string
{
    $u = \App\Services\AuthService::user();
    return match ($u['role'] ?? null) {
        'captain' => '/captain',
        'marshal' => '/marshal',
        'admin', 'super_admin' => '/admin',
        default => '/',
    };
}
