# php-upgrade-rules

Upgrade old PHP code with Rector and PHPCompatibility: 36 curated rules for PHP 7.0 to 8.6, a report that cites php.net for every change, and safe fixes kept apart from the ones a person must review.

```bash
php-upgrade-rules check src --to 8.4
```

```text
php-upgrade-rules 0.1.0: code must run on PHP 8.4
Checked: src
Tools: Rector 2.9.4, PHP_CodeSniffer 4.0.4 with PHPCompatibility

Safe automatic fixes: 10
  src/deprecated_php81_83.php:10  dollar-brace-interpolation (PHP 8.2)
      "${var}" string interpolation is deprecated
      https://www.php.net/manual/en/migration82.deprecated.php#migration82.deprecated.core.dollar-brace-interpolation
  ...

Fixes that need review (never written by this tool): 7
  ...
  src/old_php5.php:14  ereg-removed (PHP 7.0)
      The ereg functions were removed
      Rector moves the pattern to preg_match(). POSIX and PCRE patterns differ, so each pattern must be checked.
      https://www.php.net/manual/en/migration70.incompatible.php#migration70.incompatible.removed-functions.ereg
  ...

Manual changes: 5
  ...
  src/old_php5.php:15  mysql-removed (PHP 7.0)
      The mysql_* functions (ext/mysql) were removed
      Move to mysqli or PDO. The APIs differ, so there is no safe automatic rewrite.
      https://www.php.net/manual/en/migration70.incompatible.php#migration70.incompatible.removed-functions.mysql

Summary: 10 safe, 7 to review, 5 manual, 0 errors.
Next: php-upgrade-rules fix src --to 8.4 shows the safe diff; add --write to apply it.
```

This is real output for a small folder of made-up legacy code. The command exits with code 1 because it found changes. The `Next:` line is quoted for a POSIX shell, so paths with spaces or quotes can be copied as they are.

## What it does

- **Sorts every change into three groups.** A *safe automatic fix* keeps the behaviour of the code and is written only by `fix --write`. A *fix that needs review* is shown as a diff and is never written by this tool. A *manual change* is found by PHPCompatibility and has no automatic fix.
- **Cites the source of every rule.** Each rule links to the entry in the php.net migration guide that it comes from.
- **Changes nothing unless you ask.** `check` only reads. `fix` prints the diff first, writes only with `--write`, and makes a backup before it does.
- **Knows what your code must still support.** With `--from 7.4`, a fix that needs a newer PHP version than 7.4 moves to the review group.
- **Works for WordPress plugins and themes.** `--wordpress` uses PHPCompatibilityWP, which knows the polyfills that WordPress ships.
- **Gives you the configs too.** `config rector` and `config phpcs` print a `rector.php` or `phpcs.xml.dist` with the same rules, for projects that want to run the tools themselves.

## Who it is for

- Maintainers of older PHP applications and libraries who must move to a supported PHP version and want to know what will break.
- WordPress plugin and theme authors whose code must run on every PHP version their users have. WordPress 7.2 needs PHP 7.4 or later, and wordpress.org recommends PHP 8.3 or later.
- Agencies and freelancers who inherit a legacy codebase and need a list of changes, with sources, to plan and estimate the work.

