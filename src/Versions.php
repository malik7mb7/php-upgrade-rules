<?php

declare(strict_types=1);

namespace PhpUpgradeRules;

/**
 * PHP branch dates and platform requirements, copied from the official pages.
 * Dates are ISO (YYYY-MM-DD). The data is a snapshot; see CHECKED.
 */
final class Versions
{
    public const CHECKED = '2026-12-11';

    public const PHP_SOURCE = 'https://www.php.net/supported-versions.php';
    public const PHP_EOL_SOURCE = 'https://www.php.net/eol.php';

    /** Branches the tool can target, oldest first. */
    public const TARGETS = ['7.0', '7.1', '7.2', '7.3', '7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5', '8.6'];

    /**
     * branch => [released, active support until, security support until]
     * Released dates for end-of-life branches are left empty: php.net lists only their end of life.
     */
    public const BRANCHES = [
        '7.0' => ['', '', '2019-01-10'],
        '7.1' => ['', '', '2019-12-01'],
        '7.2' => ['', '', '2020-11-30'],
        '7.3' => ['', '', '2021-12-06'],
        '7.4' => ['', '', '2022-11-28'],
        '8.0' => ['', '', '2023-11-26'],
        '8.1' => ['', '', '2025-12-31'],
        '8.2' => ['2022-12-08', '2024-12-31', '2026-12-31'],
        '8.3' => ['2023-11-23', '2025-12-31', '2027-12-31'],
        '8.4' => ['2024-11-21', '2026-12-31', '2028-12-31'],
        '8.5' => ['2025-11-20', '2027-12-31', '2029-12-31'],
        '8.6' => ['2026-11-19', '2028-12-31', '2030-12-31'],
    ];

    /** Platform requirements, as published on the CHECKED date. */
    public const PLATFORMS = [
        [
            'name' => 'WordPress 7.2',
            'minimum' => '7.4',
            'note' => 'Compatible with PHP 7.4 to 8.6; PHP 8.3 or later recommended',
            'sources' => [
                'https://make.wordpress.org/core/handbook/references/php-compatibility-and-wordpress-versions/',
                'https://wordpress.org/about/requirements/',
            ],
        ],
        [
            'name' => 'WooCommerce 11.3',
            'minimum' => '7.4',
            'note' => 'Hosting guide asks for PHP 8.3 or later, tested up to PHP 8.4',
            'sources' => [
                'https://wordpress.org/plugins/woocommerce/',
                'https://woocommerce.com/document/server-requirements/',
            ],
        ],
    ];

    public static function isTarget(string $version): bool
    {
        return in_array($version, self::TARGETS, true);
    }

    /** "active", "security" or "eol" on the given day (YYYY-MM-DD). */
    public static function status(string $branch, string $today): string
    {
        [, $active, $security] = self::BRANCHES[$branch];
        if ($today > $security) {
            return 'eol';
        }
        if ($active !== '' && $today <= $active) {
            return 'active';
        }
        return 'security';
    }

    /** The branch after $version, or null for the newest one. */
    public static function next(string $version): ?string
    {
        $i = array_search($version, self::TARGETS, true);
        if ($i === false || !isset(self::TARGETS[$i + 1])) {
            return null;
        }
        return self::TARGETS[$i + 1];
    }

    /** 8.4 => 80400, the format Rector and PHPStan use. */
    public static function id(string $version): int
    {
        [$major, $minor] = array_map('intval', explode('.', $version));
        return $major * 10000 + $minor * 100;
    }
}
