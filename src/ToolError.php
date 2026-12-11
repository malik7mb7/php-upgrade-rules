<?php

declare(strict_types=1);

namespace PhpUpgradeRules;

/** A tool is missing, too old, or gave output that cannot be read. Exit code 3. */
final class ToolError extends \RuntimeException
{
}
