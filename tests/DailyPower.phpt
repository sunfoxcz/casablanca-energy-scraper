<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Sunfox\CasablancaIsScraper\Exception\ScraperException;
use Sunfox\CasablancaIsScraper\Parser\DailyPowerParser;
use Tester\Assert;

require_once __DIR__ . '/bootstrap.php';

date_default_timezone_set('Europe/Prague');

// Keep the same authenticated session when switching from summaries to charts.
$login = new Response(303, ['Location' => '/', 'Set-Cookie' => 'session=test; Path=/; Secure']);
$ok = new Response(200, [], 'OK');
$watts = fixture('watts');
$kilowatts = fixture('kilowatts');
$portal = new MockPortal(
    $login,
    $ok,
    ...array_merge(
        array_fill(0, 5, new Response(200, [], fixture('summary'))),
        [new Response(200, [], $watts), new Response(200, [], $kilowatts)],
    ),
);
$portal->client->getEnergyConsumption();

$points = $portal->client->getDailyPowerConsumption();
Assert::count(9, $portal->requests);
$graphs = '/serverhousing/?mereni_energie&sub=graphs';
Assert::same($graphs, $portal->requests[7]->getRequestTarget());
Assert::same("$graphs&location_code=HC1-02-03-B", $portal->requests[8]->getRequestTarget());
Assert::same('session=test', $portal->requests[8]->getHeaderLine('Cookie'));

Assert::same(['HC1-02-03-A', 'HC1-02-03-B'], array_column($points, 'locationCode'));
[$a, $b] = $points;
Assert::same('HC1, řada 2, stojan 3, sekce A', $a->locationName);
Assert::count(13, $a->readings);
Assert::same(0.0, $a->readings[0]->powerKw);
Assert::same(0.6, $a->readings[1]->powerKw);
Assert::same(1.22, $b->readings[0]->powerKw);
Assert::same(0.375, $a->totalKwh);
Assert::same(0.3462, $a->averageKw);
Assert::same(0.9, $a->peakKw);
Assert::same(1.3, $b->totalKwh);
Assert::same(1.2, $b->averageKw);
Assert::same(1.22, $b->peakKw);
Assert::same('17.12. 00:00', $a->readings[2]->timestamp->format('d.m. H:i'));
Assert::same('17.12. 00:50', $a->readings[12]->timestamp->format('d.m. H:i'));

$date = $a->readings[0]->timestamp->setTime(0, 0);
$filtered = new MockPortal($ok, new Response(200, [], $watts), new Response(200, [], $kilowatts));
$day = $filtered->client->getDailyPowerConsumption($date);
Assert::count(2, $day);
Assert::equal($date, $day[0]->date);
Assert::count(2, $day[0]->readings);
Assert::same(0.05, $day[0]->totalKwh);
Assert::same(0.2, $day[1]->totalKwh);
Assert::same([], DailyPowerParser::filterReadingsByDate($a->readings, $date->modify('-1 day')));

// A full idle graph from the portal has 283 samples, with one label every hour.
$labels = array_fill(0, 283, '');
$start = $date->setTime(1, 50);
for ($i = 0; $i < 283; $i += 12) {
    $labels[$i] = $start->modify('+' . ($i * 5) . ' minutes')->format('d.m. H:i');
}
$zero = sprintf(
    '<canvas id="measurements-server_power_chart-power" data-labels="%s" '
        . 'data-data1="%s" data-data1label="Příkon (W)"></canvas>',
    htmlspecialchars(json_encode($labels, JSON_THROW_ON_ERROR)),
    json_encode(array_fill(0, 283, 0), JSON_THROW_ON_ERROR),
);
$idle = DailyPowerParser::parse($zero)['readings'];
Assert::count(283, $idle);
Assert::same(0.0, $idle[282]->powerKw);
Assert::same('17.12. 01:20', $idle[282]->timestamp->format('d.m. H:i'));

$missing = new MockPortal($ok, new Response(200, [], '<html></html>'));
Assert::exception(fn() => $missing->client->getDailyPowerConsumption(), ScraperException::class);
