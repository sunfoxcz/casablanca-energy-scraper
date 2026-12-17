<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Sunfox\CasablancaIsScraper\Exception\AuthenticationException;
use Sunfox\CasablancaIsScraper\Exception\ScraperException;
use Sunfox\CasablancaIsScraper\Parser\DailyPowerParser;

require_once __DIR__ . '/bootstrap.php';

date_default_timezone_set('Europe/Prague');

// The portal redirects after login. The same session must cover stats and charts.
$login = new Response(303, ['Location' => '/', 'Set-Cookie' => 'session=test; Path=/; Secure']);
$ok = new Response(200, [], 'OK');
$summary = fixture('summary');
$watts = fixture('watts');
$kilowatts = fixture('kilowatts');
$portal = new MockPortal(
    $login,
    $ok,
    new Response(200, [], $summary),
    new Response(200, [], str_replace('2025', '2026', $summary)),
    new Response(200, [], $summary),
    new Response(200, [], '<table><tr><td>Bez dat</td></tr></table>'),
    new Response(200, [], str_replace('2025', '2024', $summary)),
    new Response(200, [], $watts),
    new Response(200, [], $kilowatts),
);

$months = $portal->client->getEnergyConsumption();
check(array_column($months, 'year') === [2026, 2026, 2025, 2025, 2024, 2024], 'Sort and deduplicate months');
check(array_column($months, 'month') === [12, 8, 12, 8, 12, 8], 'Sort within the year');
check($months[0]->totalConsumptionKwh === 1234.56 && $months[0]->overLimitKwh === 0.0, 'Czech thousands and zero');
check($months[1]->totalConsumptionKwh === 987.65 && $months[1]->overLimitKwh === 12.34, 'Nonzero excess');

$points = $portal->client->getDailyPowerConsumption();
check(count($portal->requests) === 9, 'One login, redirect, five pages and two graphs');
check($portal->requests[0]->getMethod() === 'POST' && $portal->requests[0]->getRequestTarget() === '/login', 'Login');
for ($page = 1; $page <= 5; $page++) {
    $request = $portal->requests[$page + 1];
    check($request->getRequestTarget() === "/serverhousing/?mereni_energie&sub=stats&page=$page", "Stats page $page");
    check($request->getHeaderLine('Cookie') === 'session=test', 'Keep the login cookie');
}
$graphs = '/serverhousing/?mereni_energie&sub=graphs';
check($portal->requests[7]->getRequestTarget() === $graphs, 'Read first graph from the selector page');
check($portal->requests[8]->getRequestTarget() === "$graphs&location_code=HC1-02-03-B", 'Request second graph');
check($portal->requests[8]->getHeaderLine('Cookie') === 'session=test', 'Reuse session for graphs');

check(array_column($points, 'locationCode') === ['HC1-02-03-A', 'HC1-02-03-B'], 'Both locations');
[$a, $b] = $points;
check($a->locationName === 'HC1, řada 2, stojan 3, sekce A', 'UTF-8 location');
check(count($a->readings) === 13 && $a->readings[0]->powerKw === 0.0, 'Keep zero readings');
check($a->readings[1]->powerKw === 0.6 && $b->readings[0]->powerKw === 1.22, 'Convert only watts');
check($a->totalKwh === 0.375 && $a->averageKw === 0.3462 && $a->peakKw === 0.9, 'Five-minute watt samples');
check($b->totalKwh === 1.3 && $b->averageKw === 1.2 && $b->peakKw === 1.22, 'Kilowatt samples');
check($a->readings[2]->timestamp->format('d.m. H:i') === '17.12. 00:00', 'Interpolate across midnight');
check($a->readings[12]->timestamp->format('d.m. H:i') === '17.12. 00:50', 'Hourly label');

$date = new DateTimeImmutable(date('Y') . '-12-16');
$filtered = new MockPortal($ok, new Response(200, [], $watts), new Response(200, [], $kilowatts));
$day = $filtered->client->getDailyPowerConsumption($date);
check(count($day) === 2 && $day[0]->date == $date, 'Filter both locations by date');
check(count($day[0]->readings) === 2 && $day[0]->totalKwh === 0.05 && $day[1]->totalKwh === 0.2, 'Filtered kWh');
check(DailyPowerParser::filterReadingsByDate($a->readings, $date->modify('-1 day')) === [], 'Outside time range');

// A full idle graph from the portal has 283 samples, with one label every hour.
$labels = array_fill(0, 283, '');
$start = $date->setTime(1, 50);
for ($i = 0; $i < 283; $i += 12) {
    $labels[$i] = $start->modify('+' . ($i * 5) . ' minutes')->format('d.m. H:i');
}
$zero = sprintf(
    '<canvas id="measurements-server_power_chart-power" data-labels="%s" data-data1="%s" data-data1label="Příkon (W)"></canvas>',
    htmlspecialchars(json_encode($labels, JSON_THROW_ON_ERROR)),
    json_encode(array_fill(0, 283, 0), JSON_THROW_ON_ERROR),
);
$idle = DailyPowerParser::parse($zero)['readings'];
check(count($idle) === 283 && $idle[282]->powerKw === 0.0, 'Keep a full idle graph');
check($idle[282]->timestamp->format('d.m. H:i') === '17.12. 01:20', 'Interpolate after the last hourly label');

$loginForm = '<form><input name="login"><input name="password"><button name="logon"></button></form>';
foreach ([new Response(200, [], $loginForm), new Response(503)] as $failure) {
    $invalid = new MockPortal($failure);
    expectException(AuthenticationException::class, fn() => $invalid->client->getEnergyConsumption());
}
$failed = new MockPortal($ok, new Response(503));
expectException(ScraperException::class, fn() => $failed->client->getEnergyConsumption());
$missing = new MockPortal($ok, new Response(200, [], '<html></html>'));
expectException(ScraperException::class, fn() => $missing->client->getDailyPowerConsumption());

echo "Consumption OK\n";
