<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\Response;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

$login = new Response(303, [
    'Location' => '/account',
    'Set-Cookie' => ['session=a%2Bb; Path=/; Secure', 'scoped=only; Path=/serverhousing; Secure'],
]);
$redirect = new Response(200, ['Set-Cookie' => 'locale=cs; Path=/']);
$summary = new Response(200, [], fixture('summary'));
$portal = new MockPortal($login, $redirect, $summary);
$portal->client->getEnergyConsumption();
Assert::count(3, $portal->requests);

[$post, $account, $stats] = $portal->requests;
Assert::same('POST', $post->getMethod());
Assert::same('https://online.casablanca.cz/login', (string) $post->getUri());
Assert::same('application/x-www-form-urlencoded', $post->getHeaderLine('Content-Type'));
parse_str((string) $post->getBody(), $form);
Assert::same(['login' => 'test@example.invalid', 'password' => 'test', 'logon' => '1', 'url' => '/login'], $form);
Assert::same('GET', $account->getMethod());
Assert::same('/account', $account->getRequestTarget());
Assert::same('', (string) $account->getBody());
Assert::false($account->hasHeader('Content-Type'));
Assert::same('session=a%2Bb', $account->getHeaderLine('Cookie'));
Assert::contains('session=a%2Bb', $stats->getHeaderLine('Cookie'));
Assert::contains('locale=cs', $stats->getHeaderLine('Cookie'));
Assert::contains('scoped=only', $stats->getHeaderLine('Cookie'));

$other = new MockPortal(new Response(200), $summary);
$other->client->getEnergyConsumption();
Assert::false($other->requests[0]->hasHeader('Cookie'));
Assert::false($other->requests[1]->hasHeader('Cookie'));
