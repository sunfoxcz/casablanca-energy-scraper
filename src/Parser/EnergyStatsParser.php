<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper\Parser;

use DOMElement;
use Sunfox\CasablancaIsScraper\DTO\EnergyConsumption;
use Sunfox\CasablancaIsScraper\DTO\LocationEnergyConsumption;
use Sunfox\CasablancaIsScraper\Exception\ScraperException;

/** @internal */
final class EnergyStatsParser
{
    /** @return list<EnergyConsumption> */
    public static function parse(string $html): array
    {
        $xpath = HtmlDocument::xpath($html);
        $rows = $xpath->query('//table//tr[td and not(.//table)]');
        if ($rows === false) {
            throw new ScraperException('Cannot read the energy summary.');
        }

        $data = [];
        $empty = false;
        foreach ($rows as $row) {
            if (!$row instanceof DOMElement) {
                continue;
            }

            $cells = $row->getElementsByTagName('td');
            $period = trim($cells->item(0)->textContent ?? '');
            if ($period === 'Bez dat') {
                $empty = true;
                continue;
            }

            if (preg_match('/^(\d{2})\/(\d{4})$/', $period, $matches) !== 1) {
                if (preg_match('/\d\s*kWh/iu', $row->textContent) === 1) {
                    throw new ScraperException('Invalid energy summary period.');
                }
                continue;
            }

            $month = (int) $matches[1];
            $year = (int) $matches[2];
            if ($month < 1 || $month > 12 || $year < 1000) {
                throw new ScraperException('Invalid energy summary period.');
            }

            $data[] = new EnergyConsumption(
                year: $year,
                month: $month,
                totalConsumptionKwh: EnergyValueParser::parse($cells->item(1)->textContent ?? ''),
                overLimitKwh: EnergyValueParser::parse($cells->item(2)->textContent ?? ''),
            );
        }

        if ($data === [] && !$empty) {
            throw new ScraperException('Missing energy summary.');
        }

        return $data;
    }

    /** @return list<LocationEnergyConsumption> */
    public static function parseDetail(string $html, int $year, int $month): array
    {
        $xpath = HtmlDocument::xpath($html);
        $titles = $xpath->query('//div[@class="title"]');
        $title = $titles !== false && $titles->length === 1 ? $titles->item(0) : null;
        if (
            !$title instanceof DOMElement
            || !in_array(trim($title->textContent), [sprintf('%02d/%04d', $month, $year), "$month/$year"], true)
        ) {
            throw new ScraperException("Missing or unexpected monthly detail for $month/$year.");
        }

        $rows = $xpath->query('following-sibling::table[1]//tr[td]', $title);
        if ($rows === false || $rows->length === 0) {
            throw new ScraperException("No distribution points for $month/$year.");
        }

        $data = [];
        foreach ($rows as $row) {
            $cells = $row instanceof DOMElement ? $row->getElementsByTagName('td') : null;
            if ($cells === null || $cells->length !== 3) {
                throw new ScraperException('Unexpected energy detail row.');
            }
            $name = trim(preg_replace('/\s+/u', ' ', $cells->item(0)->textContent ?? '') ?? '');
            if ($name === '') {
                throw new ScraperException('Missing distribution point name.');
            }

            // Monthly HTML only has labels. Match the daily chart codes for known rack labels.
            $code = null;
            $pattern = '/^([A-Z0-9]+), řada ([0-9]+), stojan ([0-9]+), sekce ([A-Z])$/u';
            if (preg_match($pattern, $name, $parts) === 1) {
                $code = sprintf('%s-%02d-%02d-%s', $parts[1], $parts[2], $parts[3], $parts[4]);
            }
            $data[] = new LocationEnergyConsumption(
                year: $year,
                month: $month,
                locationName: $name,
                locationCode: $code,
                totalConsumptionKwh: EnergyValueParser::parse($cells->item(1)->textContent ?? ''),
                overLimitKwh: EnergyValueParser::parse($cells->item(2)->textContent ?? ''),
            );
        }

        return $data;
    }
}
