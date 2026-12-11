<?php

declare(strict_types=1);

use PhpUpgradeRules\Cli;
use PhpUpgradeRules\FileGuard;

/** sha256 of every file under $dir/src. */
function srcHashes(string $dir): array
{
    $hashes = [];
    foreach (glob($dir . '/src/*.php') ?: [] as $file) {
        $hashes[basename($file)] = hash_file('sha256', $file);
    }
    return $hashes;
}

test('cli: check --to 8.4 lists safe, review and manual items and exits 1', function (): void {
    $dir = Temp::project();
    $before = srcHashes($dir);
    [$code, $out, $err] = cli($dir, ['check', 'src', '--to', '8.4']);
    same(1, $code, $err);
    has('php-upgrade-rules 0.1.0: code must run on PHP 8.4', $out);
    has('Tools: Rector 2.9.4, PHP_CodeSniffer 4.0.4 with PHPCompatibility', $out);
    has('Safe automatic fixes: 10', $out);
    has('Fixes that need review (never written by this tool): 7', $out);
    has('Manual changes: 5', $out);
    has('src/old_php5.php:15  mysql-removed (PHP 7.0)', $out);
    has('https://www.php.net/manual/en/migration70.incompatible.php#migration70.incompatible.removed-functions.mysql', $out);
    has('Summary: 10 safe, 7 to review, 5 manual, 0 errors.', $out);
    has('Next: php-upgrade-rules fix src --to 8.4', $out);
    same($before, srcHashes($dir), 'check never changes files');
});

test('cli: check --format json has the documented shape', function (): void {
    $dir = Temp::project();
    [$code, $out] = cli($dir, ['check', 'src', '--to', '8.6', '--format', 'json']);
    same(1, $code);
    $report = json($out);
    same('php-upgrade-rules', $report['tool']);
    same('8.6', $report['target']);
    same(null, $report['from']);
    same(['safe' => 16, 'review' => 8, 'manual' => 5, 'error' => 0], $report['summary']);
    same(['rector' => '2.9.4', 'phpcs' => '4.0.4'], $report['tools']);
    $lines = itemLines($report);
    ok(in_array('safe src/deprecated_php84_86.php:19 define-case-insensitive', $lines, true), implode("\n", $lines));
    ok(in_array('review src/old_php5.php:4 php4-constructor', $lines, true), implode("\n", $lines));
    foreach ($report['items'] as $item) {
        ok(str_starts_with((string) $item['source'], 'https://www.php.net/manual/en/migration'), json_encode($item));
        ok(in_array($item['kind'], ['safe', 'review', 'manual'], true));
    }
    same(3, count($report['diffs']['safe']));
    has('--- a/src/', $report['diffs']['safe'][0]['diff']);
});

test('cli: check --format md and --diff', function (): void {
    $dir = Temp::project();
    [, $md] = cli($dir, ['check', 'src', '--to', '8.4', '--format', 'md']);
    has('# PHP 8.4 upgrade report', $md);
    has('| Where | Rule | What changed in PHP | Source |', $md);
    has('| `src/old_php5.php:15` | `mysql-removed` |', $md);
    has('[php.net](https://www.php.net/manual/en/', $md);
    [, $text] = cli($dir, ['check', 'src', '--to', '8.4', '--diff']);
    has('+++ b/src/removed_in_php80.php', $text);
    has('-    $first = $cart{0};', $text);
});

test('cli: --from turns fixes that need newer PHP into review and widens testVersion', function (): void {
    $dir = Temp::project();
    $log = Temp::dir() . '/log.txt';
    [$code, $out] = cli($dir, ['check', 'src', '--to', '8.4', '--from', '7.4', '--format', 'json'], ['FAKE_LOG' => $log]);
    same(1, $code);
    $lines = itemLines(json($out));
    ok(in_array('review src/deprecated_php84_86.php:9 csv-escape-default', $lines, true), implode("\n", $lines));
    ok(in_array('review src/deprecated_php84_86.php:19 define-case-insensitive', $lines, true), implode("\n", $lines));
    has('<config name="testVersion" value="7.4-8.4"/>', (string) file_get_contents($log));
});

