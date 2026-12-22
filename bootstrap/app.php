<?php
declare(strict_types=1);

/**
 * ASF ARENA bootstrap. Loaded by public/index.php, scripts/*.php and tests.
 * No runtime Composer dependencies are required.
 */

define('ASF_BASE', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'App\\', 4) !== 0) {
        return;
    }
    // Small helper classes that share a file with their facade.
    static $map = [
        'App\\Integrations\\VaultDriver' => 'Integrations/Vault.php',
        'App\\Integrations\\LocalVaultDriver' => 'Integrations/Vault.php',
        'App\\Integrations\\SheetsVaultDriver' => 'Integrations/Vault.php',
        'App\\Integrations\\DocumentStoreDriver' => 'Integrations/DocumentStore.php',
        'App\\Integrations\\LocalDocumentDriver' => 'Integrations/DocumentStore.php',
        'App\\Integrations\\DriveDocumentDriver' => 'Integrations/DocumentStore.php',
    ];
    $file = isset($map[$class]) ? ASF_BASE . '/app/' . $map[$class] : ASF_BASE . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

require ASF_BASE . '/app/Core/Exceptions.php';
require ASF_BASE . '/app/Helpers/functions.php';

\App\Core\Env::load(getenv('ASF_ENV_FILE') ?: ASF_BASE . '/.env');
date_default_timezone_set('UTC'); // storage is UTC; display uses Asia/Kuala_Lumpur
mb_internal_encoding('UTF-8');

\App\Core\ErrorHandler::register();
