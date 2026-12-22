<?php
declare(strict_types=1);

namespace Tests;

use App\Core\DB;
use App\Core\Env;
use App\Core\Migrator;
use App\Core\RuleException;
use App\Integrations\DocumentStore;
use App\Integrations\Mailer;
use App\Integrations\Vault;
use App\Security\Keyring;
use App\Security\UploadGuard;
use App\Services\AuthService;
use App\Services\PermissionService;
use App\Services\RulesService;
use App\Services\SettingsService;

/**
 * Minimal, dependency-free test framework (Packagist was unavailable in the build
 * environment, so PHPUnit could not be installed). Each test method gets a fresh
 * SQLite database migrated from the authoritative MySQL migration files.
 */
abstract class TestCase
{
    public static array $results = [];
    protected string $dir;
    private int $assertions = 0;

    public static function bootEnvironment(string $dir): void
    {
        @mkdir($dir, 0700, true);
        foreach ([
            'APP_ENV' => 'testing', 'APP_URL' => 'https://test.example.com', 'VAULT_DRIVER' => 'local', 'DOCUMENT_DRIVER' => 'local',
            'MAIL_DRIVER' => 'memory', 'STORAGE_PATH' => $dir . '/storage', 'PUBLIC_PATH' => $dir . '/public',
            'KEYRING_PATH' => $dir . '/keyring.json', 'SESSION_SECURE' => '0', 'TESTING_DB_GUARD' => 'asftest',
        ] as $k => $v) {
            Env::set($k, $v);
        }
        if (!is_file($dir . '/keyring.json')) {
            file_put_contents($dir . '/keyring.json', json_encode(Keyring::generate()));
            chmod($dir . '/keyring.json', 0600);
        }
        UploadGuard::$requireHttpUpload = false;
    }

    public function setUpDatabase(): void
    {
        $this->dir = sys_get_temp_dir() . '/asftest-' . getmypid() . '-' . bin2hex(random_bytes(4));
        self::bootEnvironment($this->dir);
        // ASF_TEST_MYSQL=1 runs every test against a fresh MySQL/MariaDB database
        // (same engine as production) instead of SQLite. Credentials: ASF_TEST_MYSQL_USER/PASS.
        if (getenv('ASF_TEST_MYSQL')) {
            $this->mysqlDb = 'asftest_' . bin2hex(random_bytes(5));
            $root = new \PDO('mysql:host=localhost;charset=utf8mb4', getenv('ASF_TEST_MYSQL_USER') ?: 'root', getenv('ASF_TEST_MYSQL_PASS') ?: '');
            $root->exec('CREATE DATABASE `' . $this->mysqlDb . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            Env::set('DB_DSN', 'mysql:host=localhost;dbname=' . $this->mysqlDb . ';charset=utf8mb4');
            Env::set('DB_USER', getenv('ASF_TEST_MYSQL_USER') ?: 'root');
            Env::set('DB_PASS', getenv('ASF_TEST_MYSQL_PASS') ?: '');
        } else {
            Env::set('DB_DSN', 'sqlite:' . $this->dir . '/asftest.sqlite');
        }
        DB::setConnection(null);
        Keyring::set(null);
        Vault::setDriver(null);
        DocumentStore::setDriver(null);
        SettingsService::flush();
        RulesService::flush();
        PermissionService::flush();
        AuthService::setUserForTesting(null);
        Mailer::$memory = [];
        $_SESSION = ['csrf' => 'test'];
        $db = DB::connection();
        Migrator::migrate($db);
        PermissionService::seed($db);
    }

    private ?string $mysqlDb = null;

    public function tearDownDatabase(): void
    {
        DB::setConnection(null);
        if ($this->mysqlDb !== null) {
            $root = new \PDO('mysql:host=localhost', getenv('ASF_TEST_MYSQL_USER') ?: 'root', getenv('ASF_TEST_MYSQL_PASS') ?: '');
            $root->exec('DROP DATABASE IF EXISTS `' . $this->mysqlDb . '`');
            $this->mysqlDb = null;
        }
        self::rrmdir($this->dir);
    }

    public static function rrmdir(string $d): void
    {
        if (!is_dir($d)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($d, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($d);
    }

    // ----------------------------------------------------------------- assertions

    protected function assertTrue(mixed $v, string $msg = ''): void
    {
        $this->assertions++;
        if ($v !== true) {
            throw new AssertionFailed($msg ?: 'Expected true, got ' . var_export($v, true));
        }
    }

    protected function assertFalse(mixed $v, string $msg = ''): void
    {
        $this->assertions++;
        if ($v !== false) {
            throw new AssertionFailed($msg ?: 'Expected false, got ' . var_export($v, true));
        }
    }

    protected function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new AssertionFailed(($msg ? $msg . ': ' : '') . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
        }
    }

    protected function assertNotNull(mixed $v, string $msg = ''): void
    {
        $this->assertions++;
        if ($v === null) {
            throw new AssertionFailed($msg ?: 'Expected non-null');
        }
    }

    protected function assertNull(mixed $v, string $msg = ''): void
    {
        $this->assertions++;
        if ($v !== null) {
            throw new AssertionFailed($msg ?: 'Expected null, got ' . var_export($v, true));
        }
    }

    protected function assertContains(string $needle, string $hay, string $msg = ''): void
    {
        $this->assertions++;
        if (!str_contains($hay, $needle)) {
            throw new AssertionFailed($msg ?: "Expected to contain '$needle'");
        }
    }

    protected function assertNotContains(string $needle, string $hay, string $msg = ''): void
    {
        $this->assertions++;
        if (str_contains($hay, $needle)) {
            throw new AssertionFailed($msg ?: "Must not contain '$needle'");
        }
    }

    /** Asserts a RuleException (optionally with a specific key) or other throwable is raised. */
    protected function assertThrows(callable $fn, ?string $ruleKey = null, ?string $class = null): \Throwable
    {
        $this->assertions++;
        try {
            $fn();
        } catch (AssertionFailed $a) {
            throw $a;
        } catch (\Throwable $e) {
            if ($ruleKey !== null) {
                if (!$e instanceof RuleException || $e->key !== $ruleKey) {
                    throw new AssertionFailed('Expected rule ' . $ruleKey . ', got ' . get_class($e) . ': ' . ($e instanceof RuleException ? $e->key : $e->getMessage()));
                }
            }
            if ($class !== null && !$e instanceof $class) {
                throw new AssertionFailed('Expected ' . $class . ', got ' . get_class($e) . ': ' . $e->getMessage());
            }
            return $e;
        }
        throw new AssertionFailed('Expected exception' . ($ruleKey ? ' ' . $ruleKey : '') . ' was not thrown');
    }

    public function assertionCount(): int { return $this->assertions; }
}

/** Thrown to skip a test that cannot run on this platform (e.g. pcntl on Windows). */
final class SkipTest extends \RuntimeException
{
}

class AssertionFailed extends \RuntimeException
{
}
