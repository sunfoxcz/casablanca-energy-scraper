<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Sunfox\CasablancaEnergyScraper\Exception\RequestException;
use Sunfox\CasablancaEnergyScraper\Exception\ScraperException;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

function summaryPage(int $year, int ...$links): Response
{
    $html = str_replace('2025', (string) $year, fixture('summary'));
    $html .= '<div class="nav fcenter"><a href="/serverhousing/?mereni_energie&sub=graphs&page=9">Other</a>';
    foreach ($links as $page) {
        $path = '/serverhousing/?mereni_energie&amp;sub=stats&amp;page=' . $page;
        $html .= '<a href="' . $path . '">' . $page . '</a>';
    }

    return new Response(200, [], $html . '</div>');
}

$login = new Response(200);
$first = summaryPage(2026, 2, 6);
$second = summaryPage(2025, 1, 1, 3, 6);
$portal = new MockPortal($login, $first);
foreach ([0, -1] as $limit) {
    Assert::exception(fn() => $portal->client->getEnergyConsumption($limit), InvalidArgumentException::class);
}
Assert::same([], $portal->requests);
Assert::count(2, $portal->client->getEnergyConsumption());
Assert::count(2, $portal->requests);

$limited = new MockPortal($login, $first, $second);
Assert::count(4, $limited->client->getEnergyConsumption(maxPages: 2));
Assert::count(3, $limited->requests);

$all = new MockPortal(
    $login,
    $first,
    $second,
    summaryPage(2024, 1, 2, 4, 6),
    summaryPage(2023, 1, 3, 5, 6),
    summaryPage(2022, 1, 4, 6, 6),
    summaryPage(2021, 1, 5),
);
$months = $all->client->getEnergyConsumption(maxPages: null);
Assert::count(12, $months);
Assert::same(2021, $months[11]->year);
Assert::count(7, $all->requests);
Assert::same('/serverhousing/?mereni_energie&sub=stats&page=6', $all->requests[6]->getRequestTarget());

$repeat = new MockPortal($login, $first, $second, $first);
Assert::exception(fn() => $repeat->client->getEnergyConsumption(null), ScraperException::class);
Assert::count(4, $repeat->requests);

$failed = new MockPortal($login, $first, new Response(503));
Assert::exception(fn() => $failed->client->getEnergyConsumption(null), RequestException::class);
$broken = new MockPortal($login, $first, new Response(200, [], '<html>Unavailable</html>'));
Assert::exception(fn() => $broken->client->getEnergyConsumption(null), ScraperException::class);

$single = new MockPortal($login, summaryPage(2026));
Assert::count(2, $single->client->getEnergyConsumption(null));
Assert::count(2, $single->requests);

$invalidLink = new MockPortal($login, summaryPage(2026, 0));
Assert::exception(fn() => $invalidLink->client->getEnergyConsumption(null), ScraperException::class);

$renewed = new MockPortal($login, $first, new Response(401), $login, $second);
Assert::count(4, $renewed->client->getEnergyConsumption(2));
Assert::count(5, $renewed->requests);
Assert::same($renewed->requests[2]->getRequestTarget(), $renewed->requests[4]->getRequestTarget());
