<?php
declare(strict_types=1);

namespace App\Integrations;

use App\Core\Config;
use App\Core\Env;
use App\Security\Crypto;

/**
 * Private Data Vault facade. Every field is encrypted with AES-256-GCM
 * (AAD = "vault:<collection>:<ref>:<field>") BEFORE it leaves the server, so the
 * Google Sheet only ever contains ciphertext. Drivers:
 *   google — Google Sheets (production and the testing Google project)
 *   local  — encrypted JSON files under storage/private (automated tests / offline dev)
 */
final class Vault
{
    public const COLLECTIONS = [
        'identity' => ['mykad', 'email', 'phone'],
        'registration' => ['spm_no', 'emergency_name', 'emergency_phone', 'health_declaration', 'health_notes', 'email', 'phone'],
        'account' => ['email', 'phone'],
        'team' => ['manager_phone'],
    ];

    private static ?VaultDriver $driver = null;

    public static function driver(): VaultDriver
    {
        if (self::$driver === null) {
            $d = Env::get('VAULT_DRIVER', 'google');
            if ($d === 'local' && Config::isProduction()) {
                throw new \RuntimeException('Local vault driver is not permitted in production');
            }
            self::$driver = $d === 'local' ? new LocalVaultDriver(Config::storage('private/vault')) : new SheetsVaultDriver();
        }
        return self::$driver;
    }

    public static function setDriver(?VaultDriver $d): void { self::$driver = $d; }

    /** Encrypt allowed fields for transport/storage. */
    public static function seal(string $collection, string $ref, array $fields): array
    {
        $allowed = self::COLLECTIONS[$collection] ?? throw new \InvalidArgumentException('collection');
        $out = [];
        foreach ($fields as $k => $v) {
            if (!in_array($k, $allowed, true)) {
                throw new \InvalidArgumentException('field ' . $k);
            }
            $out[$k] = $v === null ? null : Crypto::encrypt((string)$v, "vault:$collection:$ref:$k");
        }
        return $out;
    }

    public static function put(string $collection, string $ref, array $plainFields): void
    {
        self::driver()->put($collection, $ref, self::seal($collection, $ref, $plainFields));
    }

    public static function putSealed(string $collection, string $ref, array $sealed): void
    {
        self::driver()->put($collection, $ref, $sealed);
    }

    /** @return array<string,string|null>|null */
    public static function get(string $collection, string $ref): ?array
    {
        $sealed = self::driver()->get($collection, $ref);
        if ($sealed === null) {
            return null;
        }
        $out = [];
        foreach ($sealed as $k => $v) {
            $out[$k] = ($v === null || $v === '') ? null : Crypto::decrypt((string)$v, "vault:$collection:$ref:$k");
        }
        return $out;
    }

    public static function delete(string $collection, string $ref): void
    {
        self::driver()->delete($collection, $ref);
    }

    public static function newRef(): string
    {
        return bin2hex(random_bytes(16));
    }
}

interface VaultDriver
{
    public function put(string $collection, string $ref, array $sealedFields): void;
    public function get(string $collection, string $ref): ?array;
    public function delete(string $collection, string $ref): void;
    public function health(): array;
}

final class LocalVaultDriver implements VaultDriver
{
    public function __construct(private string $dir)
    {
    }

    private function path(string $c, string $ref): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $ref) || !preg_match('/^[a-z]+$/', $c)) {
            throw new \InvalidArgumentException('ref');
        }
        return $this->dir . '/' . $c . '/' . substr($ref, 0, 2) . '/' . $ref . '.json';
    }

    public function put(string $collection, string $ref, array $sealedFields): void
    {
        if (Env::bool('VAULT_SIMULATE_OUTAGE')) {
            throw new \RuntimeException('Vault unavailable (simulated)');
        }
        $p = $this->path($collection, $ref);
        @mkdir(dirname($p), 0700, true);
        $existing = is_file($p) ? (json_decode((string)file_get_contents($p), true) ?: []) : [];
        file_put_contents($p, json_encode(array_merge($existing, $sealedFields)), LOCK_EX);
        @chmod($p, 0600);
    }

    public function get(string $collection, string $ref): ?array
    {
        if (Env::bool('VAULT_SIMULATE_OUTAGE')) {
            throw new \RuntimeException('Vault unavailable (simulated)');
        }
        $p = $this->path($collection, $ref);
        return is_file($p) ? (json_decode((string)file_get_contents($p), true) ?: []) : null;
    }

    public function delete(string $collection, string $ref): void
    {
        $p = $this->path($collection, $ref);
        if (is_file($p)) {
            $len = filesize($p);
            file_put_contents($p, random_bytes(max(1, (int)$len)));
            unlink($p);
        }
    }

    public function health(): array
    {
        return ['driver' => 'local', 'ok' => is_dir($this->dir) || @mkdir($this->dir, 0700, true)];
    }
}

/**
 * Google Sheets driver. One tab per collection; row layout: ref | updated_at | fields...
 * A local row index cache avoids scanning on every lookup; misses refresh it.
 */
final class SheetsVaultDriver implements VaultDriver
{
    private string $sheetId;

    public function __construct()
    {
        $this->sheetId = (string)Env::get('GOOGLE_SHEETS_VAULT_ID', '');
        if (!preg_match('/^[A-Za-z0-9_-]{20,80}$/', $this->sheetId)) {
            throw new \RuntimeException('GOOGLE_SHEETS_VAULT_ID not configured');
        }
    }

