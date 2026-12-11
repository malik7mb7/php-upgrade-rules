<?php

declare(strict_types=1);

namespace PhpUpgradeRules;

/** Runs a command without a shell and collects its output. */
final class Process
{
    public function __construct(
        public readonly int $exitCode,
        public readonly string $stdout,
        public readonly string $stderr,
    ) {
    }

    /**
     * @param list<string> $command program and arguments; never passed through a shell
     */
    public static function run(array $command, string $cwd): self
    {
        $out = tempnam(sys_get_temp_dir(), 'pur');
        $err = tempnam(sys_get_temp_dir(), 'pur');
        if ($out === false || $err === false) {
            throw new ToolError('cannot create temporary files for tool output');
        }
        try {
            $proc = proc_open(
                $command,
                [0 => ['file', self::nullDevice(), 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']],
                $pipes,
                $cwd,
                null,
                ['bypass_shell' => true],
            );
            if (!is_resource($proc)) {
                throw new ToolError('cannot start ' . $command[0]);
            }
            $code = proc_close($proc);
            return new self($code, (string) file_get_contents($out), (string) file_get_contents($err));
        } finally {
            @unlink($out);
            @unlink($err);
        }
    }

    /**
     * How to start a tool: PHP scripts (Composer's vendor/bin proxies, .phar files)
     * run with the same PHP binary as this tool.
     *
     * @return list<string>
     */
    public static function launcher(string $path): array
    {
        $head = (string) @file_get_contents($path, false, null, 0, 200);
        $isPhp = str_starts_with($head, '<?php') || preg_match('/^#!.*\bphp\b/', $head) === 1
            || str_ends_with(strtolower($path), '.phar');
        return $isPhp ? [PHP_BINARY, $path] : [$path];
    }

    private static function nullDevice(): string
    {
        return DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
    }
}
