<?php

declare(strict_types=1);

namespace PhpUpgradeRules;

/** The php-upgrade-rules command line. */
final class Cli
{
    public const VERSION = '0.1.0';

    public const OK = 0;
    public const FOUND = 1;
    public const USAGE = 2;
    public const TOOL = 3;

    private const VALUE_OPTIONS = ['to', 'from', 'format', 'rector', 'phpcs', 'skip', 'exclude-rule', 'fix'];
    private const FLAG_OPTIONS = ['wordpress', 'diff', 'write', 'no-backup', 'no-rector', 'no-phpcs', 'help', 'version'];
    private const REPEATABLE = ['skip', 'exclude-rule'];

    private const HELP = <<<'TXT'
php-upgrade-rules - upgrade rules for old PHP code, with a report that cites php.net

Usage:
  php-upgrade-rules check <path>... --to <version> [options]
  php-upgrade-rules fix <path>... --to <version> [--write] [options]
  php-upgrade-rules rules [--to <version>] [--format text|json|md]
  php-upgrade-rules config rector|phpcs --to <version> [options]
  php-upgrade-rules versions [--format text|json]

Commands:
  check     Run Rector (dry run) and PHPCompatibility and list every change,
            marked as a safe fix, a fix that needs review, or a manual change.
  fix       Show the diff of the safe fixes. Files change only with --write.
  rules     List the rules and the php.net entry each one comes from.
  config    Print a rector.php or phpcs.xml.dist with the same rules.
  versions  Print PHP support dates and WordPress/WooCommerce requirements.

Options:
  --to <version>        PHP version the code must run on (7.0 to 8.6). Required.
  --from <version>      PHP version the code must still run on during the move.
  --wordpress           Use PHPCompatibilityWP (knows the WordPress polyfills).
  --format <name>       text (default), json or md (check, rules); text or json (versions).
  --diff                With check: print the diffs too.
  --write               With fix: apply the safe fixes after showing the diff.
  --no-backup           With fix --write: do not copy the files first.
  --skip <pattern>      Leave out matching paths, for example */legacy/* (repeatable).
  --exclude-rule <id>   Leave out a rule (repeatable). See "rules" for ids.
  --fix <level>         With config rector: safe (default), review or all.
  --rector <path>       Rector to use. Default: $PHP_UPGRADE_RULES_RECTOR, then vendor/bin/rector.
  --phpcs <path>        PHP_CodeSniffer to use. Default: $PHP_UPGRADE_RULES_PHPCS, then vendor/bin/phpcs.
  --no-rector           With check: run PHPCompatibility only.
  --no-phpcs            With check: run Rector only.

Exit codes: 0 nothing to change, 1 changes found, 2 usage error, 3 a tool failed.
TXT;

    private readonly string $cwd;

    /** @var resource */
    private $stdout;
    /** @var resource */
    private $stderr;

    /**
     * @param resource|null $stdout
     * @param resource|null $stderr
     */
    public function __construct(string $cwd, $stdout = null, $stderr = null)
    {
        // The real path, so a folder reached through a junction or link is compared correctly.
        $real = realpath($cwd);
        $this->cwd = FileGuard::normal($real !== false ? $real : $cwd);
        $this->stdout = $stdout ?? STDOUT;
        $this->stderr = $stderr ?? STDERR;
    }

    /** @param list<string> $argv arguments without the program name */
    public function run(array $argv): int
    {
        try {
            [$command, $args, $opts] = self::parse($argv);
            if (isset($opts['version'])) {
                $this->out('php-upgrade-rules ' . self::VERSION . "\n");
                return self::OK;
            }
            if ($command === null || isset($opts['help']) || $command === 'help') {
                $this->out(self::HELP . "\n");
                return $command === null && !isset($opts['help']) ? self::USAGE : self::OK;
            }
            return match ($command) {
                'check' => $this->check($args, $opts),
                'fix' => $this->fix($args, $opts),
                'rules' => $this->rules($args, $opts),
                'config' => $this->config($args, $opts),
                'versions' => $this->versions($args, $opts),
                default => throw new UsageError("unknown command \"$command\". Run php-upgrade-rules --help."),
            };
        } catch (UsageError $e) {
            $this->err('Error: ' . $e->getMessage() . "\n");
            return self::USAGE;
        } catch (ToolError $e) {
            $this->err('Error: ' . $e->getMessage() . "\n");
            return self::TOOL;
        } catch (\Throwable $e) {
            $this->err('Error: ' . $e->getMessage() . "\n");
            return self::TOOL;
        }
    }

