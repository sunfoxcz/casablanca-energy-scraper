<?php

declare(strict_types=1);

use Sunfox\CasablancaIsScraper\CasablancaClient;
use Symfony\Component\Dotenv\Dotenv;
use Tester\Assert;
use Tester\Environment;

require_once __DIR__ . '/../vendor/autoload.php';

Environment::setup();

$email = getenv('CASABLANCA_EMAIL');
$password = getenv('CASABLANCA_PASSWORD');
$envFile = __DIR__ . '/../.env';
if (($email === false || $password === false) && file_exists($envFile)) {
    try {
        new Dotenv()->load($envFile);
    } catch (Throwable) {
        throw new RuntimeException('Could not load .env for the live test. Check its syntax and permissions.');
    }

    $email = $email === false ? ($_ENV['CASABLANCA_EMAIL'] ?? false) : $email;
    $password = $password === false ? ($_ENV['CASABLANCA_PASSWORD'] ?? false) : $password;
}

if (!is_string($email) || $email === '' || !is_string($password) || $password === '') {
    throw new RuntimeException('Set CASABLANCA_EMAIL and CASABLANCA_PASSWORD in the environment or root .env file.');
}

$operation = 'monthly summaries';
try {
    $client = new CasablancaClient($email, $password);
    $summaries = $client->getEnergyConsumption();
    $currentMonth = (int) new DateTimeImmutable('now', new DateTimeZone('Europe/Prague'))->format('Ym');
    $closed = null;
    foreach ($summaries as $summary) {
        if ($summary->year * 100 + $summary->month < $currentMonth) {
            $closed = $summary;
            break;
        }
    }

    if ($closed === null) {
        $operation = 'a closed month on the first summary page';
        throw new RuntimeException();
    }

    $operation = 'monthly detail';
    $detail = $client->getEnergyConsumptionDetail($closed->year, $closed->month);

    $operation = 'power charts';
    $series = $client->getPowerSeries();
} catch (Throwable $failure) {
    throw new RuntimeException(sprintf('Live portal test failed while checking %s (%s).', $operation, $failure::class));
}

foreach ($summaries as $summary) {
    Assert::true(
        is_finite($summary->totalConsumptionKwh) && is_finite($summary->overLimitKwh),
        'Monthly summary values are finite',
    );
}

Assert::true($detail !== [], 'Monthly detail contains distribution points');
foreach ($detail as $point) {
    Assert::true($point->year === $closed->year && $point->month === $closed->month, 'Detail matches selected month');
    Assert::true($point->locationName !== '', 'Distribution point has a name');
    Assert::true(
        is_finite($point->totalConsumptionKwh) && is_finite($point->overLimitKwh),
        'Monthly detail values are finite',
    );
}

Assert::true($series !== [], 'Power charts contain distribution points');
$codes = array_column($series, 'locationCode');
Assert::true(count($codes) === count(array_unique($codes)), 'Power chart codes are unique');
$sampleCount = 0;
foreach ($series as $point) {
    Assert::true($point->locationCode !== '' && $point->locationName !== '', 'Power chart has a code and a name');
    $sampleCount += count($point->readings);

    $hasMeasurement = false;
    $previousTimestamp = null;
    foreach ($point->readings as $reading) {
        $timestamp = $reading->timestamp->getTimestamp();
        Assert::true(
            $previousTimestamp === null || $timestamp - $previousTimestamp === 300,
            'Readings are five minutes apart',
        );
        if ($reading->powerKw !== null) {
            Assert::true(is_finite($reading->powerKw), 'Measurement is finite');
            $hasMeasurement = true;
        }

        $previousTimestamp = $timestamp;
    }

    Assert::true($hasMeasurement, 'Power chart has at least one measurement');
}

printf(
    "Checked %d monthly summaries, %d monthly detail rows and %d power charts with %d samples.\n",
    count($summaries),
    count($detail),
    count($series),
    $sampleCount,
);
