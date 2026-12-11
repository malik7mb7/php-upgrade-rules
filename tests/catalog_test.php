<?php

declare(strict_types=1);

use PhpUpgradeRules\Catalog;
use PhpUpgradeRules\Rule;
use PhpUpgradeRules\Versions;

/** @return array<string, true> */
function phpNetAnchors(): array
{
    $lines = file(__DIR__ . '/fixtures/php-net-anchors.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    $anchors = [];
    foreach ($lines as $line) {
        if (!str_starts_with($line, '#')) {
            $anchors[trim($line)] = true;
        }
    }
    return $anchors;
}

test('catalog: loads every rule and ids are unique', function (): void {
    $catalog = Catalog::load();
    ok(count($catalog->rules) >= 30, 'expected at least 30 rules');
    same(count($catalog->rules), count(array_unique(array_map(static fn ($r): string => $r->id, $catalog->rules))));
});

test('catalog: every rule cites a php.net migration entry that exists', function (): void {
    $anchors = phpNetAnchors();
    foreach (Catalog::load()->rules as $rule) {
        foreach ([$rule->source, ...$rule->also] as $cite) {
            ok(isset($anchors[$cite]), "{$rule->id} cites $cite, which is not in the php.net anchor list");
        }
        ok(str_starts_with($rule->url(), 'https://www.php.net/manual/en/migration'), $rule->id);
    }
});

test('catalog: the main citation is the guide of the version in "php"', function (): void {
    foreach (Catalog::load()->rules as $rule) {
        $page = 'migration' . str_replace('.', '', $rule->php) . '.';
        ok(str_starts_with($rule->source, $page), "{$rule->id} is PHP {$rule->php} but cites {$rule->source}");
        $kind = $rule->change === 'removed' ? 'incompatible' : 'deprecated';
        ok(str_contains($rule->source, ".$kind."), "{$rule->id} is {$rule->change} but cites {$rule->source}");
    }
});

test('catalog: fix levels and Rector entries agree', function (): void {
    foreach (Catalog::load()->rules as $rule) {
        ok(in_array($rule->fix, Rule::FIXES, true), $rule->id);
        if ($rule->fix === 'manual') {
            same([], $rule->rector, "{$rule->id} is manual");
        } else {
            ok($rule->rector !== [], "{$rule->id} needs a Rector rule");
        }
        ok(Versions::isTarget($rule->php), $rule->id);
        // PHPCompatibility 10.0.0-alpha3 has no sniff for these three; Rector still finds them.
        $noSniff = ['debuginfo-null', 'null-array-offset', 'pdo-mysql-constants'];
        ok($rule->phpcs !== [] || in_array($rule->id, $noSniff, true), "{$rule->id} has no PHPCompatibility sniff");
        foreach ($rule->phpcs as $code) {
            ok(str_starts_with($code, 'PHPCompatibility.'), "{$rule->id}: $code");
        }
    }
});

test('catalog: a Rector class is never both safe and review', function (): void {
    $catalog = Catalog::load();
    $safe = array_merge(...array_map(static fn (Rule $r): array => $r->rectorClasses(), $catalog->withFix('safe')));
    $review = array_merge(...array_map(static fn (Rule $r): array => $r->rectorClasses(), $catalog->withFix('review')));
    same([], array_values(array_intersect($safe, $review)));
});

test('catalog: Rector rules that php.net contradicts are left out', function (): void {
    $all = json_encode(array_map(static fn (Rule $r): array => $r->toArray(), Catalog::load()->rules));
    // Rector's PHP 8.6 set renames _() to gettext(), but php.net says _() is not affected.
    lacks('"_":"gettext"', (string) $all);
    lacks('"_" =>', (string) file_get_contents(__DIR__ . '/../rules/catalog.php'));
    // Only the MySQL PDO constants are renamed; Rector's SQLite mapping differs from php.net.
    lacks('SQLITE', (string) $all);
});

test('catalog: forTarget keeps rules up to the target and drops excluded ones', function (): void {
    $catalog = Catalog::load();
    foreach ($catalog->forTarget('8.0')->rules as $rule) {
        ok(version_compare($rule->php, '8.0', '<='), $rule->id);
    }
    ok($catalog->forTarget('8.0')->get('dollar-brace-interpolation') === null);
    ok($catalog->forTarget('8.2')->get('dollar-brace-interpolation') !== null);
    ok($catalog->forTarget('8.6', ['ereg-removed'])->get('ereg-removed') === null);
    same(count($catalog->rules), count($catalog->forTarget('8.6')->rules));
});

test('catalog: a safe fix that needs a newer PHP than --from becomes review', function (): void {
    $rule = Catalog::load()->get('implicitly-nullable-parameter');
    same('7.1', $rule->needs);
    same('safe', $rule->fixFor(null));
    same('safe', $rule->fixFor('7.4'));
    same('review', $rule->fixFor('7.0'));
    $catalog = Catalog::load()->forTarget('8.6');
    $ids = static fn (array $rules): array => array_map(static fn (Rule $r): string => $r->id, $rules);
    ok(in_array('csv-escape-default', $ids($catalog->withFix('safe', '8.1')), true));
    ok(in_array('csv-escape-default', $ids($catalog->withFix('review', '8.0')), true));
    ok(in_array('csv-escape-default', $ids($catalog->withFix('review', '7.4')), true));
    ok(!in_array('csv-escape-default', $ids($catalog->withFix('safe', '7.4')), true));
});

test('catalog: PHPCompatibility codes map to rules by prefix', function (): void {
    $catalog = Catalog::load();
    same('mysql-removed', $catalog->forPhpcs('PHPCompatibility.Extensions.RemovedExtensions.mysql_DeprecatedRemoved')?->id);
    same('php4-constructor', $catalog->forPhpcs('PHPCompatibility.FunctionNameRestrictions.RemovedPHP4StyleConstructors.Removed')?->id);
    same(null, $catalog->forPhpcs('PHPCompatibility.Classes.NewReadonlyProperties.FoundInConstructor'));
});

test('catalog: bad entries are refused', function (): void {
    $rows = require __DIR__ . '/../rules/catalog.php';
    $good = array_values(array_filter($rows, static fn (array $r): bool => $r['id'] === 'unset-cast-removed'))[0];
    Rule::fromArray($good);
    $cases = [
        'fix' => ['fix' => 'maybe'],
        'unknown key' => ['extra' => 1],
        'manual with Rector' => ['fix' => 'manual'],
        'safe without Rector' => ['rector' => []],
        'needs' => ['needs' => '99'],
        'version' => ['php' => '9.9'],
        'change' => ['change' => 'changed'],
    ];
    foreach ($cases as $what => $change) {
        throws(UnexpectedValueException::class, static fn () => Rule::fromArray($change + $good), 'unset-cast-removed');
    }
    $file = Temp::dir() . '/catalog.php';
    file_put_contents($file, '<?php return ' . var_export([$good, $good], true) . ';');
    throws(UnexpectedValueException::class, static fn () => Catalog::load($file), 'unset-cast-removed');
});

test('versions: support status follows the php.net dates', function (): void {
    same('security', Versions::status('8.2', '2026-12-11'));
    same('eol', Versions::status('8.2', '2027-01-01'));
    same('active', Versions::status('8.5', '2026-12-11'));
    same('eol', Versions::status('8.1', '2026-12-11'));
    same('eol', Versions::status('7.4', '2026-12-11'));
    same('8.0', Versions::next('7.4'));
    same('7.1', Versions::next('7.0'));
    same(null, Versions::next('8.6'));
    ok(Versions::isTarget('8.6'));
    ok(!Versions::isTarget('8'));
    ok(!Versions::isTarget('5.6'));
});
