<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use GuzzleHttp\Psr7\Response;
use Nette\CommandLine\ColorDepth;
use Nette\CommandLine\Console;
use Sunfox\CasablancaEnergyScraper\Console\Application;
use Tester\Assert;

require __DIR__ . '/bootstrap.php';

/**
 * @param list<string> $arguments
 * @return array{int, string, string}
 */
function runCli(MockPortal $portal, array $arguments, ColorDepth $depth = ColorDepth::None): array
{
    $out = fopen('php://memory', 'w+');
    $err = fopen('php://memory', 'w+');
    if ($out === false || $err === false) {
        throw new RuntimeException('Cannot capture CLI output.');
    }

    $app = new Application(new Console($out, $depth), new Console($err, $depth), $portal->client);
    $status = $app->run($arguments);
    return [$status, (string) stream_get_contents($out, offset: 0), (string) stream_get_contents($err, offset: 0)];
}

$offline = new MockPortal();
[$status, $help, $error] = runCli($offline, []);
Assert::same(0, $status);
Assert::same('', $error);
Assert::same($help, runCli($offline, ['--help'])[1]);
Assert::contains('Casablanca Energy Scraper', $help);
Assert::contains('casablanca-energy-scraper summary --pages 2', $help);
Assert::contains('summary', $help);
Assert::contains('detail', $help);
Assert::contains('power', $help);
Assert::contains('CASABLANCA_EMAIL', $help);
Assert::notContains("\e[", $help);
Assert::contains("\e[", runCli($offline, ['--help'], ColorDepth::Ansi16)[1]);
Assert::same($help, runCli($offline, ['--no-color', '-h'], ColorDepth::Ansi16)[1]);
Assert::contains('--limit', runCli($offline, ['power', '--help'])[1]);
Assert::contains('YYYY-MM', runCli($offline, ['detail', '--help'])[1]);

[$status, $version, $error] = runCli($offline, ['--version']);
Assert::same(0, $status);
Assert::same('', $error);
Assert::same(
    'Casablanca Energy Scraper ' . InstalledVersions::getPrettyVersion('sunfoxcz/casablanca-energy-scraper'),
    trim($version),
);

foreach ([
    ['unknown'],
    ['summary', '--pages', '0'],
    ['summary', '--pages', '1', '--all'],
    ['detail'],
    ['detail', '2025-13'],
    ['detail', '2025-1'],
    ['power', '--limit', 'bad'],
    ['power', '--limit', '3', '--all'],
] as $arguments) {
    [$status, $text, $error] = runCli($offline, $arguments);
    Assert::same(2, $status);
    Assert::same('', $text);
    Assert::contains('Usage:', $error);
}
Assert::same([], $offline->requests);

$ok = new Response(200);
$summary = fixture('summary');
$next = '<div class="fcenter"><a href="/serverhousing/?mereni_energie=&amp;sub=stats&amp;page=2">2</a></div>';
$first = new Response(200, [], $summary . $next);
$second = new Response(200, [], str_replace('2025', '2024', $summary));
[$status, $text, $error] = runCli(new MockPortal($ok, $first), ['summary']);
Assert::same(0, $status);
Assert::same('', $error);
Assert::contains('2025-12', $text);
Assert::contains('1234.56', $text);
Assert::contains('12.34', $text);
foreach ([['summary', '--pages', '2'], ['summary', '--all']] as $arguments) {
    [$status, $text] = runCli(new MockPortal($ok, $first, $second), $arguments);
    Assert::same(0, $status);
    Assert::contains('2024-12', $text);
}

$detail = new MockPortal($ok, new Response(200, [], fixture('detail')));
[$status, $text] = runCli($detail, ['detail', '2025-03']);
Assert::same(0, $status);
Assert::contains('2025-03', $text);
Assert::contains('HC1-02-03-A', $text);
Assert::contains('Jiné místo', $text);
Assert::contains('2345.01', $text);

$watts = new Response(200, [], str_replace('300,900]', 'null,0]', fixture('watts')));
$kilowatts = new Response(200, [], fixture('kilowatts'));
foreach ([[['power'], 6], [['power', '--limit=2'], 4], [['power', '--all'], 26]] as [$arguments, $expected]) {
    [$status, $text] = runCli(new MockPortal($ok, $watts, $kilowatts), $arguments);
    Assert::same(0, $status);
    Assert::contains('Europe/Prague', $text);
    Assert::contains('HC1-02-03-B', $text);
    Assert::same($expected, substr_count($text, '+01:00'));
    Assert::match('~00:45 \+01:00 +missing\R.+00:50 \+01:00 +0$~m', $text);
}

$failure = new MockPortal(new Response(401, [], 'private-login-information'));
[$status, $text, $error] = runCli($failure, ['summary']);
Assert::same(1, $status);
Assert::same('', $text);
Assert::contains('Error', $error);
Assert::notContains('private-login-information', $error);
Assert::notContains('Stack trace', $error);
