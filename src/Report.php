<?php

declare(strict_types=1);

namespace PhpUpgradeRules;

/** Prints an Analysis as text, Markdown or JSON. */
final class Report
{
    private const HEADINGS = [
        'error' => 'Errors (these files were not fully checked)',
        'safe' => 'Safe automatic fixes',
        'review' => 'Fixes that need review (never written by this tool)',
        'manual' => 'Manual changes',
    ];

    /**
     * @param list<string> $paths as given on the command line
     * @param array<string, string> $tools tool => version
     * @param list<string> $hint extra options for the "Next:" line (--skip, --exclude-rule)
     */
    public function __construct(
        private readonly Analysis $analysis,
        private readonly string $target,
        private readonly ?string $from,
        private readonly array $paths,
        private readonly string $cwd,
        private readonly array $tools,
        private readonly string $today,
        private readonly bool $wordpress = false,
        private readonly array $hint = [],
    ) {
    }

    public function text(bool $withDiffs): string
    {
        $out = 'php-upgrade-rules ' . Cli::VERSION . ': code must run on PHP ' . $this->target
            . ($this->from !== null ? ' and still on PHP ' . $this->from : '') . "\n";
        $out .= 'Checked: ' . implode(', ', $this->paths) . "\n";
        $out .= 'Tools: ' . $this->toolLine() . "\n";
        $out .= $this->statusNote();
        $counts = $this->analysis->counts();
        $items = $this->analysis->sorted();
        if ($items === []) {
            return $out . "\nNo changes needed for PHP {$this->target}.\n";
        }
        foreach (self::HEADINGS as $kind => $heading) {
            $group = array_values(array_filter($items, static fn (array $i): bool => $i['kind'] === $kind));
            if ($group === []) {
                continue;
            }
            $out .= "\n$heading: {$counts[$kind]}\n";
            foreach ($group as $item) {
                $out .= $this->textItem($item);
            }
        }
        if ($withDiffs) {
            foreach (['safe' => 'Diff of the safe fixes', 'review' => 'Diff of the fixes that need review'] as $kind => $title) {
                if ($this->analysis->diffs[$kind] !== []) {
                    $out .= "\n$title:\n" . $this->diffText($kind);
                }
            }
        }
        $out .= "\nSummary: {$counts['safe']} safe, {$counts['review']} to review, {$counts['manual']} manual, {$counts['error']} errors.\n";
        if ($counts['safe'] > 0) {
            $out .= 'Next: ' . $this->nextCommand() . " shows the safe diff; add --write to apply it.\n";
        }
        return $out;
    }

    public function markdown(): string
    {
        $counts = $this->analysis->counts();
        $out = "# PHP {$this->target} upgrade report\n\n";
        $out .= '- Checked: ' . implode(', ', array_map(static fn (string $p): string => self::cell(self::code($p)), $this->paths)) . "\n";
        $out .= '- Tools: ' . $this->toolLine() . "\n";
        if ($this->from !== null) {
            $out .= "- The code must still run on PHP {$this->from}\n";
        }
        $out .= "- Summary: {$counts['safe']} safe, {$counts['review']} to review, {$counts['manual']} manual, {$counts['error']} errors\n";
        $note = trim($this->statusNote());
        if ($note !== '') {
            $out .= "\n> $note\n";
        }
        foreach (self::HEADINGS as $kind => $heading) {
            $group = array_values(array_filter($this->analysis->sorted(), static fn (array $i): bool => $i['kind'] === $kind));
            if ($group === []) {
                continue;
            }
            $out .= "\n## $heading\n\n| Where | Rule | What changed in PHP | Source |\n|---|---|---|---|\n";
            foreach ($group as $item) {
                $rule = $item['rule'];
                $where = self::code($this->display($item['file']) . ':' . $item['line']);
                $name = self::code($rule !== null ? $rule->id : (string) $item['detail']);
                $what = $rule !== null ? $rule->title . ' (PHP ' . $rule->php . ')' : (string) $item['message'];
                $link = $this->citation($item);
                $out .= '| ' . self::cell($where) . ' | ' . self::cell($name) . ' | ' . self::cell(htmlspecialchars($what, ENT_NOQUOTES)) . ' | ' . ($link !== null ? '[php.net](' . $link . ')' : 'none') . " |\n";
            }
        }
        return $out;
    }

    public function json(): string
    {
        $items = [];
        foreach ($this->analysis->sorted() as $item) {
            $rule = $item['rule'];
            $items[] = [
                'kind' => $item['kind'],
                'file' => $this->display($item['file']),
                'line' => $item['line'],
                'rule' => $rule?->id,
                'php' => $rule?->php,
                'title' => $rule?->title,
                'why' => $rule?->why,
                'source' => $this->citation($item),
                'also' => $rule?->alsoUrls() ?? [],
                'tool' => $item['tool'],
                'tool_rule' => $item['detail'],
                'message' => $item['message'],
                'note' => $item['note'],
            ];
        }
        $diffs = [];
        foreach ($this->analysis->diffs as $kind => $files) {
            foreach ($files as $file => $diff) {
                $diffs[$kind][] = ['file' => $this->display($file), 'diff' => $this->labeled($file, $diff)];
            }
        }
        $data = [
            'tool' => 'php-upgrade-rules',
            'version' => Cli::VERSION,
            'target' => $this->target,
            'from' => $this->from,
            'wordpress' => $this->wordpress,
            'paths' => $this->paths,
            'tools' => $this->tools,
            'summary' => $this->analysis->counts(),
            'items' => $items,
            'diffs' => ['safe' => $diffs['safe'] ?? [], 'review' => $diffs['review'] ?? []],
        ];
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . "\n";
    }

