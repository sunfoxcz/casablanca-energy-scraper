<?php

declare(strict_types=1);

use Sunfox\CasablancaIsScraper\Exception\CasablancaException;

require_once __DIR__ . '/bootstrap.php';

try {
    $series = createCasablancaClient()->getPowerSeries();
} catch (CasablancaException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

$outputDir = __DIR__ . '/../output';
if (!is_dir($outputDir)) {
    mkdir($outputDir, 0755, true);
}

$filename = $outputDir . '/power_series_' . date('Y-m-d_His') . '.csv';
$file = fopen($filename, 'w');
if ($file === false) {
    throw new RuntimeException("Failed to open $filename for writing.");
}

try {
    fputcsv($file, ['timestamp', 'location_code', 'location_name', 'power_kw'], escape: '');
    foreach ($series as $point) {
        foreach ($point->readings as $reading) {
            fputcsv($file, [
                $reading->timestamp->format(DATE_ATOM),
                $point->locationCode,
                $point->locationName,
                $reading->powerKw ?? '',
            ], escape: '');
        }
    }
} finally {
    fclose($file);
}

echo "Exported power readings to $filename\n";
