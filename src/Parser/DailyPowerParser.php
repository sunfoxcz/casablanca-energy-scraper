<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper\Parser;

use DateTimeImmutable;
use DateTimeZone;
use DOMElement;
use DOMXPath;
use JsonException;
use Sunfox\CasablancaIsScraper\DTO\DailyPowerConsumption;
use Sunfox\CasablancaIsScraper\DTO\PowerReading;
use Sunfox\CasablancaIsScraper\Exception\ScraperException;

final class DailyPowerParser
{
    private const int STEP_SECONDS = 300;
    private const string LABEL_FORMAT = 'd.m. H:i';
    private const float INTERVAL_HOURS = self::STEP_SECONDS / 3600;

    /**
     * Parse HTML and extract daily power consumption data.
     *
     * @return array{
     *     locations: list<array{code: string, name: string}>,
     *     currentLocation: string,
     *     readings: non-empty-list<PowerReading>,
     *     date: DateTimeImmutable,
     *     missingSampleCount: int
     * }
     */
    public static function parse(string $html, DateTimeImmutable $reference = new DateTimeImmutable()): array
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

        $start = self::chartStart($labels, $reference);
        $readings = [];
        foreach ($data as $index => $value) {
            if ($value === null) {
                continue;
            }

            if ((!is_int($value) && !is_float($value)) || !is_finite($value)) {
                throw new ScraperException("Invalid power reading at index $index.");
            }

            $readings[] = new PowerReading(
                timestamp: $start->setTimestamp($start->getTimestamp() + $index * self::STEP_SECONDS),
                powerKw: $value * $conversionFactor,
            );
        }

        if ($readings === []) {
            throw new ScraperException('No power readings available.');
        }

        [$locations, $selected] = self::parseLocations($xpath);
        return [
            'locations' => $locations,
            'currentLocation' => $selected,
            'readings' => $readings,
            'date' => $start->setTime(0, 0),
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

    /** @return array{list<array{code: string, name: string}>, string} */
    private static function parseLocations(DOMXPath $xpath): array
    {
        $options = $xpath->query('//select[@id="energy-measurement-selector-location_code"]/option');
        $locations = [];
        $selected = '';
        foreach ($options !== false ? $options : [] as $option) {
            if (!$option instanceof DOMElement) {
                continue;
            }

            $code = trim($option->getAttribute('value'));
            if ($code === '') {
                continue;
            }
            $name = trim($option->textContent);
            if ($name === '' || isset($locations[$code])) {
                throw new ScraperException('Missing or duplicate power chart location.');
            }

            $locations[$code] = ['code' => $code, 'name' => $name];
            if ($option->hasAttribute('selected')) {
                if ($selected !== '') {
                    throw new ScraperException('Multiple power chart locations selected.');
                }
                $selected = $code;
            }
        }

        if ($locations !== [] && $selected === '') {
            throw new ScraperException('No power chart location selected.');
        }

        return [array_values($locations), $selected];
    }

    /** @param non-empty-list<mixed> $labels */
    private static function chartStart(array $labels, DateTimeImmutable $reference): DateTimeImmutable
    {
        $markers = array_filter($labels, static fn(mixed $label) => $label !== '');
        $index = array_key_first($markers) ?? throw new ScraperException('Missing power chart timestamp.');
        $label = $markers[$index];
        if (!is_string($label) || preg_match('/^\d{2}\.(\d{2})\. \d{2}:\d{2}$/D', $label, $matches) !== 1) {
            throw new ScraperException('Invalid power chart label.');
        }

        // The rolling graph has no year. Resolve December/January relative to the portal clock.
        $zone = new DateTimeZone('Europe/Prague');
        $local = $reference->setTimezone($zone);
        $year = (int) $local->format('Y');
        $monthDifference = (int) $matches[1] - (int) $local->format('n');
        if ($monthDifference > 6) {
            $year--;
        } elseif ($monthDifference < -6) {
            $year++;
        }

        $anchor = DateTimeImmutable::createFromFormat('!Y ' . self::LABEL_FORMAT, "$year $label", $zone);
        if ($anchor === false || $anchor->format(self::LABEL_FORMAT) !== $label) {
            throw new ScraperException('Invalid power chart timestamp.');
        }

        // A label in the repeated autumn hour can refer to either instant.
        // Match every marker against elapsed seconds before accepting a timeline.
        $start = null;
        foreach ([0, -3600, 3600] as $shift) {
            $first = $anchor->getTimestamp() + $shift - $index * self::STEP_SECONDS;
            foreach ($markers as $position => $marker) {
                $time = $anchor->setTimestamp($first + $position * self::STEP_SECONDS);
                if ($time->format(self::LABEL_FORMAT) !== $marker) {
                    continue 2;
                }
            }

            if ($start !== null) {
                throw new ScraperException('Ambiguous power chart timestamps.');
            }
            $start = $anchor->setTimestamp($first);
        }

        return $start ?? throw new ScraperException('Inconsistent power chart timestamps.');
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
