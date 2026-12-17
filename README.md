# Casablanca Energy Scraper

Read monthly energy consumption and recent power readings from the Casablanca IS portal at `online.casablanca.cz`. Requires PHP 8.4 or newer with `dom` and `libxml`.

```bash
composer require sunfoxcz/casablanca-is-scraper
```

## Monthly energy consumption

```php
use Sunfox\CasablancaIsScraper\CasablancaClient;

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

The client throws `AuthenticationException` for rejected credentials, `RequestException` for failed portal requests, and `ScraperException` for malformed data. All three extend `Sunfox\CasablancaIsScraper\Exception\CasablancaException`. Invalid month and page arguments throw `InvalidArgumentException`.

## Upgrading

- Replace calls to `getDailyPowerConsumption()` with `getPowerSeries()`. Filter dates and calculate daily totals from the readings your application has stored.
- Pass `maxPages: null` when a caller that previously used `getEnergyConsumption()` needs the full summary history.

## Development

```bash
composer install
composer check
```

`composer check` runs DressCode with PER Coding Style, PHPStan at its highest level with strict rules, and the offline Nette Tester suite. Run them individually with `composer cs`, `composer phpstan`, and `composer tests`. Use `composer fix-cs` to apply style fixes.

The offline tests use local fixtures and run in CI on PHP 8.4, 8.5, and 8.6. The live smoke test checks the first summary page, one closed month's detail, and the power charts through one client.

To run it, export `CASABLANCA_EMAIL` and `CASABLANCA_PASSWORD` and run `composer tests-live`. You can also create a local, ignored `config.php` at the project root that returns an array with `login` and `password` keys. With both credential variables unset, run `CASABLANCA_TEST_CONFIG=1 composer tests-live` to use that file.

## License

[MIT license](LICENSE)
