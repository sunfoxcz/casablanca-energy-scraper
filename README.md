# Casablanca Energy Scraper

PHP library for scraping energy consumption data from the Casablanca IS portal (online.casablanca.cz).

## Requirements

- PHP 8.4+
- ext-dom
- ext-libxml

## Installation

```bash
composer require sunfoxcz/casablanca-is-scraper
```

## Usage

```php
use Sunfox\CasablancaIsScraper\CasablancaClient;

$client = new CasablancaClient('your@email.com', 'your-password');
$data = $client->getEnergyConsumption();

foreach ($data as $consumption) {
    echo sprintf(
        "%02d/%04d: %.2f kWh (over limit: %.2f kWh)\n",
        $consumption->month,
        $consumption->year,
        $consumption->totalConsumptionKwh,
        $consumption->overLimitKwh
    );
}
```

## Monthly detail

Use the same client for all requested months to reuse the login. One detail
request returns all distribution points for that month. The portal lists
separate detail links, so `getEnergyConsumption()` only loads the summaries.

```php
foreach ($client->getEnergyConsumptionDetail(year: 2026, month: 11) as $point) {
    printf(
        "%s: %.2f kWh (over limit: %.2f kWh)\n",
        $point->locationCode ?? $point->locationName,
        $point->totalConsumptionKwh,
        $point->overLimitKwh,
    );
}
```

The monthly table provides location names. The parser derives chart codes
such as `HC1-02-03-A` for standard rack labels and keeps `locationCode` null
for other labels. Zero readings are included. The portal displays values to
two decimal places, so the sum of individual readings can differ slightly
from the monthly summary.

Invalid periods throw
`InvalidArgumentException`. An unexpected month, empty detail or malformed
reading throws `ScraperException`.

## Example Scripts

See the `examples/` directory for usage examples:

```bash
# Export to CSV using environment variables
CASABLANCA_EMAIL=your@email.com CASABLANCA_PASSWORD=yourpass php examples/export-to-csv.php

# Or create a config.php file in the project root
php examples/export-to-csv.php
```

## Tests

Run both offline tests from the project root. The fixtures use simplified
portal HTML with synthetic location names and measurements. No credentials
are required.

```bash
php tests/consumption.php
php tests/monthly-detail.php
```

## License

MIT License - see [LICENSE](LICENSE) file.
