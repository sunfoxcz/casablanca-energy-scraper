<?php

declare(strict_types=1);

namespace Sunfox\CasablancaEnergyScraper\Parser;

use DOMElement;
use DOMXPath;
use Sunfox\CasablancaEnergyScraper\DTO\EnergyConsumption;
use Sunfox\CasablancaEnergyScraper\Exception\ScraperException;
use Sunfox\CasablancaEnergyScraper\Internal\EnergyStatsPage;

/** @internal */
final class EnergyStatsParser
{
    public static function parse(string $html): EnergyStatsPage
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

        return new EnergyStatsPage($data, self::highestLinkedPage($xpath));
    }

    private static function highestLinkedPage(DOMXPath $xpath): int
    {
        $links = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " fcenter ")]//a[@href]');
        if ($links === false) {
            throw new ScraperException('Cannot read the energy summary pagination.');
        }

        $highest = 1;
        foreach ($links as $link) {
            if (!$link instanceof DOMElement) {
                continue;
            }

            $url = parse_url($link->getAttribute('href'));
            if (!isset($url['query']) || ($url['path'] ?? '') !== '/serverhousing/') {
                continue;
            }

            parse_str($url['query'], $query);
            if (($query['sub'] ?? null) !== 'stats' || !isset($query['mereni_energie'], $query['page'])) {
                continue;
            }

            $page = filter_var($query['page'], FILTER_VALIDATE_INT);
            if ($page === false || $page < 1) {
                throw new ScraperException('Invalid energy summary page number.');
            }
            $highest = max($highest, $page);
        }

        return $highest;
    }
}
