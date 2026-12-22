<?php
declare(strict_types=1);
/** Shared bootstrap for command-line scripts. Refuses to run over HTTP. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap/app.php';

function cli_opt(string $name, ?string $default = null): ?string
{
    global $argv;
    foreach ($argv as $a) {
        if ($a === '--' . $name) {
            return '1';
        }
        if (str_starts_with($a, '--' . $name . '=')) {
            return substr($a, strlen($name) + 3);
        }
    }
    return $default;
}

function cli_out(string $msg): void
{
    fwrite(STDOUT, $msg . PHP_EOL);
}

function cli_fail(string $msg, int $code = 1): never
{
    fwrite(STDERR, 'ERROR: ' . $msg . PHP_EOL);
    exit($code);
}