    /**
     * @param list<string> $args
     * @param array<string, mixed> $opts
     */
    private function check(array $args, array $opts): int
    {
        $this->allow($opts, ['to', 'from', 'wordpress', 'format', 'diff', 'rector', 'phpcs', 'no-rector', 'no-phpcs', 'skip', 'exclude-rule']);
        [$target, $from] = $this->versionsFrom($opts);
        $format = $this->format($opts, ['text', 'json', 'md']);
        $paths = $this->paths($args);
        $catalog = $this->catalog($target, $opts);
        $skip = RectorConfig::skipPatterns($opts['skip'] ?? []);
        if (isset($opts['no-rector'], $opts['no-phpcs'])) {
            throw new UsageError('--no-rector and --no-phpcs together leave nothing to run');
        }
        $tools = new Tools($this->cwd);
        $analysis = new Analysis($catalog, $from);
        if (!isset($opts['no-rector'])) {
            $rector = $tools->find('rector', $opts['rector'] ?? null);
            $tools->rectorVersion($rector);
            $badFiles = FileGuard::nonUtf8($paths['real'], $skip);
            $analysis->addNotUtf8($badFiles);
            foreach (['safe', 'review'] as $kind) {
                $rules = $catalog->withFix($kind, $from);
                if ($rules !== []) {
                    $analysis->addRector($tools->rector($rector, $rules, $target, $paths['real'], [...$skip, ...$badFiles], true), $kind);
                }
            }
        }
        if (!isset($opts['no-phpcs'])) {
            $standard = isset($opts['wordpress']) ? 'PHPCompatibilityWP' : 'PHPCompatibility';
            $phpcs = $tools->find('phpcs', $opts['phpcs'] ?? null);
            $tools->phpcsVersion($phpcs, $standard);
            $analysis->addPhpcs($tools->phpcs($phpcs, $standard, self::testVersion($target, $from), $paths['real'], $skip));
        }
        $report = new Report($analysis, $target, $from, $paths['shown'], $this->cwd, $tools->versions(), self::today(),
            isset($opts['wordpress']), self::hintOptions($opts));
        $this->out(match ($format) {
            'json' => $report->json(),
            'md' => $report->markdown(),
            default => $report->text(isset($opts['diff'])),
        });
        $counts = $analysis->counts();
        if ($counts['error'] > 0) {
            return self::TOOL;
        }
        return $counts['safe'] + $counts['review'] + $counts['manual'] > 0 ? self::FOUND : self::OK;
    }

    /**
     * @param list<string> $args
     * @param array<string, mixed> $opts
     */
    private function fix(array $args, array $opts): int
    {
        $this->allow($opts, ['to', 'from', 'write', 'no-backup', 'rector', 'skip', 'exclude-rule']);
        [$target, $from] = $this->versionsFrom($opts);
        $paths = $this->paths($args);
        $write = isset($opts['write']);
        if ($write) {
            foreach ($paths['real'] as $i => $path) {
                if (FileGuard::relative($path, $this->cwd) === null) {
                    throw new UsageError("--write only changes files inside the current folder; {$paths['shown'][$i]} is outside it");
                }
            }
            if (!isset($opts['no-backup'])) {
                FileGuard::checkBackupDir($this->cwd);
            }
        }
        $catalog = $this->catalog($target, $opts);
        $rules = $catalog->withFix('safe', $from);
        $skip = RectorConfig::skipPatterns($opts['skip'] ?? []);
        if ($rules === []) {
            $this->out("No safe fixes exist for PHP $target. Run check to see other changes.\n");
            return self::OK;
        }
        $tools = new Tools($this->cwd);
        $rector = $tools->find('rector', $opts['rector'] ?? null);
        $tools->rectorVersion($rector);

        $badFiles = FileGuard::nonUtf8($paths['real'], $skip);
        $before = FileGuard::snapshot($paths['real']);
        $analysis = new Analysis($catalog, $from);
        $analysis->addRector($tools->rector($rector, $rules, $target, $paths['real'], [...$skip, ...$badFiles], true), 'safe');
        $report = new Report($analysis, $target, $from, $paths['shown'], $this->cwd, $tools->versions(), self::today(),
            false, self::hintOptions($opts));
        foreach ($badFiles as $file) {
            $this->err('Warning: skipped ' . $report->display($file) . " because it is not valid UTF-8. Save it as UTF-8 to include it.\n");
        }
        $counts = $analysis->counts();
        if ($counts['error'] > 0) {
            $this->out($report->text(false));
            $this->err("Error: Rector could not process every file, so nothing was written.\n");
            return self::TOOL;
        }
        $expected = array_keys($analysis->diffs['safe']);
        if ($expected === []) {
            $this->out("No safe fixes needed for PHP $target in " . implode(', ', $paths['shown']) . ".\n");
            return self::OK;
        }
        $this->out($report->diffText('safe'));
        $this->out("\n" . count($expected) . ' file(s) with ' . $counts['safe'] . " safe fix(es) for PHP $target.\n");
        if (!$write) {
            $this->out("No files were changed. Run the same command with --write to apply this diff.\n"
                . "Fixes that need review and manual changes are listed by: php-upgrade-rules check\n");
            return self::OK;
        }
        return $this->write($analysis->diffs['safe'], $before, $report, !isset($opts['no-backup']));
    }

