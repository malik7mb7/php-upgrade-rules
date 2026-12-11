<?php

declare(strict_types=1);

use PhpUpgradeRules\Cli;

final class Tests
{
    /** @var array<string, Closure> */
    public static array $all = [];
}

final class Skipped extends Exception
{
}

function test(string $name, Closure $body): void
{
    if (isset(Tests::$all[$name])) {
        throw new LogicException("two tests are named $name");
    }
    Tests::$all[$name] = $body;
}

function same(mixed $expected, mixed $actual, string $what = ''): void
{
    if ($expected !== $actual) {
        throw new Exception(trim("$what expected " . var_export($expected, true) . ', got ' . var_export($actual, true)));
    }
}

function ok(bool $condition, string $what = 'condition is false'): void
{
    if (!$condition) {
        throw new Exception($what);
    }
}

function has(string $needle, string $haystack): void
{
    ok(str_contains($haystack, $needle), "\"$needle\" not found in: $haystack");
}

function lacks(string $needle, string $haystack): void
{
    ok(!str_contains($haystack, $needle), "\"$needle\" should not be in: $haystack");
}

/** @param class-string<Throwable> $class */
function throws(string $class, Closure $body, string $message = ''): void
{
    try {
        $body();
    } catch (Throwable $e) {
        ok($e instanceof $class, "expected $class, got " . get_class($e) . ': ' . $e->getMessage());
        if ($message !== '') {
            has($message, $e->getMessage());
        }
        return;
    }
    throw new Exception("expected $class, nothing was thrown");
}

/** Temporary folders, removed after each test. */
final class Temp
{
    /** @var list<string> */
    private static array $dirs = [];

    public static function dir(): string
    {
        $dir = str_replace('\\', '/', sys_get_temp_dir()) . '/pur-test-' . bin2hex(random_bytes(5));
        mkdir($dir, 0777, true);
        self::$dirs[] = $dir;
        return (string) realpath($dir);
    }

    /** A temp project with the legacy fixtures in src/. */
    public static function project(): string
    {
        $dir = self::dir();
        mkdir($dir . '/src');
        foreach (glob(__DIR__ . '/fixtures/legacy/*.php') ?: [] as $file) {
            copy($file, $dir . '/src/' . basename($file));
        }
        return $dir;
    }

    public static function cleanup(): void
    {
        foreach (self::$dirs as $dir) {
            self::remove($dir);
        }
        self::$dirs = [];
    }

    private static function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) ?: [] as $name) {
                if ($name !== '.' && $name !== '..') {
                    self::remove($path . '/' . $name);
                }
            }
            @rmdir($path);
        } elseif (file_exists($path) || is_link($path)) {
            @unlink($path);
        }
    }
}

/**
 * Runs the CLI in-process with the fake tools.
 *
 * @param list<string> $args
 * @param array<string, string> $env
 * @return array{0: int, 1: string, 2: string}
 */
function cli(string $cwd, array $args, array $env = []): array
{
    $env += [
        'PHP_UPGRADE_RULES_RECTOR' => __DIR__ . '/fakes/rector',
        'PHP_UPGRADE_RULES_PHPCS' => __DIR__ . '/fakes/phpcs',
        'PHP_UPGRADE_RULES_TODAY' => '2026-12-11',
        'FAKE_MODE' => '',
        'FAKE_LOG' => '',
    ];
    $old = [];
    foreach ($env as $key => $value) {
        $old[$key] = getenv($key);
        putenv("$key=$value");
    }
    $out = fopen('php://memory', 'w+');
    $err = fopen('php://memory', 'w+');
    try {
        $code = (new Cli($cwd, $out, $err))->run($args);
    } finally {
        foreach ($old as $key => $value) {
            putenv($value === false ? $key : "$key=$value");
        }
    }
    rewind($out);
    rewind($err);
    return [$code, (string) stream_get_contents($out), (string) stream_get_contents($err)];
}

/** @return array<string, mixed> */
function json(string $text): array
{
    $data = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
    ok(is_array($data), 'not a JSON object');
    return $data;
}

/**
 * Items of a JSON report as "kind file:line rule-or-sniff" strings.
 *
 * @param array<string, mixed> $report
 * @return list<string>
 */
function itemLines(array $report): array
{
    return array_map(
        static fn (array $i): string => $i['kind'] . ' ' . $i['file'] . ':' . $i['line'] . ' ' . ($i['rule'] ?? $i['tool_rule']),
        $report['items'],
    );
}
