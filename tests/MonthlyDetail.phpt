<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Sunfox\CasablancaIsScraper\Exception\RequestException;
use Sunfox\CasablancaIsScraper\Exception\ScraperException;
use Sunfox\CasablancaIsScraper\Parser\EnergyDetailParser;
use Sunfox\CasablancaIsScraper\Parser\EnergyStatsParser;
use Tester\Assert;

require_once __DIR__ . '/bootstrap.php';

$detail = fixture('detail');
$next = str_replace('03/2025', '04/2025', $detail);
$portal = new MockPortal(
    new Response(200, ['Set-Cookie' => 'session=test; Path=/; Secure'], 'OK'),
    new Response(200, [], $detail),
    new Response(200, [], $next),
    new Response(503),
    ...array_fill(0, 5, new Response(200, [], fixture('summary'))),
);
$client = $portal->client;

foreach ([[2025, 0], [2025, 13], [999, 1], [10000, 1]] as [$year, $month]) {
    Assert::exception(fn() => $client->getEnergyConsumptionDetail($year, $month), InvalidArgumentException::class);
}
Assert::same([], $portal->requests);

$rows = $client->getEnergyConsumptionDetail(2025, 3);
Assert::count(3, $rows);
Assert::same(2025, $rows[0]->year);
Assert::same(3, $rows[0]->month);
Assert::same('HC1, řada 2, stojan 3, sekce A', $rows[0]->locationName);
Assert::same('HC1-02-03-A', $rows[0]->locationCode);
Assert::same(1234.56, $rows[0]->totalConsumptionKwh);
Assert::same(12.34, $rows[0]->overLimitKwh);
Assert::same('HC1-02-03-B', $rows[1]->locationCode);
Assert::same(0.0, $rows[1]->totalConsumptionKwh);
Assert::null($rows[2]->locationCode);
Assert::same(2345.01, $rows[2]->totalConsumptionKwh);
Assert::same(4, $client->getEnergyConsumptionDetail(2025, 4)[0]->month);
Assert::count(3, $portal->requests);
Assert::same('POST', $portal->requests[0]->getMethod());
foreach ([1 => 3, 2 => 4] as $index => $month) {
    $request = $portal->requests[$index];
    Assert::same('GET', $request->getMethod());
    Assert::same("/serverhousing?mereni_energie_detail=1&year=2025&month=$month", $request->getRequestTarget());
    Assert::same('XMLHttpRequest', $request->getHeaderLine('X-Requested-With'));
    Assert::same('session=test', $request->getHeaderLine('Cookie'));
}
Assert::exception(fn() => $client->getEnergyConsumptionDetail(2025, 5), RequestException::class);

foreach ([
    '',
    '<div class="title">03/2025</div><table></table>',
    $next,
    $detail . $next,
    str_replace('0,00 kWh', '—', $detail),
    str_replace('12,34 kWh', '12,34', $detail),
    str_replace('Jiné místo', '&nbsp;', $detail),
    str_replace('<td>Jiné místo</td>', '', $detail),
] as $invalid) {
    Assert::exception(fn() => EnergyDetailParser::parse($invalid, 2025, 3), ScraperException::class);
}
$extra = fixture('summary');
Assert::count(3, EnergyDetailParser::parse($extra . $detail . $extra, 2025, 3));
$totals = $client->getEnergyConsumption();
Assert::count(2, $totals);
Assert::count(9, $portal->requests);
$unitless = str_replace('0,00 kWh', '0,00', fixture('summary'));
Assert::exception(fn() => EnergyStatsParser::parse($unitless), ScraperException::class);