    /**
     * Writes the dry-run diffs. Rector does not write anything itself: the diff it showed is
     * applied here, only to plain files inside the current folder that have not changed since.
     *
     * @param array<string, string> $diffs file => diff
     * @param array<string, string> $before file => sha256 before the dry run
     */
    private function write(array $diffs, array $before, Report $report, bool $backup): int
    {
        $new = [];
        $problems = [];
        foreach ($diffs as $file => $diff) {
            $real = FileGuard::writable($file, $this->cwd);
            if ($real === null) {
                $problems[] = $report->display($file) . ' is a link, is missing or resolves outside the current folder';
                continue;
            }
            if (!isset($before[$real]) || hash_file('sha256', $real) !== $before[$real]) {
                $problems[] = $report->display($file) . ' changed while the diff was being made';
                continue;
            }
            try {
                $new[$real] = Patch::apply((string) file_get_contents($real), $diff);
            } catch (\UnexpectedValueException $e) {
                $problems[] = $report->display($file) . ': the diff does not fit the file (' . $e->getMessage() . ')';
            }
        }
        if ($problems !== []) {
            $this->err("Error: nothing was written.\n");
            foreach ($problems as $problem) {
                $this->err("  $problem\n");
            }
            return self::TOOL;
        }

        $where = '';
        if ($backup) {
            try {
                $where = ' Backup of the old files: ' . $report->display(FileGuard::backup(array_keys($new), $this->cwd, gmdate('Ymd-His')));
            } catch (\RuntimeException $e) {
                $this->err('Error: the backup failed, so nothing was written: ' . $e->getMessage() . "\n");
                return self::TOOL;
            }
        }
        $written = [];
        foreach ($new as $file => $content) {
            try {
                FileGuard::replace($file, $content);
                $written[] = $file;
            } catch (\RuntimeException $e) {
                $this->err('Error: ' . $e->getMessage() . '. Written so far: ' . count($written) . ' of ' . count($new) . " file(s).$where\n");
                return self::TOOL;
            }
        }
        $this->out('Wrote ' . count($written) . " file(s).$where\n");
        return self::OK;
    }

    /**
     * --skip and --exclude-rule, repeated in the "Next:" hint of a report.
     *
     * @param array<string, mixed> $opts
     * @return list<string>
     */
    private static function hintOptions(array $opts): array
    {
        $hint = [];
        foreach ($opts['skip'] ?? [] as $pattern) {
            array_push($hint, '--skip', $pattern);
        }
        foreach ($opts['exclude-rule'] ?? [] as $id) {
            array_push($hint, '--exclude-rule', $id);
        }
        return $hint;
    }

