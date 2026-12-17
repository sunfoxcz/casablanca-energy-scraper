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

## Example Scripts

See the `examples/` directory for usage examples:

```bash
# Export to CSV using environment variables
CASABLANCA_EMAIL=your@email.com CASABLANCA_PASSWORD=yourpass php examples/export-to-csv.php

# Or create a config.php file in the project root
php examples/export-to-csv.php
```

## Tests

Run `php tests/consumption.php` to check authentication, monthly summaries and
daily power readings offline. The fixtures use simplified portal HTML with
synthetic location names and measurements. No credentials are required.

## License

MIT License - see [LICENSE](LICENSE) file.
