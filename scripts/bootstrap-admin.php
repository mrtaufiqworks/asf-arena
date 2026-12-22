<?php
declare(strict_types=1);
/**
 * Create the FIRST Super Admin. There is no default password: a one-time invitation
 * link (valid 30 minutes) is printed; the Super Admin sets a password and MFA.
 * Disabled automatically once any Super Admin exists.
 *   php scripts/bootstrap-admin.php --name="FULL NAME" --email=admin@example.com
 */
require __DIR__ . '/_cli.php';

use App\Services\AccountService;

$name = trim((string)cli_opt('name', ''));
$email = strtolower(trim((string)cli_opt('email', '')));
if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    cli_fail('Usage: php scripts/bootstrap-admin.php --name="FULL NAME" --email=you@example.com');
}
try {
    $link = AccountService::bootstrapSuperAdmin($name, $email);
} catch (\RuntimeException $e) {
    cli_fail($e->getMessage());
}
cli_out('Super Admin created. Open this one-time link within 30 minutes to set the password:');
cli_out($link);
cli_out('After signing in you will be required to enable MFA.');