    private function api(string $method, string $path, ?array $body = null): array
    {
        $r = HttpClient::request($method, 'https://sheets.googleapis.com/v4/spreadsheets/' . $this->sheetId . $path, [
            'Authorization: Bearer ' . GoogleAuth::accessToken(),
            'Content-Type: application/json',
        ], $body !== null ? json_encode($body) : null);
        if ($r['status'] >= 300) {
            throw new \RuntimeException('Sheets API error ' . $r['status']);
        }
        return json_decode($r['body'], true) ?: [];
    }

    private function columns(string $c): array
    {
        return array_merge(['ref', 'updated_at'], Vault::COLLECTIONS[$c]);
    }

    private function indexFile(string $c): string
    {
        return Config::storage('cache/vault_index_' . Config::env() . '_' . $c . '.json');
    }

    private function findRow(string $c, string $ref, bool $refresh = false): ?int
    {
        $f = $this->indexFile($c);
        $idx = (!$refresh && is_file($f)) ? (json_decode((string)file_get_contents($f), true) ?: []) : null;
        if ($idx === null || !isset($idx[$ref])) {
            if (!$refresh && $idx !== null) {
                return $this->findRow($c, $ref, true);
            }
            $data = $this->api('GET', '/values/' . rawurlencode($c . '!A:A') . '?majorDimension=COLUMNS');
            $col = $data['values'][0] ?? [];
            $idx = [];
            foreach ($col as $i => $v) {
                if ($i > 0 && preg_match('/^[a-f0-9]{32}$/', (string)$v)) {
                    $idx[$v] = $i + 1;
                }
            }
            @mkdir(dirname($f), 0750, true);
            file_put_contents($f, json_encode($idx), LOCK_EX);
        }
        return $idx[$ref] ?? null;
    }

    public function put(string $collection, string $ref, array $sealedFields): void
    {
        $cols = $this->columns($collection);
        $row = $this->findRow($collection, $ref);
        $current = $row ? $this->readRow($collection, $row) : [];
        $merged = array_merge($current, $sealedFields, ['ref' => $ref, 'updated_at' => gmdate('c')]);
        $values = [array_map(fn($c) => (string)($merged[$c] ?? ''), $cols)];
        $lastCol = chr(ord('A') + count($cols) - 1);
        if ($row) {
            $this->api('PUT', '/values/' . rawurlencode("$collection!A$row:$lastCol$row") . '?valueInputOption=RAW', ['values' => $values]);
        } else {
            $this->api('POST', '/values/' . rawurlencode("$collection!A:$lastCol") . ':append?valueInputOption=RAW&insertDataOption=INSERT_ROWS', ['values' => $values]);
            @unlink($this->indexFile($collection));
        }
    }

    private function readRow(string $c, int $row): array
    {
        $cols = $this->columns($c);
        $lastCol = chr(ord('A') + count($cols) - 1);
        $d = $this->api('GET', '/values/' . rawurlencode("$c!A$row:$lastCol$row"));
        $vals = $d['values'][0] ?? [];
        $out = [];
        foreach ($cols as $i => $name) {
            $out[$name] = $vals[$i] ?? '';
        }
        return $out;
    }

    public function get(string $collection, string $ref): ?array
    {
        $row = $this->findRow($collection, $ref);
        if (!$row) {
            return null;
        }
        $r = $this->readRow($collection, $row);
        if (($r['ref'] ?? '') !== $ref) {
            $row = $this->findRow($collection, $ref, true);
            if (!$row) {
                return null;
            }
            $r = $this->readRow($collection, $row);
            if (($r['ref'] ?? '') !== $ref) {
                return null;
            }
        }
        unset($r['ref'], $r['updated_at']);
        return $r;
    }

    public function delete(string $collection, string $ref): void
    {
        $row = $this->findRow($collection, $ref);
        if ($row) {
            $lastCol = chr(ord('A') + count($this->columns($collection)) - 1);
            $this->api('POST', '/values/' . rawurlencode("$collection!A$row:$lastCol$row") . ':clear', []);
            @unlink($this->indexFile($collection));
        }
    }

    /** Creates missing tabs and header rows. Used by setup. */
    public function initialise(): void
    {
        $meta = $this->api('GET', '?fields=sheets.properties.title');
        $titles = array_map(fn($s) => $s['properties']['title'], $meta['sheets'] ?? []);
        $requests = [];
        foreach (array_keys(Vault::COLLECTIONS) as $c) {
            if (!in_array($c, $titles, true)) {
                $requests[] = ['addSheet' => ['properties' => ['title' => $c]]];
            }
        }
        if ($requests) {
            $this->api('POST', ':batchUpdate', ['requests' => $requests]);
        }
        foreach (array_keys(Vault::COLLECTIONS) as $c) {
            $cols = $this->columns($c);
            $lastCol = chr(ord('A') + count($cols) - 1);
            $this->api('PUT', '/values/' . rawurlencode("$c!A1:{$lastCol}1") . '?valueInputOption=RAW', ['values' => [$cols]]);
        }
    }

    public function health(): array
    {
        try {
            $this->api('GET', '?fields=spreadsheetId');
            return ['driver' => 'google_sheets', 'ok' => true];
        } catch (\Throwable $e) {
            return ['driver' => 'google_sheets', 'ok' => false, 'error' => substr($e->getMessage(), 0, 120)];
        }
    }
}
