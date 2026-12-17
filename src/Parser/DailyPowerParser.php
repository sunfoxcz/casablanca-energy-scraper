<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper\Parser;

use DateTimeImmutable;
use DOMElement;
use DOMXPath;
use JsonException;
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
     *     date: DateTimeImmutable,
     *     missingSampleCount: int
     * }
     */
    public static function parse(string $html): array
    {
        $xpath = HtmlDocument::xpath($html);

        $canvases = $xpath->query('//canvas[@id="measurements-server_power_chart-power"]');
        $canvas = $canvases !== false ? $canvases->item(0) : null;
        if (!$canvas instanceof DOMElement) {
            throw new ScraperException('Missing power chart.');
        }

        $labels = self::decodeList($canvas->getAttribute('data-labels'));
        $data = self::decodeList($canvas->getAttribute('data-data1'));
        if (count($labels) !== count($data)) {
            throw new ScraperException('Power chart labels and values have different lengths.');
        }

        $unit = trim($canvas->getAttribute('data-data1label'));
        $conversionFactor = match (true) {
            str_ends_with($unit, '(kW)') => 1.0,
            str_ends_with($unit, '(W)') => 0.001,
            default => throw new ScraperException('Unknown power chart unit.'),
        };

        $readings = [];
        $year = (int) date('Y');
        $baseTimestamp = null;
        $baseIndex = 0;

        // First pass: find the first labeled timestamp to establish the base
        foreach ($labels as $index => $label) {
            if (!is_string($label)) {
                throw new ScraperException('Invalid power chart label.');
            }
            if ($label !== '' && $baseTimestamp === null) {
                $baseTimestamp = self::parseTimestamp($label, $year);
                if ($baseTimestamp !== null) {
                    $baseIndex = $index;
                }
            }
        }

        if ($baseTimestamp === null) {
            throw new ScraperException('Missing power chart timestamp.');
        }

        $date = $baseTimestamp->setTime(0, 0);

        // Second pass: calculate all timestamps based on index offset from base
        foreach ($data as $index => $value) {
            if ($value === null) {
                continue;
            }

            if ((!is_int($value) && !is_float($value)) || !is_finite($value)) {
                throw new ScraperException("Invalid power reading at index $index.");
            }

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
                powerKw: $value * $conversionFactor,
            );
        }

        if ($readings === []) {
            throw new ScraperException('No power readings available.');
        }

        return [
            'locations' => self::parseLocations($xpath),
            'currentLocation' => self::parseCurrentLocation($xpath),
            'readings' => $readings,
            'date' => $date,
            'missingSampleCount' => count($data) - count($readings),
        ];
    }

    /** @return non-empty-list<mixed> */
    private static function decodeList(string $json): array
    {
        try {
            $values = json_decode($json, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ScraperException('Invalid power chart JSON.', 0, $e);
        }

        if (!is_array($values) || !array_is_list($values) || $values === []) {
            throw new ScraperException('Expected a non-empty power chart array.');
        }

        return $values;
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
        if (1 !== preg_match('/^(\d{2})\.(\d{2})\.\s+(\d{2}):(\d{2})$/', $label, $matches)) {
            return null;
        }

        $day = (int) $matches[1];
        $month = (int) $matches[2];
        $hour = (int) $matches[3];
        $minute = (int) $matches[4];

        $timestamp = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            sprintf('%04d-%02d-%02d %02d:%02d:00', $year, $month, $day, $hour, $minute),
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
            fn(PowerReading $r) => $r->timestamp->format('Y-m-d') === $dateString,
        ));
    }
}
