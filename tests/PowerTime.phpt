<?php

declare(strict_types=1);

use Sunfox\CasablancaEnergyScraper\DTO\PowerReading;
use Sunfox\CasablancaEnergyScraper\Exception\ScraperException;
use Sunfox\CasablancaEnergyScraper\Parser\PowerChartParser;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

/** @return list<string> */
function chartTimes(string $reference, string ...$labels): array
{
    $html = sprintf(
        '<canvas id="measurements-server_power_chart-power" data-labels="%s" '
        . 'data-data1="%s" data-data1label="Příkon (W)"></canvas>',
        htmlspecialchars(json_encode($labels, JSON_THROW_ON_ERROR)),
        json_encode(array_fill(0, count($labels), 1), JSON_THROW_ON_ERROR),
    );
    $chart = PowerChartParser::parse($html, new DateTimeImmutable($reference));
    return array_map(static fn(PowerReading $r) => $r->timestamp->format('Y-m-d H:i P e'), $chart->readings);
}

date_default_timezone_set('America/New_York');
$yearEnd = ['2025-12-31 23:55 +01:00 Europe/Prague', '2026-01-01 00:00 +01:00 Europe/Prague'];
Assert::same($yearEnd, chartTimes('2026-01-01 01:00 UTC', '31.12. 23:55', '01.01. 00:00'));
Assert::same($yearEnd, chartTimes('2025-12-31 23:30 UTC', '', '01.01. 00:00'));
Assert::same('America/New_York', date_default_timezone_get());

Assert::same([
    '2026-03-29 01:55 +01:00 Europe/Prague',
    '2026-03-29 03:00 +02:00 Europe/Prague',
], chartTimes('2026-03-29', '29.03. 01:55', '29.03. 03:00'));

Assert::same([
    '2026-10-25 02:55 +02:00 Europe/Prague',
    '2026-10-25 02:00 +01:00 Europe/Prague',
], chartTimes('2026-10-25', '25.10. 02:55', '25.10. 02:00'));
Assert::same([
    '2026-10-25 02:55 +01:00 Europe/Prague',
    '2026-10-25 03:00 +01:00 Europe/Prague',
], chartTimes('2026-10-25', '25.10. 02:55', '25.10. 03:00'));

foreach (['25.10. 02:30', '29.03. 02:30', '29.02. 00:00', '31.04. 00:00', '16.12. 25:00', 'invalid'] as $label) {
    Assert::exception(fn() => chartTimes('2026-06-01', $label), ScraperException::class);
}
Assert::exception(fn() => chartTimes('2026-01-01', '01.01. 01:00', '01.01. 01:10'), ScraperException::class);
