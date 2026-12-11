<?php

declare(strict_types=1);

namespace PhpUpgradeRules;

/**
 * Turns the Rector and PHP_CodeSniffer reports into one list of items.
 *
 * Item kinds:
 *   safe   - Rector changed it with a rule marked safe
 *   review - Rector changed it with a rule marked review (never written by this tool)
 *   manual - PHPCompatibility found it and no Rector rule changed that line
 *   error  - a tool could not process a file
 */
final class Analysis
{
    /** @var list<array<string, mixed>> */
    public array $items = [];

    /** @var array<string, array<string, string>> kind => file => diff */
    public array $diffs = ['safe' => [], 'review' => []];

    /** @var array<string, array<int, true>> file => original line numbers touched by a diff */
    private array $touched = [];

    public function __construct(private readonly Catalog $catalog, private readonly ?string $from = null)
    {
    }

    /**
     * @param array<string, mixed> $report decoded Rector JSON
     * @param string $kind safe or review: the rule group this Rector run used
     */
    public function addRector(array $report, string $kind): void
    {
        $group = array_filter($this->catalog->rules, fn (Rule $r): bool => $r->fixFor($this->from) === $kind);
        foreach ($report['file_diffs'] ?? [] as $diff) {
            $file = FileGuard::normal((string) ($diff['file'] ?? ''));
            if ($file === '') {
                continue;
            }
            $this->diffs[$kind][$file] = (string) ($diff['diff'] ?? '');
            foreach (self::touchedLines((string) ($diff['diff'] ?? '')) as $line) {
                $this->touched[$file][$line] = true;
            }
            $source = is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES) ?: []) : [];
            foreach ($diff['changes'] ?? [] as $change) {
                $class = (string) ($change['rector'] ?? '');
                $line = (int) ($change['line'] ?? 0);
                $candidates = array_values(array_filter($group, static fn (Rule $r): bool => in_array($class, $r->rectorClasses(), true)));
                if (count($candidates) > 1) {
                    $text = ($source[$line - 1] ?? '') . "\n" . ($source[$line] ?? '');
                    $matching = array_values(array_filter($candidates, static fn (Rule $r): bool => $r->matchesLine($text)));
                    $candidates = $matching !== [] ? $matching : $candidates;
                }
                if ($candidates === []) {
                    $this->add(['kind' => 'error', 'rule' => null, 'file' => $file, 'line' => $line, 'tool' => 'rector',
                        'detail' => $class, 'message' => 'Rector applied a rule that is not in the catalog.']);
                    continue;
                }
                foreach ($candidates as $rule) {
                    $this->add(['kind' => $kind, 'rule' => $rule, 'file' => $file, 'line' => $line, 'tool' => 'rector',
                        'detail' => $class, 'message' => null]);
                }
            }
        }
        foreach ($report['errors'] ?? [] as $error) {
            $this->add([
                'kind' => 'error', 'rule' => null,
                'file' => FileGuard::normal((string) ($error['file'] ?? '')),
                'line' => (int) ($error['line'] ?? 0), 'tool' => 'rector',
                'detail' => (string) ($error['caused_by'] ?? ''), 'message' => (string) ($error['message'] ?? 'unknown error'),
            ]);
        }
    }

    /** @param list<string> $files files left out of the Rector run because they are not valid UTF-8 */
    public function addNotUtf8(array $files): void
    {
        foreach ($files as $file) {
            $this->add(['kind' => 'error', 'rule' => null, 'file' => FileGuard::normal($file), 'line' => 0,
                'tool' => 'rector', 'detail' => 'encoding',
                'message' => 'Not valid UTF-8, so Rector did not check this file. Save it as UTF-8, or leave it out with --skip.']);
        }
    }

    /** @param array<string, mixed> $report decoded PHP_CodeSniffer JSON */
    public function addPhpcs(array $report): void
    {
        foreach ($report['files'] ?? [] as $path => $result) {
            $file = FileGuard::normal((string) $path);
            foreach ($result['messages'] ?? [] as $message) {
                $source = (string) ($message['source'] ?? '');
                $line = (int) ($message['line'] ?? 0);
                $text = (string) ($message['message'] ?? '');
                if (!str_starts_with($source, 'PHPCompatibility')) {
                    // Internal PHP_CodeSniffer messages, for example a file it could not read.
                    $this->add(['kind' => 'error', 'rule' => null, 'file' => $file, 'line' => $line, 'tool' => 'phpcs',
                        'detail' => $source, 'message' => $text]);
                    continue;
                }
                $rule = $this->catalog->forPhpcs($source);
                if ($rule !== null && $this->fixedHere($rule, $file, $line)) {
                    continue;
                }
                $this->add([
                    'kind' => 'manual', 'rule' => $rule, 'file' => $file, 'line' => $line, 'tool' => 'phpcs',
                    'detail' => $source, 'message' => $text,
                    'citation' => $rule === null ? self::citeMessage($text) : null,
                    'note' => $rule !== null && $rule->fix !== 'manual' ? 'No Rector rule changed this line; change it by hand.' : null,
                ]);
            }
        }
    }

    /** @return array<string, int> */
    public function counts(): array
    {
        $counts = ['safe' => 0, 'review' => 0, 'manual' => 0, 'error' => 0];
        foreach ($this->items as $item) {
            $counts[$item['kind']]++;
        }
        return $counts;
    }

    /** @return list<array<string, mixed>> sorted by kind, file and line */
    public function sorted(): array
    {
        $order = ['error' => 0, 'safe' => 1, 'review' => 2, 'manual' => 3];
        $items = $this->items;
        usort($items, static fn (array $a, array $b): int => [$order[$a['kind']], $a['file'], $a['line']] <=> [$order[$b['kind']], $b['file'], $b['line']]);
        return $items;
    }

    /**
     * A php.net migration page for a PHPCompatibility message that has no catalog rule,
     * read from "deprecated since PHP X", "removed since PHP X" or "PHP X or earlier".
     */
    public static function citeMessage(string $message): ?string
    {
        if (preg_match('/removed since PHP (\d+\.\d+)/', $message, $m) === 1 && Versions::isTarget($m[1])) {
            return Rule::DOCS . 'migration' . str_replace('.', '', $m[1]) . '.incompatible.php';
        }
        if (preg_match('/deprecated since PHP (\d+\.\d+)/', $message, $m) === 1 && Versions::isTarget($m[1])) {
            return Rule::DOCS . 'migration' . str_replace('.', '', $m[1]) . '.deprecated.php';
        }
        if (preg_match('/PHP (?:version )?(\d+\.\d+) (?:or|and) (?:earlier|lower|below)/', $message, $m) === 1) {
            $next = Versions::next($m[1]);
            if ($next !== null && Versions::isTarget($m[1])) {
                return Rule::DOCS . 'migration' . str_replace('.', '', $next) . '.new-features.php';
            }
        }
        return null;
    }

    /**
     * Original line numbers that a unified diff removes or inserts next to.
     *
     * @return list<int>
     */
    public static function touchedLines(string $diff): array
    {
        $lines = [];
        $orig = 0;
        $replacing = false;
        foreach (preg_split('/\R/', $diff) ?: [] as $row) {
            if (preg_match('/^@@ -(\d+)(?:,\d+)? \+\d+(?:,\d+)? @@/', $row, $m) === 1) {
                $orig = (int) $m[1];
                $replacing = false;
                continue;
            }
            if ($orig === 0 || str_starts_with($row, '---') || str_starts_with($row, '+++')) {
                continue;
            }
            $first = $row[0] ?? ' ';
            if ($first === '-') {
                $lines[] = $orig;
                $orig++;
                $replacing = true;
            } elseif ($first === '+') {
                // A pure insertion touches the line it is inserted before; a replacement is already counted.
                if (!$replacing) {
                    $lines[] = $orig;
                }
            } elseif ($first === ' ' || $row === '') {
                $orig++;
                $replacing = false;
            }
        }
        return array_values(array_unique($lines));
    }

    private function fixedHere(Rule $rule, string $file, int $line): bool
    {
        if (!isset($this->touched[$file][$line])) {
            return false;
        }
        foreach ($this->items as $item) {
            if (in_array($item['kind'], ['safe', 'review'], true) && $item['rule'] === $rule && $item['file'] === $file) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string, mixed> $item */
    private function add(array $item): void
    {
        $item += ['citation' => null, 'note' => null];
        foreach ($this->items as $existing) {
            if ($existing['kind'] === $item['kind'] && $existing['rule'] === $item['rule'] && $existing['file'] === $item['file']
                && $existing['line'] === $item['line'] && ($item['rule'] !== null || $existing['detail'] === $item['detail'])) {
                return;
            }
        }
        $this->items[] = $item;
    }
}
