<?php

declare(strict_types=1);

namespace PhpUpgradeRules;

/** Hashes, backups and the checks around writing files. */
final class FileGuard
{
    public const BACKUP_DIR = '.php-upgrade-rules-backup';

    private const SKIP_DIRS = ['vendor', 'node_modules', '.git', self::BACKUP_DIR];

    /**
     * sha256 of every .php file under the paths (vendor, node_modules, .git and backups left out).
     *
     * @param list<string> $paths absolute paths
     * @return array<string, string> absolute path => hash
     */
    public static function snapshot(array $paths): array
    {
        $hashes = [];
        foreach ($paths as $path) {
            if (is_file($path)) {
                $hashes[self::normal($path)] = (string) hash_file('sha256', $path);
                continue;
            }
            $dirs = [$path];
            while ($dirs !== []) {
                $dir = array_pop($dirs);
                $entries = scandir($dir);
                if ($entries === false) {
                    continue;
                }
                foreach ($entries as $name) {
                    if ($name === '.' || $name === '..') {
                        continue;
                    }
                    $full = $dir . DIRECTORY_SEPARATOR . $name;
                    if (is_link($full)) {
                        continue;
                    }
                    if (is_dir($full)) {
                        if (!in_array($name, self::SKIP_DIRS, true)) {
                            $dirs[] = $full;
                        }
                    } elseif (strtolower(pathinfo($name, PATHINFO_EXTENSION)) === 'php') {
                        $hashes[self::normal($full)] = (string) hash_file('sha256', $full);
                    }
                }
            }
        }
        ksort($hashes);
        return $hashes;
    }

    /**
     * Files whose hash changed, appeared or disappeared.
     *
     * @param array<string, string> $before
     * @param array<string, string> $after
     * @return list<string>
     */
    public static function changed(array $before, array $after): array
    {
        $changed = [];
        foreach ($before + $after as $file => $_) {
            if (($before[$file] ?? null) !== ($after[$file] ?? null)) {
                $changed[] = $file;
            }
        }
        sort($changed);
        return $changed;
    }

    /**
     * Copies files into <base>/.php-upgrade-rules-backup/<stamp>/ keeping their relative paths.
     *
     * @param list<string> $files absolute paths inside $base
     */
    public static function backup(array $files, string $base, string $stamp): string
    {
        $root = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . self::BACKUP_DIR . DIRECTORY_SEPARATOR . $stamp;
        $suffix = 1;
        $target = $root;
        while (file_exists($target)) {
            $target = $root . '-' . ++$suffix;
        }
        foreach ($files as $file) {
            $relative = self::relative($file, $base);
            if ($relative === null) {
                throw new \RuntimeException("cannot back up $file: it is outside $base");
            }
            $copy = $target . DIRECTORY_SEPARATOR . $relative;
            if (!is_dir(dirname($copy)) && !mkdir(dirname($copy), 0777, true) && !is_dir(dirname($copy))) {
                throw new \RuntimeException('cannot create ' . dirname($copy));
            }
            if (!copy($file, $copy)) {
                throw new \RuntimeException("cannot copy $file to $copy");
            }
        }
        return $target;
    }

    /**
     * .php files under the paths that are not valid UTF-8. Rector cannot report on them,
     * and one such file makes its JSON report fail for the whole run.
     *
     * @param list<string> $paths absolute paths
     * @param list<string> $skip skip patterns (fnmatch style, forward slashes)
     * @return list<string> absolute paths
     */
    public static function nonUtf8(array $paths, array $skip): array
    {
        $bad = [];
        foreach (array_keys(self::snapshot($paths)) as $file) {
            foreach ($skip as $pattern) {
                if (fnmatch($pattern, $file, FNM_NOESCAPE)) {
                    continue 2;
                }
            }
            $text = (string) file_get_contents($file);
            if (preg_match('//u', $text) !== 1) {
                $bad[] = $file;
            }
        }
        return $bad;
    }

    /**
     * The real path of a file that may be written: it must exist, be a plain file (not a link)
     * and resolve inside $base. Returns null when it may not be written.
     */
    public static function writable(string $file, string $base): ?string
    {
        if (is_link($file) || !is_file($file)) {
            return null;
        }
        $real = realpath($file);
        $root = realpath($base);
        if ($real === false || $root === false || self::relative($real, $root) === null) {
            return null;
        }
        return self::normal($real);
    }

    /** Refuses a backup folder that is a link or a junction, or that resolves somewhere else. */
    public static function checkBackupDir(string $base): void
    {
        $dir = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . self::BACKUP_DIR;
        if (!file_exists($dir) && !is_link($dir)) {
            return;
        }
        $real = realpath($dir);
        $expected = realpath($base);
        if (is_link($dir) || !is_dir($dir) || $real === false || $expected === false
            || self::relative($real, $expected) !== self::BACKUP_DIR) {
            throw new UsageError(self::BACKUP_DIR . ' is a link, a junction or not a folder, so no backup can be written there safely. '
                . 'Remove it, or run with --no-backup.');
        }
    }

    /** Replaces a file through a temporary file in the same folder, then checks what was written. */
    public static function replace(string $file, string $content): void
    {
        $temp = dirname($file) . DIRECTORY_SEPARATOR . '.' . basename($file) . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (file_put_contents($temp, $content, LOCK_EX) !== strlen($content)) {
            @unlink($temp);
            throw new \RuntimeException("cannot write $file");
        }
        $mode = @fileperms($file);
        if ($mode !== false) {
            @chmod($temp, $mode & 0777);
        }
        if (!@rename($temp, $file)) {
            @unlink($temp);
            throw new \RuntimeException("cannot replace $file");
        }
        if (hash_file('sha256', $file) !== hash('sha256', $content)) {
            throw new \RuntimeException("$file does not hold what was written");
        }
    }

    /** Path relative to $base, or null when it is not inside $base. */
    public static function relative(string $path, string $base): ?string
    {
        $p = self::normal($path);
        $b = rtrim(self::normal($base), '/');
        $caseless = DIRECTORY_SEPARATOR === '\\';
        if ($caseless ? strcasecmp($p, $b) === 0 : $p === $b) {
            return '';
        }
        $prefix = $b . '/';
        $head = substr($p, 0, strlen($prefix));
        if ($caseless ? strcasecmp($head, $prefix) !== 0 : $head !== $prefix) {
            return null;
        }
        return substr($p, strlen($prefix));
    }

    /** Forward slashes, no trailing slash, no "." parts. */
    public static function normal(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $path = preg_replace('#/\./#', '/', $path) ?? $path;
        $path = preg_replace('#/+#', '/', $path) ?? $path;
        return strlen($path) > 1 ? rtrim($path, '/') : $path;
    }
}
