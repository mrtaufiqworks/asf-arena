<?php
declare(strict_types=1);
/**
 * Key management (keys live OUTSIDE public_html, file mode 0600).
 *   php scripts/keygen.php                     # create keyring at KEYRING_PATH (refuses to overwrite)
 *   php scripts/keygen.php --rotate=enc|doc    # add a new current key version (old versions kept for decryption)
 *   php scripts/keygen.php --vapid             # create VAPID key pair for Web Push
 *   php scripts/keygen.php --check             # validate the keyring (prints NO key material)
 * Back up the keyring separately from database backups (e.g. offline password manager).
 */
require __DIR__ . '/_cli.php';

use App\Core\Config;
use App\Integrations\WebPush;
use App\Security\Keyring;

$path = Config::keyringPath();
if (str_starts_with(realpath(dirname($path)) ?: dirname($path), realpath(Config::publicPath()) ?: '/nonexistent-public')) {
    cli_fail('KEYRING_PATH must not be inside the public web root.');
}

if (cli_opt('check')) {
    $k = Keyring::instance();
    foreach (['enc', 'doc', 'fp'] as $r) {
        cli_out(sprintf('%-4s current version: %d', $r, $k->current($r)));
    }
    $perm = substr(sprintf('%o', fileperms($path)), -4);
    cli_out('file mode: ' . $perm . ($perm !== '0600' && $perm !== '0400' ? '  (WARNING: should be 0600)' : ''));
    exit(0);
}

if ($ring = cli_opt('rotate')) {
    if ($ring === 'fp') {
        cli_fail('The MyKad fingerprint key cannot be rotated in place: identities are matched by HMAC fingerprint and the raw MyKad is not stored in MySQL. Rotation needs a planned re-index from the Private Vault (see docs/SECURITY_CHECKLIST.md, "Key rotation").');
    }
    if (!in_array($ring, ['enc', 'doc'], true)) {
        cli_fail('Ring must be enc or doc');
    }
    $data = json_decode((string)file_get_contents($path), true) ?: cli_fail('Keyring unreadable');
    copy($path, $path . '.bak-' . gmdate('YmdHis'));
    $data = Keyring::rotate($data, $ring);
    file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT), LOCK_EX);
    chmod($path, 0600);
    cli_out("Rotated '$ring' to version " . $data[$ring]['current'] . '. Old versions remain for decryption.');
    cli_out('Existing ciphertext stays readable. New data uses the new version; re-encryption of old rows is optional.');
    exit(0);
}

if (cli_opt('vapid')) {
    $dir = dirname($path);
    $k = WebPush::generateKeys();
    $pem = $dir . '/vapid-private.pem';
    if (is_file($pem)) {
        cli_fail("$pem already exists.");
    }
    file_put_contents($pem, $k['private_pem']);
    chmod($pem, 0600);
    cli_out('VAPID private key written to ' . $pem);
    cli_out('Add to .env:');
    cli_out('VAPID_PUBLIC_KEY=' . $k['public_b64url']);
    cli_out('VAPID_PRIVATE_KEY_FILE=' . $pem);
    exit(0);
}

if (is_file($path)) {
    cli_fail("Keyring already exists at $path. Refusing to overwrite (data would become unreadable).");
}
@mkdir(dirname($path), 0700, true);
file_put_contents($path, json_encode(Keyring::generate(), JSON_PRETTY_PRINT), LOCK_EX);
chmod($path, 0600);
cli_out("Keyring created at $path (mode 0600).");
cli_out('IMPORTANT: back up this file securely and separately. Without it, encrypted data cannot be recovered.');
