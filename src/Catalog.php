<?php

declare(strict_types=1);

namespace PhpUpgradeRules;

/** The list of rules, filtered for a target PHP version. */
final class Catalog
{
    /** @param list<Rule> $rules */
    public function __construct(public readonly array $rules)
    {
        $seen = [];
        foreach ($rules as $rule) {
            if (isset($seen[$rule->id])) {
                throw new \UnexpectedValueException("catalog: two rules are called {$rule->id}");
            }
            $seen[$rule->id] = true;
        }
    }

    public static function load(?string $file = null): self
    {
        $rows = require $file ?? dirname(__DIR__) . '/rules/catalog.php';
        if (!is_array($rows)) {
            throw new \UnexpectedValueException('catalog: the file must return an array');
        }
        return new self(array_map([Rule::class, 'fromArray'], array_values($rows)));
    }

    /**
     * Rules that matter when the code must run on $target.
     *
     * @param list<string> $exclude rule ids to leave out
     */
    public function forTarget(string $target, array $exclude = []): self
    {
        return new self(array_values(array_filter(
            $this->rules,
            static fn (Rule $r): bool => version_compare($r->php, $target, '<=') && !in_array($r->id, $exclude, true),
        )));
    }

    /** @return list<Rule> */
    public function withFix(string $fix, ?string $from = null): array
    {
        return array_values(array_filter($this->rules, static fn (Rule $r): bool => $r->fixFor($from) === $fix));
    }

    public function get(string $id): ?Rule
    {
        foreach ($this->rules as $rule) {
            if ($rule->id === $id) {
                return $rule;
            }
        }
        return null;
    }

    public function forPhpcs(string $source): ?Rule
    {
        foreach ($this->rules as $rule) {
            if ($rule->matchesPhpcs($source)) {
                return $rule;
            }
        }
        return null;
    }

    /**
     * Rules that use this Rector class.
     *
     * @return list<Rule>
     */
    public function forRector(string $class): array
    {
        return array_values(array_filter(
            $this->rules,
            static fn (Rule $r): bool => in_array($class, $r->rectorClasses(), true),
        ));
    }

    /** @return list<string> */
    public function ids(): array
    {
        return array_map(static fn (Rule $r): string => $r->id, $this->rules);
    }
}