test('cli: --no-rector and --no-phpcs run one tool', function (): void {
    $dir = Temp::project();
    [, $out] = cli($dir, ['check', 'src', '--to', '8.4', '--no-rector', '--format', 'json']);
    $report = json($out);
    same(0, $report['summary']['safe']);
    same(['phpcs' => '4.0.4'], $report['tools']);
    [, $out] = cli($dir, ['check', 'src', '--to', '8.4', '--no-phpcs', '--format', 'json']);
    same(['safe' => 10, 'review' => 7, 'manual' => 0, 'error' => 0], json($out)['summary']);
    [$code, , $err] = cli($dir, ['check', 'src', '--to', '8.4', '--no-phpcs', '--no-rector']);
    same(2, $code);
    has('leave nothing to run', $err);
});

test('cli: --exclude-rule leaves a rule out of Rector and the report', function (): void {
    $dir = Temp::project();
    [, $out] = cli($dir, ['check', 'src', '--to', '8.4', '--no-phpcs', '--exclude-rule', 'ereg-removed', '--format', 'json']);
    $lines = implode("\n", itemLines(json($out)));
    lacks('ereg-removed', $lines);
    has('php4-constructor', $lines);
    [$code, , $err] = cli($dir, ['check', 'src', '--to', '8.4', '--exclude-rule', 'nope']);
    same(2, $code);
    has('unknown rule "nope"', $err);
});

test('cli: --wordpress uses PHPCompatibilityWP', function (): void {
    $dir = Temp::project();
    $log = Temp::dir() . '/log.txt';
    [, $out] = cli($dir, ['check', 'src', '--to', '8.4', '--no-rector', '--wordpress'], ['FAKE_LOG' => $log]);
    has('<rule ref="PHPCompatibilityWP"/>', (string) file_get_contents($log));
    has('with PHPCompatibilityWP', $out);
});

test('cli: fix shows the safe diff and changes nothing without --write', function (): void {
    $dir = Temp::project();
    $before = srcHashes($dir);
    [$code, $out] = cli($dir, ['fix', 'src', '--to', '8.6']);
    same(0, $code);
    has('--- a/src/deprecated_php81_83.php', $out);
    has('+        $hello = "Hello {$clean} on {$when}";', $out);
    has('3 file(s) with 16 safe fix(es) for PHP 8.6.', $out);
    has('No files were changed. Run the same command with --write to apply this diff.', $out);
    lacks('mb_convert_encoding', $out);
    same($before, srcHashes($dir));
    ok(!is_dir($dir . '/' . FileGuard::BACKUP_DIR), 'no backup without --write');
});

test('cli: fix --write backs up, applies only the safe diff and reports it', function (): void {
    $dir = Temp::project();
    $before = srcHashes($dir);
    [$code, $out, $err] = cli($dir, ['fix', 'src', '--to', '8.6', '--write']);
    same(0, $code, $err);
    has('Wrote 3 file(s). Backup of the old files: .php-upgrade-rules-backup/', $out);
    $after = srcHashes($dir);
    same($before['modern.php'], $after['modern.php']);
    same($before['old_php5.php'], $after['old_php5.php']);
    ok($before['removed_in_php80.php'] !== $after['removed_in_php80.php']);
    $fixed = (string) file_get_contents($dir . '/src/removed_in_php80.php');
    has('$first = $cart[0];', $fixed);
    has('create_function(', $fixed); // a review fix: left alone
    $backups = glob($dir . '/' . FileGuard::BACKUP_DIR . '/*/src/removed_in_php80.php') ?: [];
    same(1, count($backups));
    same($before['removed_in_php80.php'], hash_file('sha256', $backups[0]));
    foreach (glob(__DIR__ . '/fixtures/recorded/after-8.6/*.php') ?: [] as $file) {
        same(hash_file('sha256', $file), $after[basename($file)], basename($file) . ' is what real Rector wrote');
    }
});

test('cli: fix --write --no-backup makes no backup folder', function (): void {
    $dir = Temp::project();
    [$code] = cli($dir, ['fix', 'src', '--to', '8.6', '--write', '--no-backup']);
    same(0, $code);
    ok(!is_dir($dir . '/' . FileGuard::BACKUP_DIR));
});

test('cli: fix --write writes nothing when the diff does not fit the file', function (): void {
    $dir = Temp::project();
    $before = srcHashes($dir);
    [$code, , $err] = cli($dir, ['fix', 'src', '--to', '8.6', '--write'], ['FAKE_MODE' => 'baddiff']);
    same(3, $code);
    has('Error: nothing was written.', $err);
    has('the diff does not fit the file', $err);
    same($before, srcHashes($dir));
    ok(!is_dir($dir . '/' . FileGuard::BACKUP_DIR), 'no backup when nothing is written');
});

