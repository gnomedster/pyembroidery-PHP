<?php

declare(strict_types=1);

namespace PyEmbroidery\Tests;

function tmpPath(string $name): string
{
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . "pyembroidery_php_test_" . $name;
}

/**
 * Zero-dependency test harness (php tests/run.php).
 * Deliberately tiny: ok/eq/approx assertions with a process exit code.
 */
final class T
{
    public static int $passed = 0;
    public static int $failed = 0;
    /** @var list<string> */
    public static array $failures = [];
    public static string $currentTest = '';

    public static function test(string $name, callable $fn): void
    {
        self::$currentTest = $name;
        try {
            $fn();
        } catch (\Throwable $e) {
            self::$failed++;
            self::$failures[] = "{$name}: EXCEPTION " . get_class($e) . ": " . $e->getMessage() . " @ " . $e->getFile() . ":" . $e->getLine();
        }
    }

    public static function ok(bool $condition, string $message): void
    {
        if ($condition) {
            self::$passed++;
        } else {
            self::$failed++;
            self::$failures[] = self::$currentTest . ": " . $message;
        }
    }

    public static function eq(mixed $expected, mixed $actual, string $message): void
    {
        self::ok($expected === $actual || $expected == $actual, $message . " (expected " . self::show($expected) . ", got " . self::show($actual) . ")");
    }

    public static function same(mixed $expected, mixed $actual, string $message): void
    {
        self::ok($expected === $actual, $message . " (expected " . self::show($expected) . ", got " . self::show($actual) . ")");
    }

    public static function approx(float $expected, float $actual, string $message, float $epsilon = 1e-6): void
    {
        self::ok(abs($expected - $actual) <= $epsilon, $message . " (expected {$expected}, got {$actual})");
    }

    public static function notNull(mixed $value, string $message): void
    {
        self::ok($value !== null, $message);
    }

    private static function show(mixed $v): string
    {
        $s = var_export($v, true);
        return strlen($s) > 300 ? substr($s, 0, 300) . '...' : $s;
    }

    public static function summary(): int
    {
        foreach (self::$failures as $failure) {
            echo "FAIL: {$failure}\n";
        }
        $total = self::$passed + self::$failed;
        echo "Tests: {$total}, Passed: " . self::$passed . ", Failed: " . self::$failed . "\n";
        return self::$failed === 0 ? 0 : 1;
    }
}
