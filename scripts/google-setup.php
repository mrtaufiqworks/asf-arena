<?php
declare(strict_types=1);
/**
 * Create the Google resources used by ASF ARENA, owned by the connected account and
 * accessible under the app's limited scopes (spreadsheets + drive.file):
 *   1) Connect Google first: Admin → System → "Connect Google account" (OAuth), or configure a service account.
 *   2) php scripts/google-setup.php            # creates the vault spreadsheet and the documents folder if not configured
 *   3) Copy the printed IDs into .env (GOOGLE_SHEETS_VAULT_ID, GOOGLE_DRIVE_FOLDER_ID), then run again to initialise tabs.
 *   php scripts/google-setup.php --check       # verify access only
 * Use DIFFERENT resources for Testing and Production (run this once per environment).
 */
require __DIR__ . '/_cli.php';

use App\Core\Config;
use App\Core\Env;
use App\Integrations\GoogleAuth;
use App\Integrations\HttpClient;
use App\Integrations\SheetsVaultDriver;

if (!GoogleAuth::isConfigured()) {
    cli_fail('Google is not connected. Set GOOGLE_CLIENT_ID/SECRET in .env and use Admin → System → Connect Google account (or configure a service account).');
}
$token = GoogleAuth::accessToken();
$env = strtoupper(Config::env());
$json = function (string $method, string $url, ?array $body = null) use ($token): array {
    $r = HttpClient::request($method, $url, ['Authorization: Bearer ' . $token, 'Content-Type: application/json'], $body !== null ? json_encode($body) : null);
    if ($r['status'] >= 300) {
        cli_fail("$method $url failed with HTTP {$r['status']}");
    }
    return json_decode($r['body'], true) ?: [];
};

$sheet = (string)Env::get('GOOGLE_SHEETS_VAULT_ID', '');
$folder = (string)Env::get('GOOGLE_DRIVE_FOLDER_ID', '');
if (cli_opt('check')) {
    cli_out($sheet ? 'Vault spreadsheet: ' . ($json('GET', "https://sheets.googleapis.com/v4/spreadsheets/$sheet?fields=spreadsheetId")['spreadsheetId'] ?? '?') . ' OK' : 'Vault spreadsheet: NOT CONFIGURED');
    cli_out($folder ? 'Documents folder: ' . ($json('GET', "https://www.googleapis.com/drive/v3/files/$folder?fields=id,trashed")['id'] ?? '?') . ' OK' : 'Documents folder: NOT CONFIGURED');
    exit(0);
}
if ($sheet === '') {
    $s = $json('POST', 'https://sheets.googleapis.com/v4/spreadsheets', ['properties' => ['title' => "ASF ARENA Private Vault ($env) — encrypted, do not edit"]]);
    cli_out('Created vault spreadsheet. Add to .env:  GOOGLE_SHEETS_VAULT_ID=' . $s['spreadsheetId']);
}
if ($folder === '') {
    $f = $json('POST', 'https://www.googleapis.com/drive/v3/files?fields=id', ['name' => "ASF ARENA Documents ($env) — encrypted", 'mimeType' => 'application/vnd.google-apps.folder']);
    cli_out('Created documents folder. Add to .env:  GOOGLE_DRIVE_FOLDER_ID=' . $f['id']);
}
if ($sheet !== '') {
    (new SheetsVaultDriver())->initialise();
    cli_out('Vault tabs and header rows initialised.');
}
cli_out('Do not share the spreadsheet or folder with anyone. All cells and files are ciphertext.');
