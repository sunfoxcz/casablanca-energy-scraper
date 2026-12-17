<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientExceptionInterface;
use Sunfox\CasablancaEnergyScraper\CasablancaClient;
use Sunfox\CasablancaEnergyScraper\Exception\RequestException;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

$failure = new class ('failed with secret') extends RuntimeException implements ClientExceptionInterface {};
$http = new MockPortal($failure);
$client = new CasablancaClient('user@example.invalid', 'secret', $http);
$error = Assert::exception(fn() => $client->getEnergyConsumption(), RequestException::class);
assert($error instanceof RequestException);
Assert::notContains('secret', (string) $error);
Assert::null($error->getPrevious());

$portal = new MockPortal(new Response(200, [], '<p>login password logon</p>'), new Response(502, [], 'secret'));
$error = Assert::exception(fn() => $portal->client->getPowerSeries(), RequestException::class);
assert($error instanceof RequestException);
Assert::same(502, $error->getCode());
Assert::notContains('secret', (string) $error);
Assert::count(2, $portal->requests);
