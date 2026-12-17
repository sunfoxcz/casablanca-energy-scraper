<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Sunfox\CasablancaIsScraper\Exception\ScraperException;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

$ok = new Response(200);
$first = new Response(200, [], fixture('watts'));
$second = new Response(200, [], fixture('kilowatts'));
$portal = new MockPortal($ok, $second, $first);
$points = $portal->client->getDailyPowerConsumption();
Assert::same(['HC1-02-03-A', 'HC1-02-03-B'], array_column($points, 'locationCode'));
Assert::same([0.0, 1.22], array_map(static fn($point) => $point->readings[0]->powerKw, $points));
Assert::count(3, $portal->requests);
Assert::contains('&location_code=HC1-02-03-A', $portal->requests[2]->getRequestTarget());

$wrong = new MockPortal($ok, $first, $first);
Assert::exception(fn() => $wrong->client->getDailyPowerConsumption(), ScraperException::class);

$missingChart = str_replace('measurements-server_power_chart-power', 'other', fixture('kilowatts'));
$missing = new MockPortal($ok, $first, new Response(200, [], $missingChart));
Assert::exception(fn() => $missing->client->getDailyPowerConsumption(), ScraperException::class);
