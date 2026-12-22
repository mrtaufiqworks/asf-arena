<?php
declare(strict_types=1);

/**
 * ASF ARENA test runner:  php tests/run.php [filter]
 * Writes machine-readable results to tests/results/latest.json and a Markdown summary.
 */

putenv('ASF_ENV_FILE=/nonexistent');
require dirname(__DIR__) . '/bootstrap/app.php';
require __DIR__ . '/TestCase.php';
require __DIR__ . '/Fixtures.php';

$filter = $argv[1] ?? null;
$files = [];
foreach (['Unit', 'Integration', 'Security', 'EndToEnd', 'Performance'] as $suite) {
    foreach (glob(__DIR__ . "/$suite/*Test.php") ?: [] as $f) {
        $files[$suite][] = $f;
    }
}
$results = [];
$pass = $fail = $skip = 0;
$started = microtime(true);
foreach ($files as $suite => $list) {
    foreach ($list as $file) {
        require_once $file;
        $class = 'Tests\\' . $suite . '\\' . basename($file, '.php');
        foreach (get_class_methods($class) as $method) {
            if (!str_starts_with($method, 'test')) {
                continue;
            }
            $name = basename($file, '.php') . '::' . $method;
            if ($filter && !str_contains($name, $filter)) {
                continue;
            }
            $t = new $class();
            $t0 = microtime(true);
            $status = 'passed';
            $error = null;
            try {
                $t->setUpDatabase();
                $t->$method();
            } catch (\Tests\SkipTest $e) {
                $status = 'skipped';
                $error = $e->getMessage();
            } catch (\Throwable $e) {
                $status = 'failed';
                $error = get_class($e) . ': ' . ($e instanceof \App\Core\RuleException ? $e->key : $e->getMessage()) . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
            } finally {
                try {
                    $t->tearDownDatabase();
                } catch (\Throwable) {
                }
            }
            $ms = (int)round((microtime(true) - $t0) * 1000);
            $results[] = ['suite' => $suite, 'test' => $name, 'status' => $status, 'ms' => $ms, 'assertions' => $t->assertionCount(), 'error' => $error];
            if ($status === 'skipped') {
                $skip++;
            } else {
                $status === 'passed' ? $pass++ : $fail++;
            }
            echo ($status === 'passed' ? "  ✓ " : ($status === 'skipped' ? "  - SKIPPED " : "  ✗ ")) . $name . " ({$ms}ms)" . ($error ? "\n      → $error" : '') . "\n";
        }
    }
}
$total = microtime(true) - $started;
echo "\n$pass passed, $fail failed, $skip skipped, " . count($results) . " total in " . round($total, 1) . "s\n";
@mkdir(__DIR__ . '/results', 0755, true);
$meta = ['executed_at' => gmdate('c'), 'php' => PHP_VERSION, 'database' => 'SQLite ' . (new PDO('sqlite::memory:'))->query('select sqlite_version()')->fetchColumn() . ' (MySQL schema translated)', 'passed' => $pass, 'failed' => $fail, 'skipped' => $skip, 'filter' => $filter, 'measurements' => $GLOBALS['ASF_PERF'] ?? [], 'os' => php_uname('s') . ' ' . php_uname('r')];
file_put_contents(__DIR__ . '/results/latest.json', json_encode(['meta' => $meta, 'results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
exit($fail > 0 ? 1 : 0);
