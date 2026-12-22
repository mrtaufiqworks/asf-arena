<?php
declare(strict_types=1);

/**
 * ASF ARENA front controller. On Namecheap/cPanel this file (and the rest of
 * /public) is copied into public_html; the application itself lives OUTSIDE
 * public_html. Set ASF_APP_ROOT below (or the environment variable) if the
 * application folder is not the parent of this directory.
 */

// PHP built-in development server: let it serve existing static files directly.
if (PHP_SAPI === 'cli-server') {
    $f = __DIR__ . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if ($f !== __DIR__ . '/' && is_file($f) && !str_ends_with($f, '.php')) {
        return false;
    }
}

$appRoot = getenv('ASF_APP_ROOT') ?: dirname(__DIR__);
if (!is_file($appRoot . '/bootstrap/app.php')) {
    // Typical cPanel layout: /home/USER/asf_arena (app) + /home/USER/public_html (this file)
    $guess = dirname(__DIR__) . '/asf_arena';
    $appRoot = is_file($guess . '/bootstrap/app.php') ? $guess : $appRoot;
}
require $appRoot . '/bootstrap/app.php';

$router = new App\Core\Router();
(require ASF_BASE . '/routes/web.php')($router);
$kernel = new App\Core\Kernel($router);
$kernel->handle(App\Core\Request::capture())->send();
