<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Sunfox\CasablancaIsScraper\Exception\AuthenticationException;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

$expired = new Response(200, [], '<form><input name="login"><input name="password"></form>');
$login = new Response(200, ['Set-Cookie' => 'session=first; Path=/; Secure']);
$refresh = new Response(200, ['Set-Cookie' => 'session=second; Path=/; Secure']);
$detail = new Response(200, [], fixture('detail'));
$portal = new MockPortal($login, $expired, $refresh, $detail, $detail);

Assert::count(3, $portal->client->getEnergyConsumptionDetail(2025, 3));
Assert::count(3, $portal->client->getEnergyConsumptionDetail(2025, 3));
Assert::count(5, $portal->requests);
Assert::same('session=first', $portal->requests[1]->getHeaderLine('Cookie'));
Assert::same('/login', $portal->requests[2]->getRequestTarget());
Assert::same('POST', $portal->requests[2]->getMethod());
Assert::same($portal->requests[1]->getRequestTarget(), $portal->requests[3]->getRequestTarget());
Assert::same('XMLHttpRequest', $portal->requests[3]->getHeaderLine('X-Requested-With'));
Assert::same('session=second', $portal->requests[3]->getHeaderLine('Cookie'));
Assert::same('session=second', $portal->requests[4]->getHeaderLine('Cookie'));

$failed = new MockPortal($login, $expired, $refresh, $expired, $login, $detail);
Assert::exception(fn() => $failed->client->getEnergyConsumption(), AuthenticationException::class);
Assert::count(4, $failed->requests);
Assert::count(3, $failed->client->getEnergyConsumptionDetail(2025, 3));
Assert::same('POST', $failed->requests[4]->getMethod());

$partial = new MockPortal($login, new Response(200, [], fixture('watts')), $expired, $expired);
Assert::exception(fn() => $partial->client->getDailyPowerConsumption(), AuthenticationException::class);
Assert::count(4, $partial->requests);

$unauthorized = new MockPortal($login, new Response(401), $refresh, $detail);
Assert::count(3, $unauthorized->client->getEnergyConsumptionDetail(2025, 3));
Assert::count(4, $unauthorized->requests);
