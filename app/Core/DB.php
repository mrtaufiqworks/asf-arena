<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOStatement;
use Throwable;

/**
 * Thin PDO wrapper. All values are bound parameters; identifiers passed to the
 * insert/update helpers are validated against a strict pattern.
 * Supports MySQL/MariaDB (production) and SQLite (automated tests only).
 */
final class DB
{
    private static ?DB $instance = null;
    private PDO $pdo;
    private string $driver;
    private int $txDepth = 0;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        if ($this->driver === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 10000');
        }
    }

    public static function connection(): DB
    {
        if (self::$instance === null) {
            $dsn = Env::get('DB_DSN');
            if (!$dsn) {
                $dsn = sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                    Env::get('DB_HOST', 'localhost'),
                    Env::get('DB_PORT', '3306'),
                    Env::get('DB_NAME', '')
                );
            }
            $opts = [PDO::ATTR_PERSISTENT => false, PDO::ATTR_TIMEOUT => 10];
            if (str_starts_with($dsn, 'mysql:')) {
                $opts[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET time_zone = '+00:00', sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO'";
            }
            $pdo = new PDO($dsn, Env::get('DB_USER'), Env::get('DB_PASS'), $opts);
            self::$instance = new DB($pdo);
        }
        return self::$instance;
    }

    public static function setConnection(?DB $db): void { self::$instance = $db; }

    public function pdo(): PDO { return $this->pdo; }
    public function driver(): string { return $this->driver; }

    public function run(string $sql, array $params = []): PDOStatement
    {
        [$sql, $params] = self::expandNamed($sql, $params);
        $st = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $key = is_int($k) ? $k + 1 : (str_starts_with($k, ':') ? $k : ':' . $k);
            $type = is_int($v) ? PDO::PARAM_INT : (is_bool($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
            $st->bindValue($key, is_bool($v) ? (int)$v : $v, $type);
        }
        try { $st->execute(); } catch (\PDOException $e) { if (getenv('ASF_DEBUG_SQL')) { fwrite(STDERR, "\nSQL: $sql\nPARAMS: " . json_encode($params) . "\n"); } throw $e; }
        return $st;
    }

    /**
     * MySQL native prepared statements (EMULATE_PREPARES off) reject a named
     * placeholder that appears more than once, and parameters that do not
     * appear in the SQL. Give each repeated placeholder its own name and bind
     * only the parameters the statement actually uses. Quoted literals are skipped.
     */
    private static function expandNamed(string $sql, array $params): array
    {
        if ($params === [] || array_is_list($params)) {
            return [$sql, $params];
        }
        $seen = [];
        $out = [];
        $sql = preg_replace_callback(
            "/'(?:[^'\\\\]|\\\\.|'')*'|\"(?:[^\"\\\\]|\\\\.)*\"|(?<![:\\w]):([A-Za-z_][A-Za-z0-9_]*)/s",
            static function (array $m) use (&$seen, &$out, $params): string {
                if (!isset($m[1]) || $m[1] === '') {
                    return $m[0];
                }
                $n = $m[1];
                $k = array_key_exists($n, $params) ? $n : (array_key_exists(':' . $n, $params) ? ':' . $n : null);
                if ($k === null) {
                    return $m[0];
                }
                $c = $seen[$n] = ($seen[$n] ?? 0) + 1;
                $name = $c === 1 ? $n : $n . '__' . $c;
                $out[$name] = $params[$k];
                return ':' . $name;
            },
            $sql
        );
        return [$sql, $out];
    }

    public function all(string $sql, array $params = []): array { return $this->run($sql, $params)->fetchAll(); }

    public function one(string $sql, array $params = []): ?array
    {
        $r = $this->run($sql, $params)->fetch();
        return $r === false ? null : $r;
    }

    public function val(string $sql, array $params = []): mixed
    {
        $r = $this->run($sql, $params)->fetchColumn();
        return $r === false ? null : $r;
    }

    /** SELECT ... FOR UPDATE on MySQL; SQLite serialises writers with BEGIN IMMEDIATE. */
    public function lockOne(string $sql, array $params = []): ?array
    {
        return $this->one($sql . ($this->driver === 'mysql' ? ' FOR UPDATE' : ''), $params);
    }

    public function insert(string $table, array $data): int
    {
        self::ident($table);
        $cols = array_keys($data);
        array_walk($cols, [self::class, 'ident']);
        $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_map(fn($c) => ':' . $c, $cols)) . ')';
        $this->run($sql, $data);
        return (int)$this->pdo->lastInsertId();
    }

    /** Update with explicit WHERE clause; returns affected rows. */
    public function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        self::ident($table);
        $sets = [];
        $params = [];
        foreach ($data as $c => $v) {
            self::ident($c);
            $sets[] = "$c = :set_$c";
            $params["set_$c"] = $v;
        }
        foreach ($whereParams as $k => $v) {
            $params[$k] = $v;
        }
        return $this->run("UPDATE $table SET " . implode(', ', $sets) . " WHERE $where", $params)->rowCount();
    }

    /**
     * Run a callback in a transaction (nested calls join the outer transaction).
     * On SQLite the outer transaction is BEGIN IMMEDIATE so writers are serialised,
     * emulating row locks for concurrency tests.
     */
    public function tx(callable $fn): mixed
    {
        if ($this->txDepth > 0) {
            $this->txDepth++;
            try {
                return $fn($this);
            } finally {
                $this->txDepth--;
            }
        }
        if ($this->driver === 'sqlite') {
            $this->pdo->exec('BEGIN IMMEDIATE');
        } else {
            $this->pdo->beginTransaction();
        }
        $this->txDepth = 1;
        try {
            $result = $fn($this);
            if ($this->driver === 'sqlite') {
                $this->pdo->exec('COMMIT');
            } else {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            try {
                if ($this->driver === 'sqlite') {
                    $this->pdo->exec('ROLLBACK');
                } elseif ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
            } catch (Throwable) {
            }
            throw $e;
        } finally {
            $this->txDepth = 0;
        }
    }

    public function inTx(): bool { return $this->txDepth > 0; }

    public static function isUniqueViolation(Throwable $e): bool
    {
        $m = $e->getMessage();
        return ($e instanceof \PDOException) && (str_contains($m, '1062') || str_contains($m, 'UNIQUE constraint failed') || str_contains($m, 'Duplicate entry') || ($e->getCode() === '23000' && str_contains($m, 'uq_')) || ($e->getCode() === '23000' && stripos($m, 'unique') !== false));
    }

    public static function ident(string $name): void
    {
        if (!preg_match('/^[a-z_][a-z0-9_]{0,63}$/', $name)) {
            throw new \InvalidArgumentException('Invalid identifier');
        }
    }

    /** Build an IN (...) placeholder list. */
    public static function in(array $values, string $prefix = 'in'): array
    {
        $ph = [];
        $params = [];
        foreach (array_values($values) as $i => $v) {
            $ph[] = ':' . $prefix . $i;
            $params[$prefix . $i] = $v;
        }
        return [$ph ? implode(',', $ph) : 'NULL', $params];
    }
}
