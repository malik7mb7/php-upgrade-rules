<?php

declare(strict_types=1);

// Runs the real Rector and PHP_CodeSniffer. Skipped unless both are given:
//   PHP_UPGRADE_RULES_REAL_RECTOR=/path/to/vendor/bin/rector
//   PHP_UPGRADE_RULES_REAL_PHPCS=/path/to/vendor/bin/phpcs

/** @return array<string, string> */
function realTools(): array
{
    $rector = getenv('PHP_UPGRADE_RULES_REAL_RECTOR');
    $phpcs = getenv('PHP_UPGRADE_RULES_REAL_PHPCS');
    if (!is_string($rector) || !is_file($rector) || !is_string($phpcs) || !is_file($phpcs)) {
        throw new Skipped('set PHP_UPGRADE_RULES_REAL_RECTOR and PHP_UPGRADE_RULES_REAL_PHPCS to run it');
    }
    return ['PHP_UPGRADE_RULES_RECTOR' => $rector, 'PHP_UPGRADE_RULES_PHPCS' => $phpcs];
}

test('integration: real tools give the same report as the recorded output', function (): void {
    $env = realTools();
    $dir = Temp::project();
    foreach (['8.0', '8.4', '8.6'] as $target) {
        [$code, $real] = cli($dir, ['check', 'src', '--to', $target, '--format', 'json'], $env);
        [, $fake] = cli($dir, ['check', 'src', '--to', $target, '--format', 'json']);
        same(1, $code);
        same(itemLines(json($fake)), itemLines(json($real)), "PHP $target");
    }
});

test('integration: real fix --write gives the recorded files and a clean second run', function (): void {
    $env = realTools();
    $dir = Temp::project();
    [$code, , $err] = cli($dir, ['fix', 'src', '--to', '8.6', '--write', '--no-backup'], $env);
    same(0, $code, $err);
    foreach (glob(__DIR__ . '/fixtures/recorded/after-8.6/*.php') ?: [] as $file) {
        same(file_get_contents($file), file_get_contents($dir . '/src/' . basename($file)), basename($file));
    }
    [$code, $out] = cli($dir, ['fix', 'src', '--to', '8.6'], $env);
    same(0, $code);
    has('No safe fixes needed for PHP 8.6', $out);
});
