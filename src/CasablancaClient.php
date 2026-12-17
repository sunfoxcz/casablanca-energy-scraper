<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper;

use DateTimeImmutable;
use GuzzleHttp\ClientInterface;
use InvalidArgumentException;
use SensitiveParameter;
use Sunfox\CasablancaIsScraper\DTO\DailyPowerConsumption;
use Sunfox\CasablancaIsScraper\DTO\EnergyConsumption;
use Sunfox\CasablancaIsScraper\DTO\LocationEnergyConsumption;
use Sunfox\CasablancaIsScraper\DTO\PowerReading;
use Sunfox\CasablancaIsScraper\DTO\PowerSeries;
use Sunfox\CasablancaIsScraper\Exception\AuthenticationException;
use Sunfox\CasablancaIsScraper\Exception\RequestException;
use Sunfox\CasablancaIsScraper\Exception\ScraperException;
use Sunfox\CasablancaIsScraper\Http\PortalClient;
use Sunfox\CasablancaIsScraper\Parser\DailyPowerParser;
use Sunfox\CasablancaIsScraper\Parser\EnergyDetailParser;
use Sunfox\CasablancaIsScraper\Parser\EnergyStatsParser;

final class CasablancaClient
{
    private readonly PortalClient $portal;

    public function __construct(
        string $email,
        #[SensitiveParameter]
        string $password,
        ?ClientInterface $httpClient = null,
    ) {
        $this->portal = new PortalClient($email, $password, $httpClient);
    }

    /**
     * Fetch monthly summaries, newest first. Pass null to read all pages.
     *
     * @return list<EnergyConsumption>
     *
     * @throws InvalidArgumentException
     * @throws AuthenticationException
     * @throws RequestException
     * @throws ScraperException
     */
    public function getEnergyConsumption(?int $maxPages = 1): array
    {
        if ($maxPages !== null && $maxPages < 1) {
            throw new InvalidArgumentException('Expected a positive page limit or null.');
        }

        $months = [];
        $lastPage = 1;
        for ($page = 1; $page <= $lastPage && ($maxPages === null || $page <= $maxPages); $page++) {
            $result = EnergyStatsParser::parse($this->portal->fetchStatsPage($page));
            $before = count($months);
            foreach ($result->months as $month) {
                $months[$month->year * 100 + $month->month] ??= $month;
            }

            if ($page > 1 && count($months) === $before) {
                throw new ScraperException("No new months on energy summary page $page.");
            }

            // Follow page numbers in order, never arbitrary URLs supplied by the portal.
            $lastPage = max($lastPage, $result->highestLinkedPage);
        }

        krsort($months);

        return array_values($months);
    }

    /**
     * Fetch all distribution points in one monthly detail request.
     *
     * @return list<LocationEnergyConsumption>
     *
     * @throws InvalidArgumentException
     * @throws AuthenticationException
     * @throws RequestException
     * @throws ScraperException
     */
    public function getEnergyConsumptionDetail(int $year, int $month): array
    {
        if ($year < 1000 || $year > 9999 || $month < 1 || $month > 12) {
            throw new InvalidArgumentException('Expected a four-digit year and a month from 1 to 12.');
        }

        $html = $this->portal->fetchDetail($year, $month);

        return EnergyDetailParser::parse($html, $year, $month);
    }

    /**
     * Fetch the rolling five-minute graph for each distribution point.
     *
     * @return list<PowerSeries>
     *
     * @throws AuthenticationException
     * @throws RequestException
     * @throws ScraperException
     */
    public function getPowerSeries(): array
    {
        $initial = DailyPowerParser::parse($this->portal->fetchChartsPage());
        if ($initial->locations === []) {
            throw new ScraperException('No distribution points found.');
        }

        $results = [];
        foreach ($initial->locations as $location) {
            $code = $location['code'];
            $chart = $initial->currentLocation === $code
                ? $initial
                : DailyPowerParser::parse($this->portal->fetchChartsPage($code));

            if ($chart->currentLocation !== $code) {
                throw new ScraperException("Missing or unexpected power chart for $code.");
            }

            $results[] = new PowerSeries($code, $location['name'], $chart->readings);
        }

        return $results;
    }

    /**
     * Get daily power consumption for all distribution points.
     *
     * Returns 5-minute interval power readings and calculated daily kWh
     * for each distribution point (rack/circuit).
     *
     * @param DateTimeImmutable|null $filterDate If provided, only include readings from this date.
     *                                           Use yesterday's date when running after midnight
     *                                           to get complete previous day data.
     *
     * @return array<DailyPowerConsumption>
     *
     * @throws AuthenticationException
     * @throws RequestException
     * @throws ScraperException
     */
    public function getDailyPowerConsumption(?DateTimeImmutable $filterDate = null): array
    {
        $results = [];
        foreach ($this->getPowerSeries() as $series) {
            $readings = array_values(array_filter(
                $series->readings,
                static fn(PowerReading $reading) => $reading->powerKw !== null,
            ));
            if ($filterDate !== null) {
                $readings = DailyPowerParser::filterReadingsByDate($readings, $filterDate);
            }
            if ($readings === []) {
                continue;
            }

            $results[] = DailyPowerParser::calculateDailyConsumption(
                locationCode: $series->locationCode,
                locationName: $series->locationName,
                date: $filterDate ?? $readings[0]->timestamp->setTime(0, 0),
                readings: $readings,
            );
        }

        return $results;
    }
}
