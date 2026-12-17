<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper\Parser;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Sunfox\CasablancaIsScraper\DTO\EnergyConsumption;
use Sunfox\CasablancaIsScraper\DTO\LocationEnergyConsumption;
use Sunfox\CasablancaIsScraper\Exception\ScraperException;

final class EnergyStatsParser
{
    /**
     * Parse HTML and extract energy consumption data.
     *
     * @return array<EnergyConsumption>
     */
    public static function parse(string $html): array
    {
        $data = [];

        $xpath = self::xpath($html);
        $rows = $xpath->query('//table//tr');

        if ($rows === false) {
            return $data;
        }

        foreach ($rows as $row) {
            if (!$row instanceof DOMElement) {
                continue;
            }

            $cells = $xpath->query('.//td', $row);

            if ($cells === false || $cells->length < 3) {
                continue;
            }

            $monthCell = $cells->item(0);
            $totalCell = $cells->item(1);
            $overLimitCell = $cells->item(2);

            if (
                !$monthCell instanceof DOMElement
                || !$totalCell instanceof DOMElement
                || !$overLimitCell instanceof DOMElement
            ) {
                continue;
            }

            $monthValue = trim($monthCell->textContent);
            $totalConsumption = trim($totalCell->textContent);
            $overLimit = trim($overLimitCell->textContent);

            if (!preg_match('/^(\d{2})\/(\d{4})$/', $monthValue, $matches)) {
                continue;
            }

            $month = (int) $matches[1];
            $year = (int) $matches[2];

            $data[] = new EnergyConsumption(
                year: $year,
                month: $month,
                totalConsumptionKwh: self::parseConsumptionValue($totalConsumption),
                overLimitKwh: self::parseConsumptionValue($overLimit),
            );
        }

        return $data;
    }

    /** @return list<LocationEnergyConsumption> */
    public static function parseDetail(string $html, int $year, int $month): array
    {
        $xpath = self::xpath($html);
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
            if (preg_match('/^([A-Z0-9]+), řada ([0-9]+), stojan ([0-9]+), sekce ([A-Z])$/u', $name, $parts)) {
                $code = sprintf('%s-%02d-%02d-%s', $parts[1], $parts[2], $parts[3], $parts[4]);
            }
            $data[] = new LocationEnergyConsumption(
                year: $year,
                month: $month,
                locationName: $name,
                locationCode: $code,
                totalConsumptionKwh: self::parseConsumptionValue($cells->item(1)->textContent ?? ''),
                overLimitKwh: self::parseConsumptionValue($cells->item(2)->textContent ?? ''),
            );
        }

        return $data;
    }

    private static function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($dom);
    }

    /**
     * Parse consumption value from Czech format to float.
     * "3 496,85 kWh" -> 3496.85
     */
    private static function parseConsumptionValue(string $value): float
    {
        if (!preg_match('/^\s*([0-9]+(?:\s+[0-9]{3})*(?:[,.][0-9]+)?)\s*kWh\s*$/iu', $value, $match)) {
            throw new ScraperException('Invalid energy value.');
        }

        return (float) str_replace(',', '.', preg_replace('/\s+/u', '', $match[1]) ?? $match[1]);
    }
}
