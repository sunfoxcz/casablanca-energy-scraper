# Casablanca Energy Scraper

Read monthly energy consumption and recent power readings from the Casablanca IS portal at `online.casablanca.cz`. Requires PHP 8.4 or newer with `dom` and `libxml`.

```bash
composer require sunfoxcz/casablanca-energy-scraper
```

## Command line

Run `vendor/bin/casablanca-energy-scraper` for help or add `--help` to any command. In a source checkout, use `bin/casablanca-energy-scraper` after `composer install`.

For data commands, export `CASABLANCA_EMAIL` and `CASABLANCA_PASSWORD` or put them in a private `.env` file in the directory where you run the command. Exported values take precedence. Help and version information work offline.

```bash
vendor/bin/casablanca-energy-scraper summary
vendor/bin/casablanca-energy-scraper summary --pages 2
vendor/bin/casablanca-energy-scraper detail 2026-11
vendor/bin/casablanca-energy-scraper power --limit 6
```

`summary` reads one page by default. Use `summary --all` for every page. `power` shows the latest three samples per distribution point by default. Use `power --all` for every sample in the current graph. The UTC offset distinguishes repeated local times when daylight saving ends. Missing samples appear as `missing`.

The CLI uses plain text in pipes and supports `--no-color`. It exits with code 0 on success, 1 on a runtime failure, and 2 for invalid arguments.

## Monthly energy consumption

```php
use Sunfox\CasablancaEnergyScraper\CasablancaClient;

$client = new CasablancaClient($email, $password);

foreach ($client->getEnergyConsumption() as $summary) {
    printf(
        "%02d/%04d: %.2f kWh (over limit: %.2f kWh)\n",
        $summary->month,
        $summary->year,
        $summary->totalConsumptionKwh,
        $summary->overLimitKwh,
    );
}
```

`getEnergyConsumption()` reads the first summary page by default. Pass a positive page limit for more history or `maxPages: null` to follow all available pages. Results are ordered newest first, with one summary per month.

```php
$points = $client->getEnergyConsumptionDetail(year: 2026, month: 11);
```

Each detail request returns all distribution points for the selected month. Their `locationCode` matches the chart code when the portal uses a standard rack label and is `null` for other labels. The portal rounds displayed amounts to two decimal places, so the detail values can sum to a slightly different total.

## Power readings

```php
foreach ($client->getPowerSeries() as $point) {
    foreach ($point->readings as $reading) {
        printf(
            "%s %s %s\n",
            $point->locationCode,
            $reading->timestamp->format(DATE_ATOM),
            $reading->powerKw === null ? 'missing' : $reading->powerKw . ' kW',
        );
    }
}
```

`getPowerSeries()` returns a rolling window of five-minute readings for each distribution point, with timestamps in `Europe/Prague`. A missing measurement keeps its original timestamp and has `powerKw === null`. A measured zero has `powerKw === 0.0`. Coverage before the first timestamp and after the last is unknown. Poll periodically and store readings by location code and timestamp instant to build the history your application needs for day-end and energy calculations.

Reuse a client across summary, detail, and power calls to share its authenticated session. If authentication expires during a data request, the client signs in again and retries that request once.

## Sample PHP results

These result arrays use a fictional distribution point and made-up values. The power series is shortened to three readings.

```php
use Sunfox\CasablancaEnergyScraper\DTO\{EnergyConsumption, LocationEnergyConsumption, PowerReading, PowerSeries};

// getEnergyConsumption()
$summaries = [
    new EnergyConsumption(year: 2026, month: 11, totalConsumptionKwh: 91.25, overLimitKwh: 2.5),
];

// getEnergyConsumptionDetail(year: 2026, month: 11)
$detail = [
    new LocationEnergyConsumption(
        year: 2026,
        month: 11,
        locationName: 'DEMO, řada 1, stojan 2, sekce A',
        locationCode: 'DEMO-01-02-A',
        totalConsumptionKwh: 91.25,
        overLimitKwh: 2.5,
    ),
];

// getPowerSeries()
$prague = new DateTimeZone('Europe/Prague');
$series = [
    new PowerSeries(
        locationCode: 'DEMO-01-02-A',
        locationName: 'DEMO, řada 1, stojan 2, sekce A',
        readings: [
            new PowerReading(timestamp: new DateTimeImmutable('2026-12-01 09:00', $prague), powerKw: 0.42),
            new PowerReading(timestamp: new DateTimeImmutable('2026-12-01 09:05', $prague), powerKw: 0.0),
            new PowerReading(timestamp: new DateTimeImmutable('2026-12-01 09:10', $prague), powerKw: null),
        ],
    ),
];
```

## HTTP client

`CasablancaClient` uses Guzzle by default. Pass a `Psr\Http\Client\ClientInterface` as the optional third constructor argument `$httpClient` to use your own PSR-18 client. Configure it to return 3xx responses directly. The scraper follows portal redirects and stores cookies from each response.

The client throws `AuthenticationException` for rejected credentials, `RequestException` for failed portal requests, and `ScraperException` for malformed data. All three extend `Sunfox\CasablancaEnergyScraper\Exception\CasablancaException`. Invalid month and page arguments throw `InvalidArgumentException`.

## Development

```bash
composer install
composer check
```

`composer check` runs DressCode with PER Coding Style, PHPStan at its highest level with strict rules, and the offline Nette Tester suite. Run them individually with `composer cs`, `composer phpstan`, and `composer tests`. Use `composer fix-cs` to apply style fixes.

The offline tests use local fixtures and run in CI on PHP 8.4, 8.5, and 8.6. The live smoke test checks the first summary page, one closed month's detail, and the power charts through one client.

Run `composer tests-live` with `CASABLANCA_EMAIL` and `CASABLANCA_PASSWORD` set. Export them in your shell or copy `.env.dist` to an ignored `.env` file at the project root and fill in both values. Exported values take precedence. In `.env`, use single quotes to preserve spaces, `#`, and literal `$` characters.

## License

[MIT license](LICENSE)
