<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Sunfox\CasablancaEnergyScraper\Exception\AuthenticationException;
use Sunfox\CasablancaEnergyScraper\Exception\RequestException;
use Tester\Assert;

require_once __DIR__ . '/bootstrap.php';

$login = new Response(303, ['Location' => '/', 'Set-Cookie' => 'session=test; Path=/; Secure']);
$ok = new Response(200, [], 'OK');
$summary = fixture('summary');
$next = '<div class="fcenter"><a href="/serverhousing/?mereni_energie=&amp;sub=stats&amp;page=2">2</a></div>';
$overlap = str_replace(['12/2025', '08/2025'], ['12/2026', '08/2025'], $summary);
$portal = new MockPortal(
    $login,
    $ok,
    new Response(200, [], $overlap . $next),
    new Response(200, [], $summary),
);

$months = $portal->client->getEnergyConsumption(maxPages: null);
Assert::same([2026, 2025, 2025], array_column($months, 'year'));
Assert::same([12, 12, 8], array_column($months, 'month'));
Assert::same(1234.56, $months[0]->totalConsumptionKwh);
Assert::same(0.0, $months[0]->overLimitKwh);
Assert::same(987.65, $months[2]->totalConsumptionKwh);
Assert::same(12.34, $months[2]->overLimitKwh);

Assert::count(4, $portal->requests);
Assert::same('POST', $portal->requests[0]->getMethod());
Assert::same('/login', $portal->requests[0]->getRequestTarget());
for ($page = 1; $page <= 2; $page++) {
    $request = $portal->requests[$page + 1];
    Assert::same("/serverhousing/?mereni_energie&sub=stats&page=$page", $request->getRequestTarget());
    Assert::same('session=test', $request->getHeaderLine('Cookie'));
}

$loginForm = '<form><input name="login"><input name="password"><button name="logon"></button></form>';
foreach ([new Response(200, [], $loginForm), new Response(401), new Response(403)] as $failure) {
    $invalid = new MockPortal($failure);
    Assert::exception(fn() => $invalid->client->getEnergyConsumption(), AuthenticationException::class);
}
$unavailable = new MockPortal(new Response(503));
Assert::exception(fn() => $unavailable->client->getEnergyConsumption(), RequestException::class);
$failed = new MockPortal($ok, new Response(503));
Assert::exception(fn() => $failed->client->getEnergyConsumption(), RequestException::class);
