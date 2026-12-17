<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper\Parser;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Sunfox\CasablancaIsScraper\DTO\DailyPowerConsumption;
use Sunfox\CasablancaIsScraper\DTO\PowerReading;
use Sunfox\CasablancaIsScraper\Exception\ScraperException;

final class DailyPowerParser
{
    private const float INTERVAL_HOURS = 5.0 / 60.0; // 5 minutes in hours

    /**
     * Parse HTML and extract daily power consumption data.
     *
     * @return array{
     *     locations: array<array{code: string, name: string}>,
     *     currentLocation: string,
     *     readings: array<PowerReading>,
     *     date: DateTimeImmutable|null
     * }
     */
    public static function parse(string $html): array
    {
        libxml_use_internal_errors(true);

        $dom = new DOMDocument();
        $dom->loadHTML($html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        $xpath = new DOMXPath($dom);

        $result = [
            'locations' => self::parseLocations($xpath),
            'currentLocation' => self::parseCurrentLocation($xpath),
            'readings' => [],
            'date' => null,
        ];

        $canvases = $xpath->query('//canvas[@id="measurements-server_power_chart-power"]');
        $canvas = $canvases !== false ? $canvases->item(0) : null;

        if (!$canvas instanceof DOMElement) {
            libxml_clear_errors();
            return $result;
        }

        $labelsJson = $canvas->getAttribute('data-labels');
        $dataJson = $canvas->getAttribute('data-data1');
        $dataLabel = $canvas->getAttribute('data-data1label');

        if ($labelsJson === '' || $dataJson === '') {
            libxml_clear_errors();
            return $result;
        }

        /** @var array<string> $labels */
        $labels = json_decode($labelsJson, true) ?? [];
        /** @var array<float> $data */
        $data = json_decode($dataJson, true) ?? [];

        // Detect unit and set conversion factor (convert everything to kW)
        $conversionFactor = 1.0;
        if (str_contains($dataLabel, '(W)') && !str_contains($dataLabel, '(kW)')) {
            $conversionFactor = 0.001; // Convert W to kW
        }

        if (count($labels) === 0 || count($data) === 0) {
            libxml_clear_errors();
            return $result;
        }

        $readings = [];
        $year = (int) date('Y');
        $baseTimestamp = null;
        $baseIndex = 0;

        // First pass: find the first labeled timestamp to establish the base
        foreach ($labels as $index => $label) {
            if ($label !== '') {
                $baseTimestamp = self::parseTimestamp($label, $year);
                if ($baseTimestamp !== null) {
                    $baseIndex = $index;
                    break;
                }
            }
        }

        if ($baseTimestamp === null) {
            libxml_clear_errors();
            return $result;
        }

        $date = $baseTimestamp->setTime(0, 0);

        // Second pass: calculate all timestamps based on index offset from base
        foreach ($labels as $index => $label) {
            if (!isset($data[$index])) {
                continue;
            }

            $powerKw = (float) $data[$index] * $conversionFactor;

            // Calculate minutes from midnight based on index difference from base
            $indexDiff = $index - $baseIndex;
            $minutesFromBase = $indexDiff * 5;
            $baseMinutesFromMidnight = (int) $baseTimestamp->format('H') * 60 + (int) $baseTimestamp->format('i');
            $totalMinutes = $baseMinutesFromMidnight + $minutesFromBase;

            // Handle day rollover
            $daysOffset = intdiv($totalMinutes, 1440); // 1440 = 24 * 60 minutes per day
            $minutesInDay = $totalMinutes % 1440;
            if ($minutesInDay < 0) {
                $minutesInDay += 1440;
                $daysOffset--;
            }

            $hours = intdiv($minutesInDay, 60);
            $mins = $minutesInDay % 60;

            $timestampDate = $daysOffset !== 0
                ? $date->modify(sprintf('%+d days', $daysOffset))
                : $date;
            $timestamp = $timestampDate->setTime($hours, $mins);

            $readings[] = new PowerReading(
                timestamp: $timestamp,
                powerKw: $powerKw,
            );
        }

        $result['readings'] = $readings;
        $result['date'] = $date;

        libxml_clear_errors();

        return $result;
    }

    /**
     * Parse available locations from the select element.
     *
     * @return array<array{code: string, name: string}>
     */
    private static function parseLocations(DOMXPath $xpath): array
    {
        $locations = [];

        $options = $xpath->query('//select[@id="energy-measurement-selector-location_code"]/option');

        if ($options === false) {
            return $locations;
        }

        foreach ($options as $option) {
            if (!$option instanceof DOMElement) {
                continue;
            }

            $code = $option->getAttribute('value');
            $name = trim($option->textContent);

            if ($code !== '') {
                $locations[] = [
                    'code' => $code,
                    'name' => $name,
                ];
            }
        }

        return $locations;
    }

    /**
     * Parse currently selected location.
     */
    private static function parseCurrentLocation(DOMXPath $xpath): string
    {
        $options = $xpath->query('//select[@id="energy-measurement-selector-location_code"]/option[@selected]');
        $selected = $options !== false ? $options->item(0) : null;

        if ($selected instanceof DOMElement) {
            return $selected->getAttribute('value');
        }

        return '';
    }

    /**
     * Parse timestamp from label like "31.01. 00:55".
     */
    private static function parseTimestamp(string $label, int $year): ?DateTimeImmutable
    {
        // Format: "31.01. 00:55"
        if (!preg_match('/^(\d{2})\.(\d{2})\.\s+(\d{2}):(\d{2})$/', $label, $matches)) {
            return null;
        }

        $day = (int) $matches[1];
        $month = (int) $matches[2];
        $hour = (int) $matches[3];
        $minute = (int) $matches[4];

        $timestamp = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            sprintf('%04d-%02d-%02d %02d:%02d:00', $year, $month, $day, $hour, $minute)
        );

        return $timestamp !== false ? $timestamp : null;
    }

    /**
     * Calculate daily consumption from readings.
     *
     * @param array<PowerReading> $readings
     */
    public static function calculateDailyConsumption(
        string $locationCode,
        string $locationName,
        DateTimeImmutable $date,
        array $readings,
    ): DailyPowerConsumption {
        if (count($readings) === 0) {
            return new DailyPowerConsumption(
                locationCode: $locationCode,
                locationName: $locationName,
                date: $date,
                readings: [],
                totalKwh: 0.0,
                averageKw: 0.0,
                peakKw: 0.0,
            );
        }

        $powers = array_map(fn(PowerReading $r) => $r->powerKw, $readings);

        // Calculate total kWh: sum of (power × interval)
        // Each reading represents 5 minutes = 1/12 hour
        $totalKwh = array_sum($powers) * self::INTERVAL_HOURS;

        $averageKw = array_sum($powers) / count($powers);
        $peakKw = max($powers);

        return new DailyPowerConsumption(
            locationCode: $locationCode,
            locationName: $locationName,
            date: $date,
            readings: $readings,
            totalKwh: round($totalKwh, 4),
            averageKw: round($averageKw, 4),
            peakKw: round($peakKw, 4),
        );
    }

    /**
     * Filter readings to only include those from a specific date.
     *
     * @param array<PowerReading> $readings
     * @return array<PowerReading>
     */
    public static function filterReadingsByDate(array $readings, DateTimeImmutable $date): array
    {
        $dateString = $date->format('Y-m-d');

        return array_values(array_filter(
            $readings,
            fn(PowerReading $r) => $r->timestamp->format('Y-m-d') === $dateString
        ));
    }
}
