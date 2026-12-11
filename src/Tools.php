<?php

declare(strict_types=1);

namespace PhpUpgradeRules;

/** Finds Rector and PHP_CodeSniffer, checks their versions and runs them. */
final class Tools
{
    public const INSTALL = 'composer require --dev rector/rector:^2.9 squizlabs/php_codesniffer:^4.0 "phpcompatibility/php-compatibility:^10.0@alpha"';

    /** @var array<string, string> */
    private array $versions = [];

    public function __construct(private readonly string $cwd)
    {
    }

    /** Explicit path, then environment variable, then vendor/bin folders. */
    public function find(string $tool, ?string $explicit): string
    {
        if ($explicit !== null && $explicit !== '') {
            if (!is_file($explicit)) {
                throw new ToolError("$tool not found at $explicit");
            }
            return $explicit;
        }
        $env = getenv('PHP_UPGRADE_RULES_' . strtoupper($tool));
        if (is_string($env) && $env !== '') {
            if (!is_file($env)) {
                throw new ToolError("$tool not found at $env (from PHP_UPGRADE_RULES_" . strtoupper($tool) . ')');
            }
            return $env;
        }
        $candidates = [$this->cwd . '/vendor/bin/' . $tool];
        if (basename(dirname(__DIR__, 3)) === 'vendor') {
            // Installed as a Composer package: vendor/malik7mb7/php-upgrade-rules/src
            $candidates[] = dirname(__DIR__, 3) . '/bin/' . $tool;
        }
        $candidates[] = dirname(__DIR__) . '/vendor/bin/' . $tool; // a clone with its own vendor folder
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        throw new ToolError("$tool was not found. Install the tools in your project with:\n  " . self::INSTALL
            . "\nor give the path with --$tool=PATH.");
    }

    public function rectorVersion(string $rector): string
    {
        $p = Process::run([...Process::launcher($rector), '--version', '--no-ansi'], $this->cwd);
        if (preg_match('/Rector (\d+)\.(\d+)\.(\d+)/', $p->stdout, $m) !== 1) {
            throw new ToolError("cannot read the Rector version from $rector");
        }
        if ((int) $m[1] !== 2 || (int) $m[2] < 9) {
            throw new ToolError("Rector 2.9 or a later 2.x version is needed; found {$m[1]}.{$m[2]}.{$m[3]}");
        }
        return $this->versions['rector'] = "{$m[1]}.{$m[2]}.{$m[3]}";
    }

    public function phpcsVersion(string $phpcs, string $standard): string
    {
        $p = Process::run([...Process::launcher($phpcs), '--version'], $this->cwd);
        if (preg_match('/version (\d+)\.(\d+)\.(\d+)/', $p->stdout, $m) !== 1) {
            throw new ToolError("cannot read the PHP_CodeSniffer version from $phpcs");
        }
        if ((int) $m[1] !== 4) {
            throw new ToolError("PHP_CodeSniffer 4.x is needed (PHPCompatibility 10 needs it); found {$m[1]}.{$m[2]}.{$m[3]}");
        }
        $installed = Process::run([...Process::launcher($phpcs), '-i'], $this->cwd);
        if (preg_match('/\b' . preg_quote($standard, '/') . '\b/', $installed->stdout) !== 1) {
            throw new ToolError("the $standard standard is not installed in PHP_CodeSniffer. Install it with:\n  " . self::INSTALL
                . ($standard === 'PHPCompatibilityWP' ? ' "phpcompatibility/phpcompatibility-wp:^3.0@alpha" "phpcompatibility/phpcompatibility-paragonie:^2.0@alpha"' : ''));
        }
        return $this->versions['phpcs'] = "{$m[1]}.{$m[2]}.{$m[3]}";
    }

    /** @return array<string, string> */
    public function versions(): array
    {
        return $this->versions;
    }

    /**
     * Runs Rector with a generated config. Returns the decoded JSON report.
     *
     * @param list<Rule> $rules
     * @param list<string> $paths absolute
     * @param list<string> $skip
     * @return array<string, mixed>
     */
    public function rector(string $rector, array $rules, string $target, array $paths, array $skip, bool $dryRun): array
    {
        $dir = self::tempDir();
        try {
            $config = $dir . '/rector.php';
            file_put_contents($config, RectorConfig::render($rules, $target, $paths, $skip, $dir . '/cache'));
            $args = ['process', '--config', $config, '--output-format=json', '--no-progress-bar', '--no-ansi'];
            if ($dryRun) {
                $args[] = '--dry-run';
            }
            $p = Process::run([...Process::launcher($rector), ...$args], $this->cwd);
            $json = self::decode($p->stdout);
            if ($json === null || !isset($json['totals'])) {
                throw new ToolError('Rector did not return a JSON report (exit code ' . $p->exitCode . '): '
                    . self::excerpt($p->stderr !== '' ? $p->stderr : $p->stdout));
            }
            return $json;
        } finally {
            self::removeTree($dir);
        }
    }

    /**
     * Runs PHP_CodeSniffer with PHPCompatibility. Returns the decoded JSON report.
     *
     * @param list<string> $paths absolute
     * @param list<string> $skip
     * @return array<string, mixed>
     */
    public function phpcs(string $phpcs, string $standard, string $testVersion, array $paths, array $skip): array
    {
        $dir = self::tempDir();
        try {
            // A ruleset file keeps skip patterns whole (--ignore would split them on commas),
            // and --report-file keeps the JSON apart from anything else PHP_CodeSniffer prints.
            file_put_contents($dir . '/ruleset.xml', PhpcsRuleset::render($standard, $testVersion, $skip, false));
            $args = [
                '-q', '--no-colors', '--no-cache', '--report=json', '--report-file=' . $dir . '/report.json',
                '--standard=' . $dir . '/ruleset.xml', ...$paths, // absolute paths, so none starts with -
            ];
            $p = Process::run([...Process::launcher($phpcs), ...$args], $this->cwd);
            $text = is_file($dir . '/report.json') ? (string) file_get_contents($dir . '/report.json') : '';
            $json = self::decode($text !== '' ? $text : $p->stdout);
            if ($json === null || !isset($json['files'])) {
                throw new ToolError('PHP_CodeSniffer did not return a JSON report (exit code ' . $p->exitCode . '): '
                    . self::excerpt($p->stdout !== '' ? $p->stdout : $p->stderr));
            }
            return $json;
        } finally {
            self::removeTree($dir);
        }
    }

    /** @return array<string, mixed>|null */
    private static function decode(string $text): ?array
    {
        $start = strpos($text, '{');
        if ($start === false) {
            return null;
        }
        try {
            $data = json_decode(substr($text, $start), true, 512, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\JsonException) {
            return null;
        }
        return is_array($data) ? $data : null;
    }

    private static function excerpt(string $text): string
    {
        $text = trim($text);
        return $text === '' ? '(no output)' : substr($text, 0, 600);
    }

    private static function tempDir(): string
    {
        $base = rtrim(sys_get_temp_dir(), '/\\');
        for ($i = 0; $i < 10; $i++) {
            $dir = $base . '/php-upgrade-rules-' . bin2hex(random_bytes(6));
            if (@mkdir($dir, 0700)) {
                return str_replace('\\', '/', $dir);
            }
        }
        throw new ToolError('cannot create a temporary folder');
    }

    private static function removeTree(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            if ($item->isDir() && !$item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}
