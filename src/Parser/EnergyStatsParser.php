<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper\Parser;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Sunfox\CasablancaIsScraper\DTO\EnergyConsumption;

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

        libxml_use_internal_errors(true);

        $dom = new DOMDocument();
        $dom->loadHTML($html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        $xpath = new DOMXPath($dom);
        $rows = $xpath->query('//table//tr');

        if ($rows === false) {
            libxml_clear_errors();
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

        libxml_clear_errors();

        return $data;
    }

    /**
     * Parse consumption value from Czech format to float.
     * "3 496,85 kWh" -> 3496.85
     */
    private static function parseConsumptionValue(string $value): float
    {
        $value = preg_replace('/\s*kWh\s*$/i', '', $value) ?? $value;
        $value = preg_replace('/\s+/', '', $value) ?? $value;
        $value = str_replace(',', '.', $value);

        return (float) $value;
    }
}