test('cli: fix refuses to write outside the current folder', function (): void {
    $dir = Temp::project();
    $other = Temp::project();
    [$code, , $err] = cli($dir, ['fix', $other . '/src', '--to', '8.6', '--write']);
    same(2, $code);
    has('only changes files inside the current folder', $err);
    [$code] = cli($dir, ['fix', $other . '/src', '--to', '8.6']);
    same(0, $code, 'a dry run outside the folder is allowed');
});

test('cli: fix writes nothing when Rector reports an error', function (): void {
    $dir = Temp::project();
    $before = srcHashes($dir);
    [$code, , $err] = cli($dir, ['fix', 'src', '--to', '8.6', '--write'], ['FAKE_MODE' => 'error']);
    same(3, $code);
    has('nothing was written', $err);
    same($before, srcHashes($dir));
});

test('cli: tool problems exit 3 with a clear message', function (): void {
    $dir = Temp::project();
    [$code, , $err] = cli($dir, ['check', 'src', '--to', '8.4'], ['FAKE_MODE' => 'old']);
    same(3, $code);
    has('Rector 2.9 or a later 2.x version is needed; found 1.2.0', $err);
    [$code, , $err] = cli($dir, ['check', 'src', '--to', '8.4', '--no-rector'], ['FAKE_MODE' => 'nostandard']);
    same(3, $code);
    has('the PHPCompatibility standard is not installed', $err);
    [$code, , $err] = cli($dir, ['check', 'src', '--to', '8.4', '--no-phpcs'], ['FAKE_MODE' => 'garbage']);
    same(3, $code);
    has('Rector did not return a JSON report', $err);
    [$code, , $err] = cli($dir, ['check', 'src', '--to', '8.4'], ['PHP_UPGRADE_RULES_RECTOR' => $dir . '/missing']);
    same(3, $code);
    has('rector not found at', $err);
    [$code, $out] = cli($dir, ['check', 'src', '--to', '8.4', '--no-phpcs'], ['FAKE_MODE' => 'error']);
    same(3, $code);
    has('Syntax error, unexpected T_STRING', $out);
});

test('cli: usage errors exit 2', function (): void {
    $dir = Temp::project();
    $cases = [
        [['check', 'src'], '--to is required'],
        [['check', 'src', '--to', '9.1'], '--to must be one of'],
        [['check', 'src', '--to', '8.4', '--from', '8.4'], '--from must be older than --to'],
        [['check', '--to', '8.4'], 'give at least one file or folder'],
        [['check', 'nope', '--to', '8.4'], 'nope does not exist'],
        [['check', 'src', '--to', '8.4', '--write'], '--write does not apply to this command'],
        [['check', 'src', '--to', '8.4', '--format', 'xml'], '--format must be'],
        [['check', 'src', '--to', '8.4', '--to', '8.5'], '--to was given twice'],
        [['check', 'src', '--bogus'], 'unknown option --bogus'],
        [['frobnicate'], 'unknown command "frobnicate"'],
        [['config', 'eslint', '--to', '8.4'], 'config needs one of'],
        [['config', 'rector', '--to', '8.4', '--fix', 'some'], '--fix must be safe, review or all'],
        [['rules', 'src'], 'rules takes no paths'],
    ];
    foreach ($cases as [$args, $message]) {
        [$code, , $err] = cli($dir, $args);
        same(2, $code, implode(' ', $args));
        has($message, $err);
    }
    [$code, $out] = cli($dir, []);
    same(2, $code);
    has('Usage:', $out);
});

