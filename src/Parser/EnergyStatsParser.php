<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper\Parser;

use DOMElement;
use Sunfox\CasablancaIsScraper\DTO\EnergyConsumption;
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
}
