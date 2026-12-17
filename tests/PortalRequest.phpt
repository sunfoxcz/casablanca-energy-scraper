<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Sunfox\CasablancaIsScraper\CasablancaClient;
use Sunfox\CasablancaIsScraper\Exception\RequestException;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

$failure = new ConnectException('failed with secret', new Request('POST', '/login', [], 'password=secret'));
$http = new Client(['handler' => new MockHandler([$failure])]);
$client = new CasablancaClient('user@example.invalid', 'secret', $http);
$error = Assert::exception(fn() => $client->getEnergyConsumption(), RequestException::class);
assert($error instanceof RequestException);
Assert::notContains('secret', (string) $error);
Assert::null($error->getPrevious());

$portal = new MockPortal(new Response(200, [], '<p>login password logon</p>'), new Response(502, [], 'secret'));
$error = Assert::exception(fn() => $portal->client->getDailyPowerConsumption(), RequestException::class);
assert($error instanceof RequestException);
Assert::same(502, $error->getCode());
Assert::notContains('secret', (string) $error);
Assert::count(2, $portal->requests);