test('cli: help, version, rules, versions and config', function (): void {
    $dir = Temp::dir();
    [$code, $out] = cli($dir, ['--help']);
    same(0, $code);
    has('Exit codes: 0 nothing to change, 1 changes found, 2 usage error, 3 a tool failed.', $out);
    same([0, "php-upgrade-rules 0.1.0\n", ''], cli($dir, ['--version']));

    [$code, $out] = cli($dir, ['rules', '--to', '8.0']);
    same(0, $code);
    has('php4-constructor', $out);
    lacks('dollar-brace-interpolation', $out);
    $rules = json(cli($dir, ['rules', '--format', 'json'])[1]);
    ok(count($rules) >= 30);
    foreach ($rules as $rule) {
        same($rule['fix'], $rule['fix_for_from'], $rule['id']);
        ok(str_starts_with($rule['source'], 'https://www.php.net/manual/en/migration'), $rule['id']);
    }
    $from = json(cli($dir, ['rules', '--from', '7.0', '--format', 'json'])[1]);
    $nullable = array_values(array_filter($from, static fn (array $r): bool => $r['id'] === 'implicitly-nullable-parameter'))[0];
    same('review', $nullable['fix_for_from']);
    has('| `ereg-removed` | 7.0 |', cli($dir, ['rules', '--format', 'md'])[1]);

    [$code, $out] = cli($dir, ['versions']);
    same(0, $code);
    has('8.6  active support', $out);
    has('8.1  end of life', $out);
    has('WordPress 7.2', $out);
    $versions = json(cli($dir, ['versions', '--format', 'json'])[1]);
    same('2026-12-11', $versions['checked']);

    [$code, $out] = cli($dir, ['config', 'rector', '--to', '8.4', '--fix', 'all']);
    same(0, $code);
    has('Php4ConstructorRector', $out);
    has('UnsetCastRector', $out);
    lintPhp($out);
    [$code, $out] = cli($dir, ['config', 'phpcs', '--to', '8.4', '--from', '7.4', '--wordpress']);
    same(0, $code);
    has('value="7.4-8.4"', $out);
});

test('cli: the bin script runs as a separate process', function (): void {
    $bin = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../bin/php-upgrade-rules');
    exec("$bin --version 2>&1", $out, $status);
    same(0, $status);
    same(['php-upgrade-rules ' . Cli::VERSION], $out);
    exec("$bin check 2>&1", $out2, $status2);
    same(2, $status2);
});

test('docs: docs/RULES.md matches the catalog', function (): void {
    [, $md] = cli(Temp::dir(), ['rules', '--format', 'md']);
    $doc = str_replace("\r\n", "\n", (string) file_get_contents(__DIR__ . '/../docs/RULES.md'));
    ok(str_ends_with($doc, $md), 'docs/RULES.md is out of date; regenerate it with: php bin/php-upgrade-rules rules --format md');
});

test('cli: the "Next:" hint keeps --skip and --exclude-rule', function (): void {
    $dir = Temp::project();
    [, $out] = cli($dir, ['check', 'src', '--to', '8.4', '--no-phpcs', '--skip', '*/legacy/*', '--exclude-rule', 'ereg-removed']);
    has("Next: php-upgrade-rules fix src --to 8.4 --skip '*/legacy/*' --exclude-rule ereg-removed shows the safe diff", $out);
});

/** Makes a symbolic link, or skips the test where links cannot be made (Windows without the right). */
function linkOrSkip(string $target, string $link): void
{
    if (@symlink($target, $link)) {
        return;
    }
    if (DIRECTORY_SEPARATOR === '\\' && is_dir($target)) {
        // Windows without the symlink right: a junction works for folders.
        exec('cmd /c mklink /J ' . escapeshellarg(str_replace('/', '\\', $link)) . ' ' . escapeshellarg(str_replace('/', '\\', $target)) . ' >NUL 2>&1', $out, $status);
        if ($status === 0 && is_dir($link)) {
            return;
        }
    }
    throw new Skipped('cannot create symbolic links here');
}

test('cli: fix --write refuses a file that is a link to somewhere outside the folder', function (): void {
    $dir = Temp::project();
    $outside = Temp::dir();
    copy($dir . '/src/removed_in_php80.php', $outside . '/victim.php');
    unlink($dir . '/src/removed_in_php80.php');
    linkOrSkip($outside . '/victim.php', $dir . '/src/removed_in_php80.php');
    $victim = hash_file('sha256', $outside . '/victim.php');
    [$code, , $err] = cli($dir, ['fix', 'src', '--to', '8.6', '--write']);
    same(3, $code, $err);
    has('Error: nothing was written.', $err);
    has('src/removed_in_php80.php is a link, is missing or resolves outside the current folder', $err);
    same($victim, hash_file('sha256', $outside . '/victim.php'));
});

test('cli: fix --write refuses a backup folder that is not a plain folder', function (): void {
    $dir = Temp::project();
    file_put_contents($dir . '/' . FileGuard::BACKUP_DIR, 'not a folder');
    $before = srcHashes($dir);
    [$code, , $err] = cli($dir, ['fix', 'src', '--to', '8.6', '--write']);
    same(2, $code);
    has('is a link, a junction or not a folder', $err);
    same($before, srcHashes($dir));
    [$code] = cli($dir, ['fix', 'src', '--to', '8.6', '--write', '--no-backup']);
    same(0, $code, '--no-backup does not need the folder');
});

