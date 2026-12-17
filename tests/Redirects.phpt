<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Sunfox\CasablancaEnergyScraper\CasablancaClient;
use Sunfox\CasablancaEnergyScraper\Exception\RequestException;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

foreach ([
    'https://other.invalid/private',
    '//other.invalid/private',
    'http://online.casablanca.cz/insecure',
    'https://online.casablanca.cz:8443/private',
    'https://other.invalid@online.casablanca.cz/private',
    'https://online.casablanca.cz@other.invalid/private',
    'https://online.casablanca.cz.other.invalid/private',
    '',
] as $location) {
    $portal = new MockPortal(new Response(307, ['Location' => $location, 'Set-Cookie' => 'session=test; Path=/']));
    Assert::exception(fn() => $portal->client->getEnergyConsumption(), RequestException::class);
    Assert::count(1, $portal->requests);
}

$loop = new Response(302, ['Location' => '/loop']);
$portal = new MockPortal(...array_fill(0, 6, $loop));
Assert::exception(fn() => $portal->client->getEnergyConsumption(), RequestException::class);
Assert::count(6, $portal->requests);

$portal = new MockPortal(
    new Response(307, ['Location' => 'https://online.casablanca.cz/account/auth#fragment']),
    new Response(302, ['Location' => 'home', 'Set-Cookie' => 'session=old; Path=/account; Secure']),
    new Response(200, ['Set-Cookie' => 'session=current; Path=/; Secure']),
    new Response(301, ['Location' => '?detail=1', 'Set-Cookie' => 'session=new; Path=/; Secure']),
    new Response(200, [], fixture('detail')),
);
$client = new CasablancaClient('user+test@example.invalid', 'spaces & +%', $portal);
Assert::count(3, $client->getEnergyConsumptionDetail(2025, 3));
Assert::count(5, $portal->requests);
[$login, $replayed, $home, $detail, $moved] = $portal->requests;
Assert::same('POST', $replayed->getMethod());
Assert::same('https://online.casablanca.cz/account/auth', (string) $replayed->getUri());
Assert::same((string) $login->getBody(), (string) $replayed->getBody());
parse_str((string) $replayed->getBody(), $form);
Assert::same('user+test@example.invalid', $form['login']);
Assert::same('spaces & +%', $form['password']);
Assert::same('GET', $home->getMethod());
Assert::same('/account/home', $home->getRequestTarget());
Assert::same('session=old', $home->getHeaderLine('Cookie'));
Assert::same('session=current', $detail->getHeaderLine('Cookie'));
Assert::same('/serverhousing?detail=1', $moved->getRequestTarget());
Assert::same('XMLHttpRequest', $moved->getHeaderLine('X-Requested-With'));
Assert::same('session=new', $moved->getHeaderLine('Cookie'));