    public function diffText(string $kind): string
    {
        $out = '';
        foreach ($this->analysis->diffs[$kind] as $file => $diff) {
            $out .= rtrim($this->labeled($file, $diff), "\n") . "\n";
        }
        return $out;
    }

    /** Rector labels diffs "--- Original" and "+++ New"; use a/ and b/ paths like git. */
    private function labeled(string $file, string $diff): string
    {
        $name = $this->display($file);
        return preg_replace(['/^--- Original$/m', '/^\+\+\+ New$/m'], ["--- a/$name", "+++ b/$name"], $diff) ?? $diff;
    }

    /** Path relative to the working folder when it is inside it. */
    public function display(string $file): string
    {
        $relative = FileGuard::relative($file, $this->cwd);
        return $relative === null || $relative === '' ? FileGuard::normal($file) : $relative;
    }

    /** @param array<string, mixed> $item */
    private function textItem(array $item): string
    {
        $rule = $item['rule'];
        $where = $this->display($item['file']) . ($item['line'] > 0 ? ':' . $item['line'] : '');
        if ($rule !== null) {
            $out = "  $where  {$rule->id} (PHP {$rule->php})\n      {$rule->title}\n";
            if ($item['kind'] !== 'safe') {
                $out .= '      ' . $rule->why . "\n";
            }
        } else {
            $out = "  $where  " . ($item['detail'] !== '' ? $item['detail'] : $item['tool']) . "\n";
            $out .= '      ' . $item['message'] . "\n";
        }
        if ($item['note'] !== null) {
            $out .= '      ' . $item['note'] . "\n";
        }
        $link = $this->citation($item);
        if ($item['kind'] !== 'error') {
            $out .= '      ' . ($link ?? 'No php.net migration page found for this message.') . "\n";
        }
        return $out;
    }

    /** @param array<string, mixed> $item */
    private function citation(array $item): ?string
    {
        return $item['rule'] !== null ? $item['rule']->url() : $item['citation'];
    }

    private function toolLine(): string
    {
        $parts = [];
        if (isset($this->tools['rector'])) {
            $parts[] = 'Rector ' . $this->tools['rector'];
        }
        if (isset($this->tools['phpcs'])) {
            $parts[] = 'PHP_CodeSniffer ' . $this->tools['phpcs'] . ' with ' . ($this->wordpress ? 'PHPCompatibilityWP' : 'PHPCompatibility');
        }
        return $parts === [] ? 'none' : implode(', ', $parts);
    }

    private function statusNote(): string
    {
        $status = Versions::status($this->target, $this->today);
        $end = Versions::BRANCHES[$this->target][2];
        if ($status === 'eol') {
            return "Note: PHP {$this->target} reached its end of life on $end and gets no security fixes. Consider a newer target.\n";
        }
        if ($status === 'security') {
            return "Note: PHP {$this->target} gets security fixes only, until $end.\n";
        }
        return '';
    }

    private static function cell(string $text): string
    {
        return str_replace(['|', "\n"], ['\\|', ' '], $text);
    }

    /** The fix command that matches this report, quoted for a POSIX shell. */
    public function nextCommand(): string
    {
        $options = ['--to', $this->target];
        if ($this->from !== null) {
            array_push($options, '--from', $this->from);
        }
        $options = array_map([self::class, 'arg'], [...$options, ...$this->hint]);
        $paths = array_map([self::class, 'arg'], $this->paths);
        $dash = array_filter($this->paths, static fn (string $p): bool => str_starts_with($p, '-')) !== [];
        return $dash
            ? 'php-upgrade-rules fix ' . implode(' ', $options) . ' -- ' . implode(' ', $paths)
            : 'php-upgrade-rules fix ' . implode(' ', $paths) . ' ' . implode(' ', $options);
    }

    private static function arg(string $text): string
    {
        return preg_match('/^[A-Za-z0-9_.\/:=@%+-]+$/', $text) === 1 ? $text : "'" . str_replace("'", "'\\''", $text) . "'";
    }

    /** Inline code for Markdown, also when the text holds backticks. */
    private static function code(string $text): string
    {
        $text = str_replace(["\r", "\n"], ' ', $text);
        if (!str_contains($text, '`')) {
            return '`' . $text . '`';
        }
        $fence = str_repeat('`', max(array_map('strlen', preg_match_all('/`+/', $text, $m) > 0 ? $m[0] : [''])) + 1);
        return $fence . ' ' . $text . ' ' . $fence;
    }
}
