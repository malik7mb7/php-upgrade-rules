<?php

declare(strict_types=1);

use PhpUpgradeRules\Analysis;
use PhpUpgradeRules\Catalog;
use PhpUpgradeRules\FileGuard;

/** Recorded tool output with {{PATH}} replaced by $dir/src. */
function recorded(string $name, string $dir): array
{
    $path = substr((string) json_encode(FileGuard::normal($dir . '/src'), JSON_UNESCAPED_SLASHES), 1, -1);
    $json = str_replace('{{PATH}}', $path, (string) file_get_contents(__DIR__ . "/fixtures/recorded/$name"));
    return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
}

/** @return array<string, int> */
function ruleCounts(Analysis $a, string $kind): array
{
    $counts = [];
    foreach ($a->items as $item) {
        if ($item['kind'] === $kind) {
            $id = $item['rule']?->id ?? $item['detail'];
            $counts[$id] = ($counts[$id] ?? 0) + 1;
        }
    }
    ksort($counts);
    return $counts;
}

test('analysis: recorded Rector output for 8.4 maps every change to a rule', function (): void {
    $dir = Temp::project();
    $a = new Analysis(Catalog::load()->forTarget('8.4'));
    $a->addRector(recorded('rector-8.4-safe.json', $dir), 'safe');
    $a->addRector(recorded('rector-8.4-review.json', $dir), 'review');
    same(0, $a->counts()['error']);
    same([
        'csv-escape-default' => 1, 'curly-brace-offset-removed' => 1, 'define-case-insensitive' => 1,
        'dollar-brace-interpolation' => 1, 'get-class-no-args' => 1, 'implicitly-nullable-parameter' => 1,
        'implode-reverse-order' => 1, 'nested-ternary-parentheses' => 1, 'real-cast-removed' => 2,
    ], ruleCounts($a, 'safe'));
    same([
        'create-function-removed' => 1, 'each-removed' => 1, 'ereg-removed' => 1, 'money-format-removed' => 1,
        'php4-constructor' => 1, 'unset-cast-removed' => 1, 'utf8-encode-decode' => 1,
    ], ruleCounts($a, 'review'));
    same(3, count($a->diffs['safe']));
});

test('analysis: PHPCompatibility findings already fixed by Rector are not repeated', function (): void {
    $dir = Temp::project();
    $a = new Analysis(Catalog::load()->forTarget('8.4'));
    $a->addRector(recorded('rector-8.4-safe.json', $dir), 'safe');
    $a->addRector(recorded('rector-8.4-review.json', $dir), 'review');
    $a->addPhpcs(recorded('phpcs-8.4.json', $dir));
    same([
        'filter-sanitize-string' => 1, 'lcg-value-deprecated' => 1, 'mysql-removed' => 1,
        'strftime-deprecated' => 1, 'trigger-error-user-error' => 1,
    ], ruleCounts($a, 'manual'));
});

test('analysis: without Rector, PHPCompatibility findings become manual items with a note', function (): void {
    $dir = Temp::project();
    $a = new Analysis(Catalog::load()->forTarget('8.4'));
    $a->addPhpcs(recorded('phpcs-8.4.json', $dir));
    $counts = $a->counts();
    same(0, $counts['safe']);
    ok($counts['manual'] >= 15, 'expected many manual items, got ' . $counts['manual']);
    $notes = array_filter($a->items, static fn (array $i): bool => ($i['note'] ?? null) !== null);
    ok($notes !== [], 'rules with a Rector fix carry a note');
});

test('analysis: a finding with no rule is cited by the version in its message', function (): void {
    same('https://www.php.net/manual/en/migration80.incompatible.php',
        Analysis::citeMessage('The "case_insensitive" parameter for function define() is deprecated since PHP 7.3 and removed since PHP 8.0'));
    same('https://www.php.net/manual/en/migration74.deprecated.php', Analysis::citeMessage('Function x() is deprecated since PHP 7.4'));
    same('https://www.php.net/manual/en/migration81.new-features.php',
        Analysis::citeMessage('Readonly properties are not supported in PHP 8.0 or earlier.'));
    same(null, Analysis::citeMessage('Something else'));
    $dir = Temp::project();
    $a = new Analysis(Catalog::load()->forTarget('8.0'));
    $a->addPhpcs(recorded('phpcs-8.0.json', $dir));
    $readonly = array_values(array_filter($a->items, static fn (array $i): bool => str_contains($i['detail'], 'NewReadonlyProperties')));
    same(1, count($readonly));
    same('https://www.php.net/manual/en/migration81.new-features.php', $readonly[0]['citation']);
});

test('analysis: Rector errors, unknown rules and non-PHPCompatibility messages are errors', function (): void {
    $a = new Analysis(Catalog::load()->forTarget('8.4'));
    $a->addRector(['file_diffs' => [['file' => '/x/a.php', 'diff' => '', 'changes' => [['rector' => 'Rector\Foo\BarRector', 'line' => 3]]]],
        'errors' => [['message' => 'Syntax error', 'file' => '/x/b.php', 'line' => 2]]], 'safe');
    $a->addPhpcs(['files' => ['/x/c.php' => ['messages' => [['source' => 'Internal.Exception', 'line' => 1, 'message' => 'cannot read']]]]]);
    same(3, $a->counts()['error']);
});

test('analysis: touched lines come from the original side of a diff', function (): void {
    $diff = "--- Original\n+++ New\n@@ -5,4 +5,4 @@\n a\n-b\n+B\n c\n-d\n+D\n";
    same([6, 8], Analysis::touchedLines($diff));
    same([6, 8], Analysis::touchedLines("@@ -5,4 +5,5 @@\n a\n-b\n+B\n c\n+X\n d\n"));
});

test('file guard: snapshot skips vendor and backups, backup keeps relative paths', function (): void {
    $dir = Temp::project();
    mkdir($dir . '/vendor');
    file_put_contents($dir . '/vendor/lib.php', '<?php');
    mkdir($dir . '/' . FileGuard::BACKUP_DIR);
    file_put_contents($dir . '/' . FileGuard::BACKUP_DIR . '/old.php', '<?php');
    $before = FileGuard::snapshot([$dir]);
    same(5, count($before));
    $file = FileGuard::normal($dir . '/src/modern.php');
    file_put_contents($file, "\n", FILE_APPEND);
    $after = FileGuard::snapshot([$dir]);
    same(array_keys($before), array_keys($after));
    ok($before[$file] !== $after[$file], 'the snapshot sees the edit');
    $backup = FileGuard::backup([$file], $dir, 'stamp');
    ok(is_file($backup . '/src/modern.php'));
    $second = FileGuard::backup([$file], $dir, 'stamp');
    ok($second !== $backup, 'a second backup with the same stamp gets a new folder');
    same('src/modern.php', FileGuard::relative($file, $dir));
    same(null, FileGuard::relative($file, $dir . '/src/other'));
    same(null, FileGuard::relative('/elsewhere/a.php', $dir));
});
