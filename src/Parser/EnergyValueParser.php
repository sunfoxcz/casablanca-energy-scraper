<?php

declare(strict_types=1);

namespace Sunfox\CasablancaEnergyScraper\Parser;

use Sunfox\CasablancaEnergyScraper\Exception\ScraperException;

/** @internal */
final class EnergyValueParser
{
    /** Parse Czech kWh values, including non-breaking spaces between thousands. */
    public static function parse(string $value): float
    {
        $pattern = '/^\s*((?:[0-9]+|[0-9]{1,3}(?:\s+[0-9]{3})+)(?:[,.][0-9]+)?)\s*kWh\s*$/iu';
        if (preg_match($pattern, $value, $match) !== 1) {
            throw new ScraperException('Invalid energy value.');
        }

        $number = (float) str_replace(',', '.', preg_replace('/\s+/u', '', $match[1]) ?? $match[1]);
        if (!is_finite($number)) {
            throw new ScraperException('Energy value out of range.');
        }

        return $number;
    }
}
