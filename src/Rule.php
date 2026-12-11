<?php

declare(strict_types=1);

namespace PhpUpgradeRules;

/** One entry of rules/catalog.php. */
final class Rule
{
    public const DOCS = 'https://www.php.net/manual/en/';
    public const FIXES = ['safe', 'review', 'manual'];

    /**
     * @param list<string> $also
     * @param list<array<string, mixed>> $rector
     * @param list<string> $phpcs
     * @param list<string> $needles
     */
    public function __construct(
        public readonly string $id,
        public readonly string $php,
        public readonly string $change,
        public readonly string $title,
        public readonly string $source,
        public readonly array $also,
        public readonly string $fix,
        public readonly string $why,
        public readonly array $rector,
        public readonly array $phpcs,
        public readonly array $needles,
        public readonly ?string $needs = null,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromArray(array $row): self
    {
        $known = ['id', 'php', 'change', 'title', 'source', 'also', 'fix', 'needs', 'why', 'rector', 'phpcs', 'needles'];
        foreach (array_keys($row) as $key) {
            if (!in_array($key, $known, true)) {
                throw new \UnexpectedValueException('catalog entry ' . ($row['id'] ?? '?') . ': unknown key "' . $key . '"');
            }
        }
        if (!in_array($row['change'] ?? null, ['removed', 'deprecated'], true)) {
            throw new \UnexpectedValueException('catalog entry ' . ($row['id'] ?? '?') . ': change must be removed or deprecated');
        }
        foreach (['also', 'rector', 'phpcs', 'needles'] as $key) {
            if (isset($row[$key]) && (!is_array($row[$key]) || !array_is_list($row[$key]))) {
                throw new \UnexpectedValueException('catalog entry ' . ($row['id'] ?? '?') . ": \"$key\" must be a list");
            }
        }
        foreach ($row['rector'] ?? [] as $entry) {
            if (!is_array($entry) || !isset($entry['class']) || !is_string($entry['class'])) {
                throw new \UnexpectedValueException('catalog entry ' . ($row['id'] ?? '?') . ': each Rector entry needs a class');
            }
        }
        foreach (['id', 'php', 'change', 'title', 'source', 'fix', 'why'] as $key) {
            if (!isset($row[$key]) || !is_string($row[$key]) || $row[$key] === '') {
                throw new \UnexpectedValueException('catalog entry ' . ($row['id'] ?? '?') . ": \"$key\" is missing");
            }
        }
        if (!in_array($row['fix'], self::FIXES, true)) {
            throw new \UnexpectedValueException("catalog entry {$row['id']}: unknown fix \"{$row['fix']}\"");
        }
        if (isset($row['needs']) && !Versions::isTarget($row['needs'])) {
            throw new \UnexpectedValueException("catalog entry {$row['id']}: unknown PHP version in needs");
        }
        if (!Versions::isTarget($row['php'])) {
            throw new \UnexpectedValueException("catalog entry {$row['id']}: unknown PHP version {$row['php']}");
        }
        $rector = $row['rector'] ?? [];
        if ($row['fix'] === 'manual' && $rector !== []) {
            throw new \UnexpectedValueException("catalog entry {$row['id']}: a manual rule cannot have Rector rules");
        }
        if ($row['fix'] !== 'manual' && $rector === []) {
            throw new \UnexpectedValueException("catalog entry {$row['id']}: a {$row['fix']} rule needs a Rector rule");
        }
        return new self(
            $row['id'],
            $row['php'],
            $row['change'],
            $row['title'],
            $row['source'],
            $row['also'] ?? [],
            $row['fix'],
            $row['why'],
            $rector,
            $row['phpcs'] ?? [],
            $row['needles'] ?? [],
            $row['needs'] ?? null,
        );
    }

    /**
     * The fix level when the code must also run on $from: a safe rewrite that needs
     * a newer PHP than $from becomes review.
     */
    public function fixFor(?string $from): string
    {
        if ($this->fix === 'safe' && $from !== null && $this->needs !== null && version_compare($from, $this->needs, '<')) {
            return 'review';
        }
        return $this->fix;
    }

    public function url(): string
    {
        return self::DOCS . $this->source;
    }

    /** @return list<string> */
    public function alsoUrls(): array
    {
        return array_map(static fn (string $a): string => self::DOCS . $a, $this->also);
    }

    /** @return list<string> */
    public function rectorClasses(): array
    {
        return array_values(array_unique(array_map(static fn (array $r): string => $r['class'], $this->rector)));
    }

    public function matchesPhpcs(string $source): bool
    {
        foreach ($this->phpcs as $prefix) {
            if (str_starts_with($source, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /** True when the source line contains one of the needles, or when the rule has none. */
    public function matchesLine(string $line): bool
    {
        if ($this->needles === []) {
            return true;
        }
        foreach ($this->needles as $needle) {
            if (stripos($line, $needle) !== false) {
                return true;
            }
        }
        return false;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'php' => $this->php,
            'change' => $this->change,
            'title' => $this->title,
            'fix' => $this->fix,
            'needs' => $this->needs,
            'why' => $this->why,
            'source' => $this->url(),
            'also' => $this->alsoUrls(),
            'rector' => $this->rectorClasses(),
            'phpcs' => $this->phpcs,
        ];
    }
}
