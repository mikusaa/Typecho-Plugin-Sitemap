<?php

declare(strict_types=1);

error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new \ErrorException($message, 0, $severity, $file, $line);
});

spl_autoload_register(static function (string $class): void {
    $prefix = 'TypechoPlugin\\Sitemap\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = dirname(__DIR__) . '/' . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

final class TestRunner
{
    public int $passed = 0;
    public int $failed = 0;

    /** @var array<int, array{name: string, error: string}> */
    public array $failures = [];

    public function test(string $name, callable $fn): void
    {
        try {
            $fn();
            $this->passed++;
            echo "[PASS] {$name}\n";
        } catch (\Throwable $e) {
            $this->failed++;
            $this->failures[] = ['name' => $name, 'error' => $e->getMessage()];
            echo "[FAIL] {$name}: {$e->getMessage()}\n";
        }
    }
}

function assertSame($expected, $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $prefix = $message !== '' ? $message . ': ' : '';
        throw new \RuntimeException(
            $prefix . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
}

function assertTrue(bool $condition, string $message = 'Expected true'): void
{
    if (!$condition) {
        throw new \RuntimeException($message);
    }
}

function assertFalse(bool $condition, string $message = 'Expected false'): void
{
    if ($condition) {
        throw new \RuntimeException($message);
    }
}

function assertStringContains(string $needle, string $haystack, string $message = ''): void
{
    if (!str_contains($haystack, $needle)) {
        $prefix = $message !== '' ? $message . ': ' : '';
        throw new \RuntimeException($prefix . "Expected string to contain '{$needle}'");
    }
}

function assertStringNotContains(string $needle, string $haystack, string $message = ''): void
{
    if (str_contains($haystack, $needle)) {
        $prefix = $message !== '' ? $message . ': ' : '';
        throw new \RuntimeException($prefix . "Expected string NOT to contain '{$needle}'");
    }
}

$runner = new TestRunner();

$testFiles = glob(__DIR__ . '/*Test.php') ?: [];
sort($testFiles);

foreach ($testFiles as $file) {
    $register = require $file;
    if (is_callable($register)) {
        $register($runner);
    }
}

echo sprintf("\nTotal: %d passed, %d failed (PHP %s)\n", $runner->passed, $runner->failed, PHP_VERSION);
exit($runner->failed === 0 ? 0 : 1);
