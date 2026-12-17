<?php

declare(strict_types=1);

use Sunfox\CasablancaIsScraper\Exception\ScraperException;
use Sunfox\CasablancaIsScraper\Parser\EnergyStatsParser;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

$summary = fixture('summary');
foreach ([
    '',
    '<html>Portal unavailable</html>',
    '<table><tr><td>Unexpected content</td></tr></table>',
    str_replace('12/2025', '00/2025', $summary),
    str_replace('12/2025', '13/2025', $summary),
    str_replace('12/2025', '12/0000', $summary),
    str_replace('12/2025', 'unknown', $summary),
    str_replace('<td class="tableRight">0,00 kWh</td>', '', $summary),
    str_replace('0,00 kWh', '1234 567 kWh', $summary),
    str_replace('0,00 kWh', str_repeat('9', 320) . ' kWh', $summary),
] as $invalid) {
    Assert::exception(fn() => EnergyStatsParser::parse($invalid), ScraperException::class);
}
Assert::same([], EnergyStatsParser::parse('<table><tr><td>Bez dat</td></tr></table>')->months);