The tool covers what changed in the PHP language and its bundled functions. It does not modernise code that still works. See [Limitations](#limitations).

## Requirements

- **PHP 8.1 or later** to run php-upgrade-rules. The code you check can be much older: the tool parses it, it does not run it. PHP 8.1 itself no longer receives security fixes, so a [supported version](https://www.php.net/supported-versions.php) is the better choice.
- `proc_open()`, which some shared hosts disable, to start the tools.
- [Composer](https://getcomposer.org/), to install the tools below.
- **Rector 2.9 or a later 2.x version**, for the automatic fixes.
- **PHP_CodeSniffer 4.x with PHPCompatibility 10**, for the manual changes. PHPCompatibility 10 is still an alpha release. The stable 9.3.5 is from 2019 and knows nothing after PHP 7.4, so it cannot be used.

php-upgrade-rules has no Composer dependencies of its own and makes no network connections.

## Quick start

Run these commands in the root folder of the project you want to upgrade:

```bash
composer config allow-plugins.dealerdirect/phpcodesniffer-composer-installer true
composer require --dev rector/rector:^2.9 squizlabs/php_codesniffer:^4.0 "phpcompatibility/php-compatibility:^10.0@alpha"
git clone https://github.com/malik7mb7/php-upgrade-rules.git ~/php-upgrade-rules
php ~/php-upgrade-rules/bin/php-upgrade-rules check src --to 8.4
```

Replace `src` with the folders that hold your PHP code, and `8.4` with the PHP version the code must run on. `php-upgrade-rules versions` shows which versions are still supported.

## Installation

### 1. Get php-upgrade-rules

php-upgrade-rules is not on Packagist yet. Clone the repository to any folder outside your project:

```bash
git clone https://github.com/malik7mb7/php-upgrade-rules.git ~/php-upgrade-rules
php ~/php-upgrade-rules/bin/php-upgrade-rules --version
```

The examples in this README write `php-upgrade-rules` for `php ~/php-upgrade-rules/bin/php-upgrade-rules`. On Linux and macOS you can make the short name work with an alias:

```bash
alias php-upgrade-rules='php ~/php-upgrade-rules/bin/php-upgrade-rules'
```

In PowerShell on Windows, a function does the same (add it to your `$PROFILE` to keep it):

```powershell
function php-upgrade-rules { php $HOME\php-upgrade-rules\bin\php-upgrade-rules @args }
```

To install it with Composer instead, add the GitHub repository to your project, then require the main branch:

```bash
composer config repositories.php-upgrade-rules vcs https://github.com/malik7mb7/php-upgrade-rules
composer require --dev malik7mb7/php-upgrade-rules:dev-main
vendor/bin/php-upgrade-rules --version
```

This needs a project whose Composer platform allows PHP 8.1 or later. For a project that still declares an older PHP version, use the clone.

Always run the command from the root folder of the project you check. That is where it looks for the tools, and it is the only folder that `fix --write` changes.

### 2. Install the tools in your project

The `composer config` line lets Composer run the plugin that registers PHPCompatibility with PHP_CodeSniffer. The `composer require` line is the same command that php-upgrade-rules prints when it cannot find the tools. `@alpha` is needed because PHPCompatibility 10 has no stable release yet.

```bash
composer config allow-plugins.dealerdirect/phpcodesniffer-composer-installer true
composer require --dev rector/rector:^2.9 squizlabs/php_codesniffer:^4.0 "phpcompatibility/php-compatibility:^10.0@alpha"
```

For WordPress code, add PHPCompatibilityWP. It depends on the alpha release of PHPCompatibilityParagonie, so allow that one as well:

```bash
composer require --dev "phpcompatibility/phpcompatibility-wp:^3.0@alpha" "phpcompatibility/phpcompatibility-paragonie:^2.0@alpha"
```

### 3. Or keep the tools out of your project

If your project cannot take these development dependencies, for example because its `composer.json` pins an old PHP platform, install the tools in a separate folder with the same commands. Then tell php-upgrade-rules where they are, with `--rector` and `--phpcs` or with environment variables:

```bash
export PHP_UPGRADE_RULES_RECTOR=/path/to/tools/vendor/bin/rector
export PHP_UPGRADE_RULES_PHPCS=/path/to/tools/vendor/bin/phpcs
php-upgrade-rules check src --to 8.4
```

### How the tools are found

For each tool, the first match wins:

1. The `--rector` or `--phpcs` option.
2. The `PHP_UPGRADE_RULES_RECTOR` or `PHP_UPGRADE_RULES_PHPCS` environment variable.
3. `vendor/bin/` in the current folder.
4. The `vendor/bin/` folder that php-upgrade-rules itself is installed in, when it is installed as a Composer package.
5. `vendor/bin/` inside the php-upgrade-rules folder.

Finding a tool in `vendor/bin/` means running code from that project. Only run php-upgrade-rules on a checkout you trust, or point `--rector` and `--phpcs` at tools you installed yourself.

The versions are checked before anything runs. Rector must be 2.9 or a later 2.x version, PHP_CodeSniffer must be 4.x, and the PHPCompatibility standard (or PHPCompatibilityWP with `--wordpress`) must be installed. If a check fails, the command stops with exit code 3 and says what to install.

## Usage

```text
php-upgrade-rules check <path>... --to <version> [options]
php-upgrade-rules fix <path>... --to <version> [--write] [options]
php-upgrade-rules rules [--to <version>] [--format text|json|md]
php-upgrade-rules config rector|phpcs --to <version> [options]
php-upgrade-rules versions [--format text|json]
```

| Command | What it does |
|---|---|
| `check` | Runs Rector as a dry run and PHPCompatibility, and lists every change as a safe fix, a fix that needs review, or a manual change. Never changes a file. |
| `fix` | Prints the diff of the safe fixes. Files change only with `--write`. |
| `rules` | Lists the rules and the php.net entry each one comes from. |
| `config rector`, `config phpcs` | Prints a `rector.php` or `phpcs.xml.dist` with the same rules. |
| `versions` | Prints PHP support dates and the WordPress and WooCommerce requirements. |

`--to` is the PHP version the code must run on, from `7.0` to `8.6`. It is required for `check`, `fix` and `config`.

### Check your code

`check` is shown at the top of this README. Add `--diff` to print the diffs of the safe fixes and of the fixes that need review under the list.

A PHPCompatibility finding on a line that a Rector rule already fixes is not listed twice. A finding that matches no catalog rule is still listed as a manual change, under the name of the PHPCompatibility sniff, with a link to the migration guide of the PHP version named in its message.

If the target version no longer receives security fixes, the report says so:

```text
php-upgrade-rules 0.1.0: code must run on PHP 8.1
Checked: src
Tools: Rector 2.9.4
Note: PHP 8.1 reached its end of life on 2025-12-31 and gets no security fixes. Consider a newer target.
```

### Reports for other tools and for people

`--format json` prints the full report as JSON, including the diffs. Use it in scripts and CI:

```bash
php-upgrade-rules check src --to 8.4 --format json
```

```json
{
    "tool": "php-upgrade-rules",
    "version": "0.1.0",
    "target": "8.4",
    "from": null,
    "wordpress": false,
    "paths": [
        "src"
    ],
    "tools": {
        "rector": "2.9.4",
        "phpcs": "4.0.4"
    },
    "summary": {
        "safe": 10,
        "review": 7,
        "manual": 5,
        "error": 0
    },
    "items": [
        {
            "kind": "safe",
            "file": "src/deprecated_php81_83.php",
            "line": 10,
            "rule": "dollar-brace-interpolation",
            "php": "8.2",
            "title": "\"${var}\" string interpolation is deprecated",
            "why": "Rector writes \"{$var}\", which reads the same variable.",
            "source": "https://www.php.net/manual/en/migration82.deprecated.php#migration82.deprecated.core.dollar-brace-interpolation",
            "also": [],
            "tool": "rector",
            "tool_rule": "Rector\\Php82\\Rector\\Encapsed\\VariableInStringInterpolationFixerRector",
            "message": null,
            "note": null
        },
        ...
```

`--format md` prints a Markdown report with one table per group, for an issue, a pull request or a client. Backticks and pipes in file names are escaped:

```markdown
# PHP 8.4 upgrade report

- Checked: `src`
- Tools: Rector 2.9.4, PHP_CodeSniffer 4.0.4 with PHPCompatibility
- Summary: 10 safe, 7 to review, 5 manual, 0 errors

## Safe automatic fixes

| Where | Rule | What changed in PHP | Source |
|---|---|---|---|
| `src/deprecated_php81_83.php:10` | `dollar-brace-interpolation` | "${var}" string interpolation is deprecated (PHP 8.2) | [php.net](https://www.php.net/manual/en/migration82.deprecated.php#migration82.deprecated.core.dollar-brace-interpolation) |
...
```

### Apply the safe fixes

Without `--write`, `fix` prints the diff and changes nothing:

```bash
php-upgrade-rules fix src --to 8.4
```

```diff
--- a/src/removed_in_php80.php
+++ b/src/removed_in_php80.php
@@ -7,12 +7,12 @@
     while (list($key, $value) = each($cart)) {
         $out[] = $key . '=' . $value;
     }
-    $first = $cart{0};
+    $first = $cart[0];
     $sorter = create_function('$a, $b', 'return $a - $b;');
-    $price = (real) '9.5';
-    $check = is_real($price);
-    $label = $price > 10 ? 'big' : $price > 5 ? 'medium' : 'small';
-    $joined = implode($out, ',');
+    $price = (float) '9.5';
+    $check = is_float($price);
+    $label = ($price > 10 ? 'big' : $price > 5) ? 'medium' : 'small';
+    $joined = implode(',', $out);
     $empty = (unset) $first;
     return money_format('%i', $price) . $label . $joined;
 }
```

```text
3 file(s) with 10 safe fix(es) for PHP 8.4.
No files were changed. Run the same command with --write to apply this diff.
Fixes that need review and manual changes are listed by: php-upgrade-rules check
```

The diff above is the last of three files. `each()`, `create_function()`, `money_format()` and the `(unset)` cast are still there, because their fixes need review. After reading the diff, run the same command with `--write`:

```bash
php-upgrade-rules fix src --to 8.4 --write
```

```text
...
3 file(s) with 10 safe fix(es) for PHP 8.4.
Wrote 3 file(s). Backup of the old files: .php-upgrade-rules-backup/20261211-044356
```

Running `fix` again then reports `No safe fixes needed for PHP 8.4 in src.`

### Keep support for an older PHP version

Use `--from` when the code must keep running on an older version during the move. PHPCompatibility then checks the whole range, and a safe fix that needs a newer PHP version than `--from` moves to the review group:

```bash
php-upgrade-rules check src --to 8.4 --from 7.4
```

```text
php-upgrade-rules 0.1.0: code must run on PHP 8.4 and still on PHP 7.4
...
Fixes that need review (never written by this tool): 9
  ...
  src/deprecated_php84_86.php:9  csv-escape-default (PHP 8.4)
      Relying on the default escape argument of the CSV functions is deprecated
      Rector passes the old default ("\\") as the named argument escape:, so the output does not change. Named arguments need PHP 8.0, and a named argument after argument unpacking (fputcsv(...$args, escape: ...)) needs PHP 8.1.
      https://www.php.net/manual/en/migration84.deprecated.php#migration84.deprecated.standard
  ...
Manual changes: 7
  ...
  src/modern.php:8  PHPCompatibility.Classes.NewConstructorPropertyPromotion.Found
      Constructor property promotion is not available in PHP version 7.4 or earlier. Found: private readonly int $cents
      https://www.php.net/manual/en/migration80.new-features.php
  ...

Summary: 8 safe, 9 to review, 7 manual, 0 errors.
```

Without `--from`, the same `csv-escape-default` change is a safe fix. With `--from 7.4`, the report also finds code that is too new for PHP 7.4.

### WordPress plugins and themes

WordPress 7.2 needs PHP 7.4 or later and is compatible with PHP 7.4 to 8.6, so a plugin for all of its users can be checked like this:

```bash
php-upgrade-rules check src --to 8.6 --from 7.4 --wordpress
```

```text
php-upgrade-rules 0.1.0: code must run on PHP 8.6 and still on PHP 7.4
Checked: src
Tools: Rector 2.9.4, PHP_CodeSniffer 4.0.4 with PHPCompatibilityWP
...
Summary: 14 safe, 10 to review, 7 manual, 0 errors.
```

`--wordpress` changes only the PHPCompatibility standard. The Rector fixes are the same.

### Run the tools yourself

`config rector` prints a `rector.php` with the safe rules for a target. Use `--fix review` or `--fix all` to include the rules that need review. Each Rector rule is preceded by the catalog rules it serves:

```bash
php-upgrade-rules config rector --to 8.4 > rector.php
```

```php
<?php

// Generated by php-upgrade-rules for PHP 8.4. Each rule lists the catalog rules it serves.

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\ValueObject\PhpVersion;

return RectorConfig::configure()
    ->withPaths([__DIR__])
    ->withSkip(['*/vendor/*', '*/node_modules/*', '*/.git/*', '*/.php-upgrade-rules-backup/*'])
    ->withPhpVersion(PhpVersion::PHP_84)
    ->withoutParallel()
    ->withRealPathReporting()
    ->withRules([
        // curly-brace-offset-removed (https://www.php.net/manual/en/migration80.incompatible.php#migration80.incompatible.core.other)
        \Rector\Php74\Rector\ArrayDimFetch\CurlyToSquareBracketArrayStringRector::class,
        ...
    ])
    ...
```

`config phpcs` prints the matching PHP_CodeSniffer ruleset:

```bash
php-upgrade-rules config phpcs --to 8.4 --from 7.4 --wordpress > phpcs.xml.dist
```

```xml
<?xml version="1.0"?>
<!-- Generated by php-upgrade-rules: PHP compatibility checks for PHP 7.4-8.4. -->
<ruleset name="php-upgrade-rules">
    <description>PHPCompatibility checks for PHP 7.4-8.4</description>
    <file>.</file>
    <arg name="extensions" value="php"/>
    <exclude-pattern>*/vendor/*</exclude-pattern>
    <exclude-pattern>*/node_modules/*</exclude-pattern>
    <exclude-pattern>*/.git/*</exclude-pattern>
    <exclude-pattern>*/.php-upgrade-rules-backup/*</exclude-pattern>
    <config name="testVersion" value="7.4-8.4"/>
    <rule ref="PHPCompatibilityWP"/>
</ruleset>
```

When you run Rector yourself, the safety checks of `fix` described below do not apply.

### List the rules and the PHP versions

```bash
php-upgrade-rules rules --to 8.0
```

```text
ereg-removed                     PHP 7.0  review The ereg functions were removed
                                              https://www.php.net/manual/en/migration70.incompatible.php#migration70.incompatible.removed-functions.ereg
mysql-removed                    PHP 7.0  manual The mysql_* functions (ext/mysql) were removed
                                              https://www.php.net/manual/en/migration70.incompatible.php#migration70.incompatible.removed-functions.mysql
...
16 rules.
```

```bash
php-upgrade-rules versions
```

```text
PHP branches (from php.net, checked 2026-12-11; status on 2026-12-11)
  8.6  active support       security fixes until 2030-12-31
  8.5  active support       security fixes until 2029-12-31
  8.4  active support       security fixes until 2028-12-31
  8.3  security fixes only  security fixes until 2027-12-31
  8.2  security fixes only  security fixes until 2026-12-31
  8.1  end of life          ended 2025-12-31
  ...

Platforms
  WordPress 7.2     needs PHP 7.4+. Compatible with PHP 7.4 to 8.6; PHP 8.3 or later recommended
  WooCommerce 11.3  needs PHP 7.4+. Hosting guide asks for PHP 8.3 or later, tested up to PHP 8.4

Sources: https://www.php.net/supported-versions.php, https://www.php.net/eol.php
```

The dates are a snapshot taken from php.net on the date shown. The status is calculated for today.

## How files are kept safe

- **Rector never writes.** Both `check` and `fix` run Rector with `--dry-run`, and PHP_CodeSniffer only reads.
- **`fix` always prints the diff first.** Without `--write`, nothing is written.
- **`--write` applies exactly the diff that was shown.** php-upgrade-rules applies Rector's diff to each file itself. If the diff does not fit the file, nothing is written.
- **Only plain files inside the current folder are written.** A path given on the command line that is outside the folder is refused with exit code 2. A file that is a link, or that resolves outside the folder (for example through a linked folder), stops the run with exit code 3 before anything is written.
- **Only safe fixes are written.** Fixes that need review are never written by this tool.
- **A file that changed after the dry run is not written.** Each file must still have the content that Rector read.
- **A backup comes first.** The files in the diff are copied to `.php-upgrade-rules-backup/<time>/`, with their folder structure, before anything is written. The time is in UTC. Use `--no-backup` to skip the copy. If `.php-upgrade-rules-backup` is a link, a junction or a file, `fix --write` refuses to run (exit code 2).
- **Each file is replaced in one step and checked.** The new content goes to a temporary file in the same folder, which then replaces the old file. If a write fails, the command says how many files were written and where the backup is, and exits with code 3.
- **If Rector cannot process every file, nothing is written.**
- **Files that are not valid UTF-8 are left out of Rector**, because one such file makes Rector's report fail for the whole run. `check` lists them as errors (exit code 3), and `fix` names them in a warning. PHPCompatibility still checks them.
- `vendor`, `node_modules`, `.git` and the backup folder are always left out.

Commit your work, or make sure the folder is under version control, before you run `fix --write`. Then `git diff` shows exactly what changed, and one command undoes it. Add `.php-upgrade-rules-backup/` to your `.gitignore`.

The tools run without a shell, and the generated Rector config and cache live in a temporary folder that is removed afterwards.

## Options

| Option | For | What it does |
|---|---|---|
| `--to <version>` | `check`, `fix`, `config`, `rules` | The PHP version the code must run on, `7.0` to `8.6`. Required, except for `rules`. |
| `--from <version>` | `check`, `fix`, `config`, `rules` | The PHP version the code must still run on during the move. Must be older than `--to`. |
| `--wordpress` | `check`, `config phpcs` | Uses PHPCompatibilityWP instead of PHPCompatibility. |
| `--format <name>` | `check`, `rules`, `versions` | `text` (default), `json` or `md`. `versions` takes `text` or `json`. |
| `--diff` | `check` | Also prints the diffs. |
| `--write` | `fix` | Applies the safe fixes after showing the diff. |
| `--no-backup` | `fix --write` | Does not copy the files first. |
| `--skip <pattern>` | `check`, `fix`, `config` | Leaves out matching paths, for example `*/legacy/*`. Can be repeated. |
| `--exclude-rule <id>` | `check`, `fix`, `config`, `rules` | Leaves out a rule. Can be repeated. `rules` lists the ids. |
| `--fix <level>` | `config rector` | `safe` (default), `review` or `all`. |
| `--rector <path>` | `check`, `fix` | The Rector to use. |
| `--phpcs <path>` | `check` | The PHP_CodeSniffer to use. |
| `--no-rector` | `check` | Runs PHPCompatibility only. Every finding is then listed as a manual change. |
| `--no-phpcs` | `check` | Runs Rector only. |
| `--help`, `-h` | all | Prints the help. |
| `--version` | all | Prints the version. |

Options with a value can also be written as `--name=value`. An option that does not apply to a command is an error.

## Exit codes

| Code | Meaning |
|---|---|
| `0` | Nothing to change. Also returned by `fix` without `--write` after it prints the diff, by a successful `fix --write`, and by `rules`, `config` and `versions`. |
| `1` | `check` found at least one change. |
| `2` | Usage error, for example a missing `--to`, an unknown option, a `--write` path outside the current folder, or a backup folder that is a link. |
| `3` | A tool is missing, has the wrong version or failed, a file could not be checked (including files that are not valid UTF-8), or `fix --write` refused to write (a link, a file outside the folder, a file that changed, or a diff that does not fit). |

In CI, `check` fails the job with code 1 until every change is made. With `--format json`, the `summary` object gives the counts per group.

## How the rules are chosen

Each of the 36 rules in [`rules/catalog.php`](rules/catalog.php) starts from an entry on a "Backward incompatible changes" or "Deprecated features" page of the php.net migration guides, from PHP 7.0 to 8.6. For each one the catalog records:

- the PHP version where the change happens, and the php.net entry it comes from,
- the PHPCompatibility sniffs that find it,
- the Rector rule that fixes it, if one exists,
- its fix level, and the reason for that level.

The fix level follows one test: does the rewrite keep the behaviour of the code?

- **safe:** yes. Aliases, renamed casts and syntax changes, such as `(real)` to `(float)` or `$a{0}` to `$a[0]`.
- **review:** Rector has a rewrite, but the behaviour can change. For example ereg to preg, `each()` to `foreach`, and PHP 4 constructors.
- **manual:** no safe rewrite exists. For example ext/mysql, `strftime()` and `FILTER_SANITIZE_STRING`.

Each rule also records the oldest PHP version that can run the rewritten code. With `--from` older than that, a safe fix is reported as review.

The full list, with the source of each rule, is in [docs/RULES.md](docs/RULES.md). It is generated by `php bin/php-upgrade-rules rules --format md`, and the tests check that it matches the catalog and that every rule cites a real anchor on the php.net migration pages.

## Limitations

- **Migration rules only, not modernisation.** The catalog covers what PHP removed or deprecated. It does not add type declarations, rewrite code to newer syntax that is merely nicer, or change code style. Rector's own PHP sets do that, and much more.
- **No type analysis.** PHPStan is not run, so changes that need type information, such as dynamic properties (deprecated in PHP 8.2), are not found.
- **PHPCompatibility 10 is an alpha release.** Its findings can change between versions.
- **Fixes that need review are never written.** You make those changes yourself, or run Rector with `config rector --fix review` after reading the diff.
- **Static analysis only.** Code built at run time, such as strings passed to `eval()` or function names in variables, cannot be checked.
- **Tested on Ubuntu and Windows.** CI runs the tests with PHP 8.1 to 8.6 on Ubuntu and Windows, and the real tools on Ubuntu. macOS is not tested.
- **Framework rules are not included.** Laravel, Symfony and other framework upgrades need their own tools.
- **Two Rector mappings are left out on purpose**, because they disagree with php.net:
  - Rector's PHP 8.6 set renames `_()` to `gettext()`. The PHP 8.6 deprecation page says the `_()` alias of `gettext()` is not affected.
  - Rector's PHP 8.5 set maps `PDO::SQLITE_ATTR_OPEN_FLAGS` to `Pdo\Sqlite::OPEN_FLAGS`, but the PHP 8.5 deprecation page names `Pdo\Sqlite::ATTR_OPEN_FLAGS`. Only the `PDO::MYSQL_ATTR_*` constants are renamed.

## FAQ

### Does the code I check need to run on PHP 8.1?

No. Only php-upgrade-rules and the tools need PHP 8.1 or later. The code is parsed, not run, so a PHP 5 project can be checked.

### Why does the nested ternary fix add parentheses in a strange place?

PHP 7 read `$a ? 'x' : $b ? 'y' : 'z'` from left to right, and PHP 8 refuses it without parentheses. Rector adds the parentheses that keep the old meaning, which is why the fix is safe. The old meaning is often not what the author intended, so the changed line is worth a look.

### Why is a safe fix listed as review when I use `--from`?

Its rewrite needs a newer PHP version than `--from`. For example, `fputcsv($handle, $row, escape: '\\')` uses a named argument, which needs PHP 8.0, and `fputcsv(...$args, escape: '\\')` needs PHP 8.1.

### Why do I see a manual change that has no rule id?

PHPCompatibility found something that the catalog does not cover, for example syntax that is too new for `--from`. It is listed under the name of the sniff, with a link to the migration guide of the PHP version named in its message when one can be found.

### Can I run it in CI?

Yes. `check` exits with code 1 while changes remain and with code 0 when the code is ready. `--format json` gives a report that scripts can read.

### How do I undo `fix --write`?

With version control, `git checkout -- <path>` or `git restore <path>`. Without it, copy the files back from the backup folder named at the end of the output.

## Running the tests

The tests need PHP 8.1 or later and nothing else. They run offline: Rector and PHP_CodeSniffer are replaced by fakes that replay output recorded from the real tools.

```bash
php tests/run.php            # all PHP tests
php tests/run.php catalog    # only tests whose name contains "catalog"
npm test                     # the PHP tests and the README check script tests, needs Node.js 22 or newer
```

`tests/integration_test.php` runs the real tools and compares their reports with the recorded output. It is skipped unless both variables point to real tools. CI runs it with the newest Rector 2.x, PHP_CodeSniffer 4.x and PHPCompatibility 10 alpha on every push and once a week, so a new release of these tools that changes their output shows up as a failed job:

```bash
PHP_UPGRADE_RULES_REAL_RECTOR=/path/to/vendor/bin/rector \
PHP_UPGRADE_RULES_REAL_PHPCS=/path/to/vendor/bin/phpcs \
php tests/run.php integration
```

## Contributing

Bug reports and pull requests are welcome. Read [CONTRIBUTING.md](CONTRIBUTING.md) before you start, and see [CHANGELOG.md](CHANGELOG.md) for what changed. A new rule needs a php.net migration entry as its source.

To report a vulnerability, follow [SECURITY.md](SECURITY.md).

## License

MIT. See [LICENSE](LICENSE).

Made by [malik7mb7](https://malik7mb7.com/en/).
