<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Sunfox\CasablancaIsScraper\Exception\AuthenticationException;
use Sunfox\CasablancaIsScraper\Exception\RequestException;
use Tester\Assert;

require_once __DIR__ . '/bootstrap.php';

$login = new Response(303, ['Location' => '/', 'Set-Cookie' => 'session=test; Path=/; Secure']);
$ok = new Response(200, [], 'OK');
$summary = fixture('summary');
$portal = new MockPortal(
    $login,
    $ok,
    new Response(200, [], $summary),
    new Response(200, [], str_replace('2025', '2026', $summary)),
    new Response(200, [], $summary),
    new Response(200, [], '<table><tr><td>Bez dat</td></tr></table>'),
    new Response(200, [], str_replace('2025', '2024', $summary)),
);

$months = $portal->client->getEnergyConsumption();
Assert::same([2026, 2026, 2025, 2025, 2024, 2024], array_column($months, 'year'));
Assert::same([12, 8, 12, 8, 12, 8], array_column($months, 'month'));
Assert::same(1234.56, $months[0]->totalConsumptionKwh);
Assert::same(0.0, $months[0]->overLimitKwh);
Assert::same(987.65, $months[1]->totalConsumptionKwh);
Assert::same(12.34, $months[1]->overLimitKwh);

Assert::count(7, $portal->requests);
Assert::same('POST', $portal->requests[0]->getMethod());
Assert::same('/login', $portal->requests[0]->getRequestTarget());
for ($page = 1; $page <= 5; $page++) {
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
