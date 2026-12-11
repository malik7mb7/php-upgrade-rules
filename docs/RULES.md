# Rules

Every rule cites the php.net migration guide entry it comes from. Fix levels: `safe` (Rector writes it with `fix --write`), `review` (Rector shows a diff, never written by this tool), `manual` (found by PHPCompatibility, no automatic fix).

This file is generated with `php bin/php-upgrade-rules rules --format md`.

| Rule | PHP | Change | Fix | Source |
|---|---|---|---|---|
| `ereg-removed` | 7.0 | The ereg functions were removed | review | [php.net](https://www.php.net/manual/en/migration70.incompatible.php#migration70.incompatible.removed-functions.ereg) |
| `mysql-removed` | 7.0 | The mysql_* functions (ext/mysql) were removed | manual | [php.net](https://www.php.net/manual/en/migration70.incompatible.php#migration70.incompatible.removed-functions.mysql) |
| `php4-constructor` | 8.0 | Methods named like their class are no longer constructors | review | [php.net](https://www.php.net/manual/en/migration80.incompatible.php#migration80.incompatible.core.other) |
| `each-removed` | 8.0 | each() was removed | review | [php.net](https://www.php.net/manual/en/migration80.incompatible.php#migration80.incompatible.core.other) |
| `create-function-removed` | 8.0 | create_function() was removed | review | [php.net](https://www.php.net/manual/en/migration80.incompatible.php#migration80.incompatible.core.other) |
| `unset-cast-removed` | 8.0 | The (unset) cast was removed | review | [php.net](https://www.php.net/manual/en/migration80.incompatible.php#migration80.incompatible.core.other) |
| `real-cast-removed` | 8.0 | The (real) cast and is_real() were removed | safe | [php.net](https://www.php.net/manual/en/migration80.incompatible.php#migration80.incompatible.core.other) |
| `curly-brace-offset-removed` | 8.0 | Curly braces for array and string offsets were removed | safe | [php.net](https://www.php.net/manual/en/migration80.incompatible.php#migration80.incompatible.core.other) |
| `nested-ternary-parentheses` | 8.0 | Nested ternaries need explicit parentheses | safe | [php.net](https://www.php.net/manual/en/migration80.incompatible.php#migration80.incompatible.core.other) |
| `implode-reverse-order` | 8.0 | implode() with the array first and the separator second was removed | safe | [php.net](https://www.php.net/manual/en/migration80.incompatible.php#migration80.incompatible.standard) |
| `money-format-removed` | 8.0 | money_format() was removed | review | [php.net](https://www.php.net/manual/en/migration80.incompatible.php#migration80.incompatible.standard) |
| `restore-include-path-removed` | 8.0 | restore_include_path() was removed | safe | [php.net](https://www.php.net/manual/en/migration80.incompatible.php#migration80.incompatible.standard) |
| `hebrevc-removed` | 8.0 | hebrevc() was removed | review | [php.net](https://www.php.net/manual/en/migration80.incompatible.php#migration80.incompatible.standard) |
| `magic-quotes-removed` | 8.0 | get_magic_quotes_gpc() and get_magic_quotes_runtime() were removed | manual | [php.net](https://www.php.net/manual/en/migration80.incompatible.php#migration80.incompatible.standard) |
| `optional-before-required` | 8.0 | An optional parameter before a required one | manual | [php.net](https://www.php.net/manual/en/migration80.deprecated.php#migration80.deprecated.core) |
| `define-case-insensitive` | 8.0 | Case-insensitive constants were removed; the third argument of define() is deprecated | safe | [php.net](https://www.php.net/manual/en/migration80.incompatible.php#migration80.incompatible.core.other) |
| `filter-sanitize-string` | 8.1 | FILTER_SANITIZE_STRING and FILTER_SANITIZE_STRIPPED are deprecated | manual | [php.net](https://www.php.net/manual/en/migration81.deprecated.php#migration81.deprecated.filter) |
| `strftime-deprecated` | 8.1 | strftime(), gmstrftime(), strptime(), date_sunrise() and date_sunset() are deprecated | manual | [php.net](https://www.php.net/manual/en/migration81.deprecated.php#migration81.deprecated.date) |
| `mhash-deprecated` | 8.1 | The mhash*() functions are deprecated | manual | [php.net](https://www.php.net/manual/en/migration81.deprecated.php#migration81.deprecated.hash) |
| `dollar-brace-interpolation` | 8.2 | "${var}" string interpolation is deprecated | safe | [php.net](https://www.php.net/manual/en/migration82.deprecated.php#migration82.deprecated.core.dollar-brace-interpolation) |
| `utf8-encode-decode` | 8.2 | utf8_encode() and utf8_decode() are deprecated | review | [php.net](https://www.php.net/manual/en/migration82.deprecated.php#migration82.deprecated.standard) |
| `get-class-no-args` | 8.3 | get_class() and get_parent_class() without arguments are deprecated | safe | [php.net](https://www.php.net/manual/en/migration83.deprecated.php#migration83.deprecated.core.get-class) |
| `implicitly-nullable-parameter` | 8.4 | Implicitly nullable parameter types are deprecated | safe | [php.net](https://www.php.net/manual/en/migration84.deprecated.php#migration84.deprecated.core.implicitly-nullable-parameter) |
| `csv-escape-default` | 8.4 | Relying on the default escape argument of the CSV functions is deprecated | safe | [php.net](https://www.php.net/manual/en/migration84.deprecated.php#migration84.deprecated.standard) |
| `trigger-error-user-error` | 8.4 | trigger_error() with E_USER_ERROR is deprecated | manual | [php.net](https://www.php.net/manual/en/migration84.deprecated.php#migration84.deprecated.core) |
| `lcg-value-deprecated` | 8.4 | lcg_value() is deprecated | manual | [php.net](https://www.php.net/manual/en/migration84.deprecated.php#migration84.deprecated.random) |
| `non-canonical-casts` | 8.5 | The casts (integer), (boolean), (double) and (binary) are deprecated | safe | [php.net](https://www.php.net/manual/en/migration85.deprecated.php#migration85.deprecated.core.non-canonical-cast-names) |
| `case-semicolon` | 8.5 | Ending a case with a semicolon is deprecated | safe | [php.net](https://www.php.net/manual/en/migration85.deprecated.php#migration85.deprecated.core.case-statements-with-semicolon) |
| `backtick-operator` | 8.5 | The backtick operator is deprecated | safe | [php.net](https://www.php.net/manual/en/migration85.deprecated.php#migration85.deprecated.core.the-backtick-operator) |
| `debuginfo-null` | 8.5 | Returning null from __debugInfo() is deprecated | safe | [php.net](https://www.php.net/manual/en/migration85.deprecated.php#migration85.deprecated.core.return-null-from-debuginfo) |
| `null-array-offset` | 8.5 | null as an array offset in array_key_exists() is deprecated | safe | [php.net](https://www.php.net/manual/en/migration85.deprecated.php#migration85.deprecated.core.using-null-as-an-array-offset) |
| `no-op-close-functions` | 8.5 | curl_close(), curl_share_close(), finfo_close(), imagedestroy() and xml_parser_free() are deprecated | review | [php.net](https://www.php.net/manual/en/migration85.deprecated.php#migration85.deprecated.curl) |
| `mysqli-execute-alias` | 8.5 | mysqli_execute() is deprecated | safe | [php.net](https://www.php.net/manual/en/migration85.deprecated.php#migration85.deprecated.mysqli) |
| `pdo-mysql-constants` | 8.5 | PDO::MYSQL_ATTR_* constants are deprecated | safe | [php.net](https://www.php.net/manual/en/migration85.deprecated.php#migration85.deprecated.pdo) |
| `type-function-aliases` | 8.6 | is_double(), is_long(), is_integer() and doubleval() are deprecated | safe | [php.net](https://www.php.net/manual/en/migration86.deprecated.php#migration86.deprecated.core.type-function-aliases) |
| `return-in-finally` | 8.6 | return inside a finally block is deprecated | manual | [php.net](https://www.php.net/manual/en/migration86.deprecated.php#migration86.deprecated.core.return-in-finally) |
