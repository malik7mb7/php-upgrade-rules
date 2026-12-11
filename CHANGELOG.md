# Changelog

All notable changes to php-upgrade-rules are listed here.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and versions follow [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- `check` command: runs Rector (dry run) and PHPCompatibility and lists each change as a safe fix, a fix that needs review, or a manual change, with the php.net migration entry it comes from. Text, Markdown and JSON output.
- `fix` command: prints the diff of the safe fixes; writes them only with `--write`, after a backup.
- `rules`, `config rector|phpcs` and `versions` commands.
- 36 rules for PHP 7.0 to 8.6 in `rules/catalog.php`.
- `--from` for code that must keep running on an older PHP version, and `--wordpress` for PHPCompatibilityWP.
