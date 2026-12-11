<?php
// Made-up code that is already fine for PHP 8.4. It is only used by the tests.

declare(strict_types=1);

final class Money
{
    public function __construct(private readonly int $cents)
    {
    }

    public function format(?string $currency = null): string
    {
        return sprintf('%s %d.%02d', $currency ?? 'JOD', intdiv($this->cents, 100), $this->cents % 100);
    }
}
