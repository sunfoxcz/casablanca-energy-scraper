<?php

declare(strict_types=1);

/**
 * Example: Export energy consumption data to CSV
 *
 * Usage:
 *   CASABLANCA_EMAIL=your@email.com CASABLANCA_PASSWORD=yourpass php examples/export-to-csv.php
 *
 * Or create a config.php file in the project root with:
 *   return ['login' => 'your@email.com', 'password' => 'yourpass'];
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Sunfox\CasablancaIsScraper\CasablancaClient;
use Sunfox\CasablancaIsScraper\DTO\EnergyConsumption;
use Sunfox\CasablancaIsScraper\Exception\CasablancaException;

$email = getenv('CASABLANCA_EMAIL') ?: null;
$password = getenv('CASABLANCA_PASSWORD') ?: null;

if ($email === null || $password === null) {
    $configFile = __DIR__ . '/../config.php';
    if (file_exists($configFile)) {
        $config = require $configFile;
        if (is_array($config)) {
            $email = $config['login'] ?? null;
            $password = $config['password'] ?? null;
        }
    }
}

if (!is_string($email) || !is_string($password)) {
    echo "Error: Credentials not provided.\n";
    echo "Set CASABLANCA_EMAIL and CASABLANCA_PASSWORD environment variables\n";
    echo "or create a config.php file in the project root.\n";
    exit(1);
}

echo "Casablanca Energy Consumption Scraper\n";
echo "=====================================\n\n";

try {
    $client = new CasablancaClient($email, $password);

    echo "Fetching energy consumption data...\n";
    $data = $client->getEnergyConsumption();

    echo "Retrieved " . count($data) . " records.\n\n";

    if (count($data) === 0) {
        echo "No data retrieved. Exiting.\n";
        exit(1);
    }

    $outputDir = __DIR__ . '/../output';
    if (!is_dir($outputDir)) {
        mkdir($outputDir, 0755, true);
    }

    $outputFile = $outputDir . '/energy_consumption_' . date('Y-m-d_His') . '.csv';

    echo "Exporting to CSV: $outputFile\n";
    exportToCsv($data, $outputFile);

    echo "Export successful!\n";
    echo "\nDone.\n";
} catch (CasablancaException $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}

/**
 * Export data to CSV file.
 *
 * @param array<EnergyConsumption> $data
 */
function exportToCsv(array $data, string $filename): void
{
    $fp = fopen($filename, 'w');

    if ($fp === false) {
        throw new RuntimeException("Failed to open file for writing: $filename");
    }

    fputcsv($fp, ['month', 'total_consumption_kwh', 'over_limit_kwh'], escape: '');

    foreach ($data as $item) {
        fputcsv($fp, [
            sprintf('%02d/%04d', $item->month, $item->year),
            number_format($item->totalConsumptionKwh, 2, '.', ''),
            number_format($item->overLimitKwh, 2, '.', ''),
        ], escape: '');
    }

    fclose($fp);
}
