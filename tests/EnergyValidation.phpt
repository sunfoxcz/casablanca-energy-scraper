<?php

declare(strict_types=1);

use Sunfox\CasablancaEnergyScraper\Exception\ScraperException;
use Sunfox\CasablancaEnergyScraper\Parser\EnergyStatsParser;
use Tester\Assert;
use Tester\Attributes\DataProvider;
use Tester\Attributes\Throws;
use Tester\TestCase;

require __DIR__ . '/bootstrap.php';

/** @testCase */
final class EnergyValidationTest extends TestCase
{
    #[DataProvider('malformedSummaries')]
    #[Throws(ScraperException::class)]
    public function testMalformedSummary(string $html): void
    {
        EnergyStatsParser::parse($html);
    }

    /** @return array<string, array{string}> */
    protected function malformedSummaries(): array
    {
        $summary = fixture('summary');

        return [
            'empty response' => [''],
            'portal error' => ['<html>Portal unavailable</html>'],
            'unrecognized table' => ['<table><tr><td>Unexpected content</td></tr></table>'],
            'zero month' => [str_replace('12/2025', '00/2025', $summary)],
            'month above twelve' => [str_replace('12/2025', '13/2025', $summary)],
            'zero year' => [str_replace('12/2025', '12/0000', $summary)],
            'unrecognized period' => [str_replace('12/2025', 'unknown', $summary)],
            'missing energy cell' => [str_replace('<td class="tableRight">0,00 kWh</td>', '', $summary)],
            'malformed thousands grouping' => [str_replace('0,00 kWh', '1234 567 kWh', $summary)],
            'overflowing energy value' => [str_replace('0,00 kWh', str_repeat('9', 320) . ' kWh', $summary)],
        ];
    }

    public function testEmptySummary(): void
    {
        Assert::same([], EnergyStatsParser::parse('<table><tr><td>Bez dat</td></tr></table>')->months);
    }
}

new EnergyValidationTest()->run();
