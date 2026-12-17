<?php

declare(strict_types=1);

/**
 * Export daily power consumption data to CSV
 *
 * Usage:
 *   # Get current rolling 24h data (for intraday monitoring)
 *   php examples/export-daily-power.php
 *
 *   # Get yesterday's data (for end-of-day cron at 00:20-00:30)
 *   php examples/export-daily-power.php --yesterday
 *
 *   # Get specific date's data
 *   php examples/export-daily-power.php --date=2026-01-31
 *
 * Recommended cron setup:
 *   # End-of-day: Run at 00:25 to capture ~98% of previous day
 *   25 0 * * * php /path/to/export-daily-power.php --yesterday
 *
 *   # Intraday monitoring: Run every 4 hours
 *   0 0,4,8,12,16,20 * * * php /path/to/export-daily-power.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Sunfox\CasablancaIsScraper\CasablancaClient;
use Sunfox\CasablancaIsScraper\DTO\DailyPowerConsumption;
use Sunfox\CasablancaIsScraper\Exception\CasablancaException;

// Parse command line arguments
$options = getopt('', ['yesterday', 'date:']);
$filterDate = null;
$dateLabel = 'current';

if (isset($options['yesterday'])) {
    $filterDate = new DateTimeImmutable('yesterday');
    $dateLabel = $filterDate->format('Y-m-d');
} elseif (isset($options['date'])) {
    if (!is_string($options['date'])) {
        fwrite(STDERR, "Error: Specify --date once with a date value.\n");
        exit(1);
    }

    $filterDate = new DateTimeImmutable($options['date']);
    $dateLabel = $filterDate->format('Y-m-d');
}

// Load credentials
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
    fwrite(STDERR, "Error: Credentials not provided.\n");
    fwrite(STDERR, "Set CASABLANCA_EMAIL and CASABLANCA_PASSWORD environment variables\n");
    fwrite(STDERR, "or create a config.php file in the project root.\n");
    exit(1);
}

echo "Casablanca Daily Power Consumption Scraper\n";
echo "==========================================\n";
echo "Filter: " . ($filterDate ? $filterDate->format('Y-m-d') : 'none (rolling 24h)') . "\n\n";

try {
    $client = new CasablancaClient($email, $password);

    echo "Fetching daily power data for all distribution points...\n";
    $data = $client->getDailyPowerConsumption($filterDate);

    echo "Retrieved data for " . count($data) . " distribution point(s).\n\n";

    if (count($data) === 0) {
        echo "No data retrieved for the specified date. Exiting.\n";
        exit(1);
    }

    $outputDir = __DIR__ . '/../output';
    if (!is_dir($outputDir)) {
        mkdir($outputDir, 0755, true);
    }

    // Determine filename based on filter
    $fileDate = $filterDate ? $filterDate->format('Y-m-d') : date('Y-m-d_His');
    $summaryFile = $outputDir . '/daily_power_summary_' . $fileDate . '.csv';
    $detailFile = $outputDir . '/daily_power_readings_' . $fileDate . '.csv';

    echo "Exporting summary to: $summaryFile\n";
    exportSummary($data, $summaryFile);

    echo "Exporting detailed readings to: $detailFile\n";
    exportDetailedReadings($data, $detailFile);

    echo "\nSummary:\n";
    echo str_repeat('-', 80) . "\n";
    printf("%-35s %12s %12s %12s\n", 'Location', 'Total kWh', 'Avg kW', 'Peak kW');
    echo str_repeat('-', 80) . "\n";

    $totalKwh = 0.0;
    foreach ($data as $consumption) {
        printf(
            "%-35s %12.2f %12.2f %12.2f\n",
            $consumption->locationName,
            $consumption->totalKwh,
            $consumption->averageKw,
            $consumption->peakKw
        );
        $totalKwh += $consumption->totalKwh;
    }

    echo str_repeat('-', 80) . "\n";
    printf("%-35s %12.2f\n", 'TOTAL', $totalKwh);

    echo "\nDone.\n";
} catch (CasablancaException $e) {
    fwrite(STDERR, "Error: " . $e->getMessage() . "\n");
    exit(1);
}

/**
 * Export daily summary to CSV.
 *
 * @param array<DailyPowerConsumption> $data
 */
function exportSummary(array $data, string $filename): void
{
    $fp = fopen($filename, 'w');

    if ($fp === false) {
        throw new RuntimeException("Failed to open file for writing: $filename");
    }

    fputcsv($fp, ['date', 'location_code', 'location_name', 'total_kwh', 'average_kw', 'peak_kw', 'readings_count'], escape: '');

    foreach ($data as $consumption) {
        fputcsv($fp, [
            $consumption->date->format('Y-m-d'),
            $consumption->locationCode,
            $consumption->locationName,
            number_format($consumption->totalKwh, 4, '.', ''),
            number_format($consumption->averageKw, 4, '.', ''),
            number_format($consumption->peakKw, 4, '.', ''),
            count($consumption->readings),
        ], escape: '');
    }

    fclose($fp);
}

/**
 * Export detailed readings to CSV.
 *
 * @param array<DailyPowerConsumption> $data
 */
function exportDetailedReadings(array $data, string $filename): void
{
    $fp = fopen($filename, 'w');

    if ($fp === false) {
        throw new RuntimeException("Failed to open file for writing: $filename");
    }

    fputcsv($fp, ['timestamp', 'location_code', 'location_name', 'power_kw'], escape: '');

    foreach ($data as $consumption) {
        foreach ($consumption->readings as $reading) {
            fputcsv($fp, [
                $reading->timestamp->format('Y-m-d H:i:s'),
                $consumption->locationCode,
                $consumption->locationName,
                number_format($reading->powerKw, 4, '.', ''),
            ], escape: '');
        }
    }

    fclose($fp);
}
