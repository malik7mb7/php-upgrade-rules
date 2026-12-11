<?php

declare(strict_types=1);

namespace PhpUpgradeRules;

/**
 * Applies a unified diff (as Rector prints it) to the original text.
 * Used to check that what Rector wrote is exactly what the dry run showed.
 */
final class Patch
{
    /** @throws \UnexpectedValueException when the diff does not fit the text */
    public static function apply(string $original, string $diff): string
    {
        $old = preg_split('/(?<=\n)/', $original, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $rows = explode("\n", $diff);
        if (end($rows) === '') {
            array_pop($rows);
        }
        $out = '';
        $pos = 0; // next unread line of $old
        $inHunk = false;
        $count = count($rows);
        for ($i = 0; $i < $count; $i++) {
            $row = $rows[$i];
            if (preg_match('/^@@ -(\d+)(?:,(\d+))? \+\d+(?:,\d+)? @@/', $row, $m) === 1) {
                $start = (int) $m[1] - (($m[2] ?? '1') === '0' ? 0 : 1);
                if ($start < $pos || $start > count($old)) {
                    throw new \UnexpectedValueException("hunk at line {$m[1]} does not fit");
                }
                for (; $pos < $start; $pos++) {
                    $out .= $old[$pos];
                }
                $inHunk = true;
                continue;
            }
            if (!$inHunk) {
                if (str_starts_with($row, '--- ') || str_starts_with($row, '+++ ')) {
                    continue;
                }
                throw new \UnexpectedValueException('text before the first hunk');
            }
            $noNewline = isset($rows[$i + 1]) && str_starts_with($rows[$i + 1], '\\');
            $type = $row[0] ?? ' ';
            $text = substr($row, 1) . ($noNewline ? '' : "\n");
            if ($type === ' ' || $type === '-') {
                if (!isset($old[$pos]) || $old[$pos] !== $text) {
                    throw new \UnexpectedValueException('line ' . ($pos + 1) . ' does not match the diff');
                }
                if ($type === ' ') {
                    $out .= $text;
                }
                $pos++;
            } elseif ($type === '+') {
                $out .= $text;
            } elseif ($type === '\\') {
                continue;
            } else {
                throw new \UnexpectedValueException('unknown diff line: ' . substr($row, 0, 40));
            }
            if ($noNewline) {
                $i++;
            }
        }
        for (; $pos < count($old); $pos++) {
            $out .= $old[$pos];
        }
        return $out;
    }
}