test('cli: fix --write refuses a backup folder that links outside', function (): void {
    $dir = Temp::project();
    $outside = Temp::dir();
    linkOrSkip($outside, $dir . '/' . FileGuard::BACKUP_DIR);
    [$code, , $err] = cli($dir, ['fix', 'src', '--to', '8.6', '--write']);
    same(2, $code);
    has('is a link, a junction or not a folder', $err);
    same([], array_values(array_diff(scandir($outside) ?: [], ['.', '..'])));
});

test('cli: a folder reached through a link is still the current folder', function (): void {
    $dir = Temp::project();
    $via = Temp::dir() . '/via';
    linkOrSkip($dir, $via);
    [$code, $out, $err] = cli($via, ['fix', 'src', '--to', '8.6', '--write', '--no-backup']);
    same(0, $code, $err);
    has('Wrote 3 file(s).', $out);
});

test('cli: files that are not UTF-8 are left out of Rector and reported', function (): void {
    $dir = Temp::project();
    file_put_contents($dir . '/src/latin1.php', "<?php\n\$z = 'caf\xe9';\n\$q = is_real(1.0);\n");
    $log = Temp::dir() . '/log.txt';
    [$code, $out] = cli($dir, ['check', 'src', '--to', '8.4', '--no-phpcs'], ['FAKE_LOG' => $log]);
    same(3, $code);
    has('src/latin1.php  encoding', $out);
    has('Not valid UTF-8, so Rector did not check this file.', $out);
    has('Safe automatic fixes: 10', $out);
    [$code, $out, $err] = cli($dir, ['fix', 'src', '--to', '8.6', '--write', '--no-backup']);
    same(0, $code, $err);
    has('Warning: skipped src/latin1.php because it is not valid UTF-8.', $err);
    has('Wrote 3 file(s).', $out);
    has("caf\xe9", (string) file_get_contents($dir . '/src/latin1.php'));
});

test('cli: an unexpected report shape ends with exit code 3, not a crash', function (): void {
    $dir = Temp::project();
    [$code, , $err] = cli($dir, ['check', 'src', '--to', '8.4', '--no-phpcs'], ['FAKE_MODE' => 'weird']);
    same(3, $code);
    has('Error: ', $err);
});

test('cli: Rector is only ever run as a dry run', function (): void {
    $dir = Temp::project();
    $log = Temp::dir() . '/log.txt';
    [$code] = cli($dir, ['fix', 'src', '--to', '8.6', '--write'], ['FAKE_LOG' => $log]);
    same(0, $code);
    foreach (file($log, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (str_starts_with($line, 'rector process')) {
            has('--dry-run', $line);
        }
    }
});

test('cli: the "Next:" hint is quoted for the shell and uses -- before a path that starts with -', function (): void {
    $dir = Temp::dir();
    mkdir($dir . "/-my src's");
    foreach (glob(__DIR__ . '/fixtures/legacy/*.php') ?: [] as $file) {
        copy($file, $dir . "/-my src's/" . basename($file));
    }
    [, $out] = cli($dir, ['check', '--to', '8.4', '--no-phpcs', '--', "-my src's"]);
    has("Next: php-upgrade-rules fix --to 8.4 -- '-my src'\\''s' shows the safe diff", $out);
});

test('cli: Markdown output escapes backticks in paths', function (): void {
    $dir = Temp::dir();
    mkdir($dir . '/a`b');
    foreach (glob(__DIR__ . '/fixtures/legacy/*.php') ?: [] as $file) {
        copy($file, $dir . '/a`b/' . basename($file));
    }
    [, $md] = cli($dir, ['check', 'a`b', '--to', '8.4', '--no-phpcs', '--format', 'md']);
    has('- Checked: `` a`b ``', $md);
    has('| `` a`b/old_php5.php:4 `` |', $md);
});

test('file guard: a file under a linked folder that points outside may not be written', function (): void {
    $dir = Temp::project();
    $outside = Temp::dir();
    file_put_contents($outside . '/victim.php', "<?php\n");
    linkOrSkip($outside, $dir . '/src/sub');
    same(null, FileGuard::writable($dir . '/src/sub/victim.php', $dir));
    same(null, FileGuard::writable($dir . '/src/missing.php', $dir));
    same(FileGuard::normal((string) realpath($dir . '/src/modern.php')), FileGuard::writable($dir . '/src/modern.php', $dir));
    ok(!isset(FileGuard::snapshot([$dir . '/src'])[FileGuard::normal($outside . '/victim.php')]));
});
