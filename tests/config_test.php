<?php

declare(strict_types=1);

use PhpUpgradeRules\Catalog;
use PhpUpgradeRules\Cli;
use PhpUpgradeRules\RectorConfig;

function lintPhp(string $code): void
{
    $file = Temp::dir() . '/config.php';
    file_put_contents($file, $code);
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $out, $status);
    same(0, $status, 'php -l: ' . implode("\n", $out));
}

test('rector config: safe rules at 8.6 are valid PHP and cite php.net', function (): void {
    $catalog = Catalog::load()->forTarget('8.6');
    $config = RectorConfig::render($catalog->withFix('safe'), '8.6', null, []);
    lintPhp($config);
    has('->withPhpVersion(PhpVersion::PHP_86)', $config);
    has("->withPaths([__DIR__])", $config);
    has('->withoutParallel()', $config);
    has("'*/.php-upgrade-rules-backup/*'", $config);
    has('// dollar-brace-interpolation (https://www.php.net/manual/en/migration82.deprecated.php#migration82.deprecated.core.dollar-brace-interpolation)', $config);
    has("'is_integer' => 'is_int'", $config);
    has("'is_real' => 'is_float'", $config);
    has("new \\Rector\\Removing\\ValueObject\\RemoveFuncCallArg('define', 2)", $config);
    lacks('EregToPregMatchRector', $config);
    lacks('Php4ConstructorRector', $config);
});

test('rector config: one rule class gets all configured entries merged', function (): void {
    $config = RectorConfig::render(Catalog::load()->forTarget('8.6')->withFix('safe'), '8.6', null, []);
    same(1, substr_count($config, 'RenameFunctionRector::class, ['), 'RenameFunctionRector appears once');
    same(1, substr_count($config, 'RenameCastRector::class, ['), 'RenameCastRector appears once');
    has("'mysqli_execute' => 'mysqli_stmt_execute'", $config);
    has('Cast\\Double::KIND_REAL, \\PhpParser\\Node\\Expr\\Cast\\Double::KIND_FLOAT', $config);
});

test('rector config: review rules, paths, skips and cache', function (): void {
    $config = RectorConfig::render(Catalog::load()->forTarget('8.0')->withFix('review'), '8.0', ['/work/src'], ['*/legacy/*'], '/tmp/cache');
    lintPhp($config);
    has("->withPaths(['/work/src'])", $config);
    has("'*/legacy/*'", $config);
    has("->withCache('/tmp/cache')", $config);
    has('->withPhpVersion(PhpVersion::PHP_80)', $config);
    has('EregToPregMatchRector', $config);
    has('UnsetCastRector', $config);
    lacks('ConsistentImplodeRector', $config);
});

test('rector config: refuses class names that are not PHP class names', function (): void {
    $rule = PhpUpgradeRules\Rule::fromArray([
        'id' => 'bad', 'php' => '8.0', 'change' => 'removed', 'title' => 't', 'source' => 'migration80.incompatible.php',
        'also' => [], 'fix' => 'safe', 'why' => 'w', 'rector' => [['class' => "Foo'); exit; //"]], 'phpcs' => [],
    ]);
    throws(UnexpectedValueException::class, static fn () => RectorConfig::render([$rule], '8.0', null, []));
});

test('phpcs config: testVersion, standard and excludes', function (): void {
    $xml = Cli::phpcsXml('8.4', null, false, ['*/legacy/*']);
    has('<config name="testVersion" value="8.4"/>', $xml);
    has('<rule ref="PHPCompatibility"/>', $xml);
    has('<exclude-pattern>*/legacy/*</exclude-pattern>', $xml);
    has('<exclude-pattern>*/vendor/*</exclude-pattern>', $xml);
    ok(simplexml_load_string($xml) !== false, 'valid XML');
    $wp = Cli::phpcsXml('8.3', '7.4', true, []);
    has('<config name="testVersion" value="7.4-8.3"/>', $wp);
    has('<rule ref="PHPCompatibilityWP"/>', $wp);
});

test('skip patterns: backslashes become slashes and commas stay inside a pattern', function (): void {
    $patterns = PhpUpgradeRules\RectorConfig::skipPatterns(['*\legacy\*', '*/a,b/*', '']);
    ok(in_array('*/legacy/*', $patterns, true));
    ok(in_array('*/a,b/*', $patterns, true));
    ok(!in_array('', $patterns, true));
    $xml = PhpUpgradeRules\PhpcsRuleset::render('PHPCompatibility', '8.4', ['*/a,b/*', '<x>'], false);
    has('<exclude-pattern>*/a,b/*</exclude-pattern>', $xml);
    has('<exclude-pattern>&lt;x&gt;</exclude-pattern>', $xml);
    lacks('<file>', $xml);
    ok(simplexml_load_string($xml) !== false);
});

test('ci: a job runs the integration tests against the real tools', function (): void {
    $ci = (string) file_get_contents(__DIR__ . '/../.github/workflows/ci.yml');
    has('real-tools:', $ci);
    has('PHP_UPGRADE_RULES_REAL_RECTOR:', $ci);
    has('PHP_UPGRADE_RULES_REAL_PHPCS:', $ci);
    has('php tests/run.php integration', $ci);
    // The same packages and constraints that the tool tells users to install.
    has(substr(\PhpUpgradeRules\Tools::INSTALL, strlen('composer require --dev ')), $ci);
    has('- cron:', $ci);
});

test('ci: the PHP matrix reaches the newest target version', function (): void {
    $ci = (string) file_get_contents(__DIR__ . '/../.github/workflows/ci.yml');
    $targets = \PhpUpgradeRules\Versions::TARGETS;
    has('"' . end($targets) . '"', $ci);
});
