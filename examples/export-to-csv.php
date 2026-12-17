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

use Sunfox\CasablancaIsScraper\DTO\EnergyConsumption;
use Sunfox\CasablancaIsScraper\Exception\CasablancaException;

require_once __DIR__ . '/bootstrap.php';

echo "Casablanca Energy Consumption Scraper\n";
echo "=====================================\n\n";

try {
    $client = createCasablancaClient();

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
