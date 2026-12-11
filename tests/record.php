<?php

// Records real Rector and PHP_CodeSniffer output for the offline tests.
// Not part of the test run. Needs the real tools:
//
//   PHP_UPGRADE_RULES_RECTOR=/path/to/vendor/bin/rector \
//   PHP_UPGRADE_RULES_PHPCS=/path/to/vendor/bin/phpcs php tests/record.php
//
// Paths are stored as {{PATH}}, so the fake tools can put any folder back.

declare(strict_types=1);

use PhpUpgradeRules\Catalog;
use PhpUpgradeRules\Cli;
use PhpUpgradeRules\FileGuard;
use PhpUpgradeRules\Tools;

require __DIR__ . '/../src/bootstrap.php';

$out = __DIR__ . '/fixtures/recorded';
$work = sys_get_temp_dir() . '/pur-record-' . bin2hex(random_bytes(4));
mkdir($work . '/src', 0777, true);
foreach (glob(__DIR__ . '/fixtures/legacy/*.php') ?: [] as $file) {
    copy($file, $work . '/src/' . basename($file));
}
$path = FileGuard::normal((string) realpath($work . '/src'));
$tools = new Tools($work);
$rector = $tools->find('rector', null);
$phpcs = $tools->find('phpcs', null);
$versions = ['rector' => $tools->rectorVersion($rector), 'phpcs' => $tools->phpcsVersion($phpcs, 'PHPCompatibility')];

$placeholder = static function (string $json) use ($path): string {
    $escaped = substr((string) json_encode($path), 1, -1);
    $windows = substr((string) json_encode(str_replace('/', '\\', $path)), 1, -1);
    return str_replace([$escaped, $windows], '{{PATH}}', $json);
};
$save = static function (string $name, array $data) use ($out, $placeholder): void {
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    file_put_contents("$out/$name", $placeholder($json) . "\n");
    echo "wrote $name\n";
};

@mkdir($out, 0777, true);
foreach (['8.0', '8.4', '8.6'] as $target) {
    $catalog = Catalog::load()->forTarget($target);
    foreach (['safe', 'review'] as $kind) {
        $save("rector-$target-$kind.json", $tools->rector($rector, $catalog->withFix($kind), $target, [$path], [], true));
    }
}
foreach (['8.0', '8.4', '8.6', '7.4-8.4'] as $testVersion) {
    $save("phpcs-$testVersion.json", $tools->phpcs($phpcs, 'PHPCompatibility', $testVersion, [$path], []));
}

// The files after "fix --write" for PHP 8.6.
$cli = new Cli($work, fopen('php://memory', 'w+'), fopen('php://memory', 'w+'));
$code = $cli->run(['fix', 'src', '--to', '8.6', '--write', '--no-backup', '--rector', $rector]);
if ($code !== 0) {
    fwrite(STDERR, "fix --write failed with $code\n");
    exit(1);
}
@mkdir("$out/after-8.6", 0777, true);
foreach (glob($work . '/src/*.php') ?: [] as $file) {
    copy($file, "$out/after-8.6/" . basename($file));
}
file_put_contents("$out/VERSIONS.txt", "Recorded with Rector {$versions['rector']} and PHP_CodeSniffer {$versions['phpcs']} "
    . "with PHPCompatibility 10.0.0-alpha3, on PHP " . PHP_VERSION . ".\n");
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($work, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
    $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
}
rmdir($work);
echo "done\n";
