<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Sunfox\CasablancaIsScraper\Exception\ScraperException;
use Sunfox\CasablancaIsScraper\Parser\EnergyStatsParser;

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
    expectException(InvalidArgumentException::class, fn() => $client->getEnergyConsumptionDetail($year, $month));
}
check(!$portal->requests, 'Validate before login');

$rows = $client->getEnergyConsumptionDetail(2025, 3);
check(count($rows) === 3, 'All locations in one response');
check($rows[0]->year === 2025 && $rows[0]->month === 3, 'Requested period');
check($rows[0]->locationName === 'HC1, řada 2, stojan 3, sekce A', 'Czech label');
check($rows[0]->locationCode === 'HC1-02-03-A', 'Match chart code');
check($rows[0]->totalConsumptionKwh === 1234.56 && $rows[0]->overLimitKwh === 12.34, 'Consumption and excess');
check($rows[1]->locationCode === 'HC1-02-03-B' && $rows[1]->totalConsumptionKwh === 0.0, 'Idle location');
check($rows[2]->locationCode === null && $rows[2]->totalConsumptionKwh === 2345.01, 'Unknown name and NBSP');
check($client->getEnergyConsumptionDetail(2025, 4)[0]->month === 4, 'Next month');
check(count($portal->requests) === 3 && $portal->requests[0]->getMethod() === 'POST', 'One login for two months');
foreach ([1 => 3, 2 => 4] as $index => $month) {
    $request = $portal->requests[$index];
    check($request->getMethod() === 'GET', 'Fetch detail with GET');
    check($request->getRequestTarget() === "/serverhousing?mereni_energie_detail=1&year=2025&month=$month", 'Detail URL');
    check($request->getHeaderLine('X-Requested-With') === 'XMLHttpRequest', 'Request HTML fragment');
    check($request->getHeaderLine('Cookie') === 'session=test', 'Authenticated detail');
}
expectException(ScraperException::class, fn() => $client->getEnergyConsumptionDetail(2025, 5));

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
    expectException(ScraperException::class, fn() => EnergyStatsParser::parseDetail($invalid, 2025, 3));
}
$extra = fixture('summary');
check(count(EnergyStatsParser::parseDetail($extra . $detail . $extra, 2025, 3)) === 3, 'Ignore unrelated tables');
$totals = $client->getEnergyConsumption();
check(count($totals) === 2 && count($portal->requests) === 9, 'No detail requests during summary fetch');
$unitless = str_replace('0,00 kWh', '0,00', fixture('summary'));
expectException(ScraperException::class, fn() => EnergyStatsParser::parse($unitless));

echo "Monthly detail OK\n";
