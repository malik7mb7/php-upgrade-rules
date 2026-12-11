# Changelog

All notable changes to php-upgrade-rules are listed here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [0.1.0] - 2026-12-11

### Added

- `check` command: runs Rector (dry run) and PHPCompatibility and lists each change as a safe fix, a fix that needs review, or a manual change, with the php.net migration entry it comes from. Text, Markdown and JSON output.
- `fix` command: prints the diff of the safe fixes; writes them only with `--write`, after a backup.
- `rules`, `config rector|phpcs` and `versions` commands.
- 36 rules for PHP 7.0 to 8.6 in `rules/catalog.php`.
- `--from` for code that must keep running on an older PHP version, and `--wordpress` for PHPCompatibilityWP.
- CI job that installs the real Rector 2.x, PHP_CodeSniffer 4.x and PHPCompatibility 10 alpha and runs `tests/integration_test.php`, on every push and once a week. PHP 8.6 is in the test matrix.
- README: a PowerShell function for the short command name on Windows, and the real output of `config phpcs --to 8.4 --from 7.4`.
- CI on GitHub runs on Ubuntu and Windows; macOS is not tested. The shared README checker reads files that start with a byte order mark and checks `<a href>` links.