    /**
     * @param list<string> $args
     * @param array<string, mixed> $opts
     */
    private function rules(array $args, array $opts): int
    {
        $this->allow($opts, ['to', 'from', 'format', 'exclude-rule']);
        if ($args !== []) {
            throw new UsageError('rules takes no paths');
        }
        $format = $this->format($opts, ['text', 'json', 'md']);
        $from = $this->version($opts['from'] ?? null, '--from');
        $catalog = Catalog::load();
        if (isset($opts['to'])) {
            $catalog = $this->catalog($this->version($opts['to'], '--to'), $opts);
        }
        if ($format === 'json') {
            $rows = array_map(static function (Rule $r) use ($from): array {
                return ['fix_for_from' => $r->fixFor($from)] + $r->toArray();
            }, $catalog->rules);
            $this->out(json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
            return self::OK;
        }
        if ($format === 'md') {
            $out = "| Rule | PHP | Change | Fix | Source |\n|---|---|---|---|---|\n";
            foreach ($catalog->rules as $r) {
                $out .= "| `{$r->id}` | {$r->php} | " . str_replace('|', '\\|', $r->title) . " | {$r->fixFor($from)} | [php.net]({$r->url()}) |\n";
            }
            $this->out($out);
            return self::OK;
        }
        $out = '';
        foreach ($catalog->rules as $r) {
            $out .= str_pad($r->id, 32) . ' PHP ' . str_pad($r->php, 4) . ' ' . str_pad($r->fixFor($from), 7) . $r->title . "\n";
            $out .= str_repeat(' ', 46) . $r->url() . "\n";
        }
        $out .= count($catalog->rules) . " rules.\n";
        $this->out($out);
        return self::OK;
    }

    /**
     * @param list<string> $args
     * @param array<string, mixed> $opts
     */
    private function config(array $args, array $opts): int
    {
        $this->allow($opts, ['to', 'from', 'wordpress', 'fix', 'skip', 'exclude-rule']);
        $which = $args[0] ?? '';
        if (count($args) !== 1 || !in_array($which, ['rector', 'phpcs'], true)) {
            throw new UsageError('config needs one of: rector, phpcs');
        }
        [$target, $from] = $this->versionsFrom($opts);
        if ($which === 'phpcs') {
            if (isset($opts['fix'])) {
                throw new UsageError('--fix is for config rector');
            }
            $this->out(self::phpcsXml($target, $from, isset($opts['wordpress']), $opts['skip'] ?? []));
            return self::OK;
        }
        if (isset($opts['wordpress'])) {
            throw new UsageError('--wordpress is for config phpcs');
        }
        $level = $opts['fix'] ?? 'safe';
        $catalog = $this->catalog($target, $opts);
        $rules = match ($level) {
            'safe' => $catalog->withFix('safe', $from),
            'review' => $catalog->withFix('review', $from),
            'all' => [...$catalog->withFix('safe', $from), ...$catalog->withFix('review', $from)],
            default => throw new UsageError('--fix must be safe, review or all'),
        };
        if ($rules === []) {
            throw new UsageError("there are no $level Rector rules for PHP $target");
        }
        $this->out(RectorConfig::render($rules, $target, null, $opts['skip'] ?? []));
        return self::OK;
    }

    /**
     * @param list<string> $args
     * @param array<string, mixed> $opts
     */
    private function versions(array $args, array $opts): int
    {
        $this->allow($opts, ['format']);
        if ($args !== []) {
            throw new UsageError('versions takes no arguments');
        }
        $format = $this->format($opts, ['text', 'json']);
        $today = self::today();
        $branches = [];
        foreach (Versions::BRANCHES as $branch => [$released, $active, $security]) {
            $branches[] = ['branch' => $branch, 'released' => $released ?: null, 'active_until' => $active ?: null,
                'security_until' => $security, 'status' => Versions::status($branch, $today)];
        }
        if ($format === 'json') {
            $this->out(json_encode([
                'checked' => Versions::CHECKED, 'today' => $today,
                'sources' => [Versions::PHP_SOURCE, Versions::PHP_EOL_SOURCE],
                'php' => $branches, 'platforms' => Versions::PLATFORMS,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
            return self::OK;
        }
        $labels = ['active' => 'active support', 'security' => 'security fixes only', 'eol' => 'end of life'];
        $out = "PHP branches (from php.net, checked " . Versions::CHECKED . "; status on $today)\n";
        foreach (array_reverse($branches) as $b) {
            $out .= '  ' . str_pad($b['branch'], 5) . str_pad($labels[$b['status']], 21)
                . ($b['status'] === 'eol' ? 'ended ' : 'security fixes until ') . $b['security_until'] . "\n";
        }
        $out .= "\nPlatforms\n";
        foreach (Versions::PLATFORMS as $p) {
            $out .= '  ' . str_pad($p['name'], 18) . 'needs PHP ' . $p['minimum'] . '+. ' . $p['note'] . "\n";
        }
        $out .= "\nSources: " . Versions::PHP_SOURCE . ', ' . Versions::PHP_EOL_SOURCE . "\n";
        $this->out($out);
        return self::OK;
    }

    /** @param list<string> $skip */
    public static function phpcsXml(string $target, ?string $from, bool $wordpress, array $skip): string
    {
        return PhpcsRuleset::render($wordpress ? 'PHPCompatibilityWP' : 'PHPCompatibility', self::testVersion($target, $from), $skip, true);
    }

    /** PHPCompatibility testVersion: the target alone, or from-target. */
    public static function testVersion(string $target, ?string $from): string
    {
        return $from === null ? $target : "$from-$target";
    }

    /**
     * @param list<string> $argv
     * @return array{0: string|null, 1: list<string>, 2: array<string, mixed>}
     */
    public static function parse(array $argv): array
    {
        $command = null;
        $args = [];
        $opts = [];
        $count = count($argv);
        $onlyArgs = false;
        for ($i = 0; $i < $count; $i++) {
            $arg = $argv[$i];
            if (!$onlyArgs && $arg === '--') {
                $onlyArgs = true;
                continue;
            }
            if (!$onlyArgs && str_starts_with($arg, '--')) {
                $name = substr($arg, 2);
                $value = null;
                if (str_contains($name, '=')) {
                    [$name, $value] = explode('=', $name, 2);
                }
                if (in_array($name, self::VALUE_OPTIONS, true)) {
                    if ($value === null) {
                        if (!isset($argv[$i + 1])) {
                            throw new UsageError("--$name needs a value");
                        }
                        $value = $argv[++$i];
                    }
                    if (in_array($name, self::REPEATABLE, true)) {
                        $opts[$name][] = $value;
                    } elseif (isset($opts[$name])) {
                        throw new UsageError("--$name was given twice");
                    } else {
                        $opts[$name] = $value;
                    }
                    continue;
                }
                if (in_array($name, self::FLAG_OPTIONS, true)) {
                    if ($value !== null) {
                        throw new UsageError("--$name takes no value");
                    }
                    $opts[$name] = true;
                    continue;
                }
                throw new UsageError("unknown option --$name");
            }
            if (!$onlyArgs && $arg !== '-' && str_starts_with($arg, '-')) {
                if ($arg === '-h') {
                    $opts['help'] = true;
                    continue;
                }
                throw new UsageError("unknown option $arg");
            }
            if ($command === null) {
                $command = $arg;
            } else {
                $args[] = $arg;
            }
        }
        return [$command, $args, $opts];
    }

    /**
     * @param array<string, mixed> $opts
     * @param list<string> $allowed
     */
    private function allow(array $opts, array $allowed): void
    {
        foreach (array_keys($opts) as $name) {
            if (!in_array($name, $allowed, true)) {
                throw new UsageError("--$name does not apply to this command");
            }
        }
    }

    /**
     * @param array<string, mixed> $opts
     * @return array{0: string, 1: string|null}
     */
    private function versionsFrom(array $opts): array
    {
        if (!isset($opts['to'])) {
            throw new UsageError('--to is required, for example --to 8.4. Run "php-upgrade-rules versions" to choose.');
        }
        $target = $this->version($opts['to'], '--to');
        $from = $this->version($opts['from'] ?? null, '--from');
        if ($from !== null && version_compare($from, $target, '>=')) {
            throw new UsageError('--from must be older than --to');
        }
        return [$target, $from];
    }

    private function version(?string $value, string $name): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!Versions::isTarget($value)) {
            throw new UsageError("$name must be one of " . implode(', ', Versions::TARGETS) . "; got \"$value\"");
        }
        return $value;
    }

    /** @param array<string, mixed> $opts */
    private function catalog(string $target, array $opts): Catalog
    {
        $catalog = Catalog::load();
        foreach ($opts['exclude-rule'] ?? [] as $id) {
            if ($catalog->get($id) === null) {
                throw new UsageError("unknown rule \"$id\" in --exclude-rule. Run php-upgrade-rules rules to see the ids.");
            }
        }
        return $catalog->forTarget($target, $opts['exclude-rule'] ?? []);
    }

    /**
     * @param array<string, mixed> $opts
     * @param list<string> $allowed
     */
    private function format(array $opts, array $allowed): string
    {
        $format = $opts['format'] ?? 'text';
        if (!in_array($format, $allowed, true)) {
            throw new UsageError('--format must be ' . implode(', ', $allowed));
        }
        return $format;
    }

    /**
     * @param list<string> $args
     * @return array{real: list<string>, shown: list<string>}
     */
    private function paths(array $args): array
    {
        if ($args === []) {
            throw new UsageError('give at least one file or folder to check, for example: src');
        }
        $real = [];
        foreach ($args as $arg) {
            $full = self::isAbsolute($arg) ? $arg : $this->cwd . DIRECTORY_SEPARATOR . $arg;
            $path = realpath($full);
            if ($path === false) {
                throw new UsageError("$arg does not exist");
            }
            $real[] = FileGuard::normal($path);
        }
        return ['real' => $real, 'shown' => array_values($args)];
    }

    private static function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/') || str_starts_with($path, '\\') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
    }

    private static function today(): string
    {
        $env = getenv('PHP_UPGRADE_RULES_TODAY');
        return is_string($env) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $env) === 1 ? $env : gmdate('Y-m-d');
    }

    private function out(string $text): void
    {
        fwrite($this->stdout, $text);
    }

    private function err(string $text): void
    {
        fwrite($this->stderr, $text);
    }
}
