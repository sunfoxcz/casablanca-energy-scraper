<?php

declare(strict_types=1);

namespace Sunfox\CasablancaEnergyScraper;

use InvalidArgumentException;
use Psr\Http\Client\ClientInterface;
use SensitiveParameter;
use Sunfox\CasablancaEnergyScraper\DTO\EnergyConsumption;
use Sunfox\CasablancaEnergyScraper\DTO\LocationEnergyConsumption;
use Sunfox\CasablancaEnergyScraper\DTO\PowerSeries;
use Sunfox\CasablancaEnergyScraper\Exception\AuthenticationException;
use Sunfox\CasablancaEnergyScraper\Exception\RequestException;
use Sunfox\CasablancaEnergyScraper\Exception\ScraperException;
use Sunfox\CasablancaEnergyScraper\Http\PortalClient;
use Sunfox\CasablancaEnergyScraper\Parser\EnergyDetailParser;
use Sunfox\CasablancaEnergyScraper\Parser\EnergyStatsParser;
use Sunfox\CasablancaEnergyScraper\Parser\PowerChartParser;

final class CasablancaClient
{
    private readonly PortalClient $portal;

    /** @param ClientInterface|null $httpClient The PSR-18 client must have automatic redirects disabled. */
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
        $initial = PowerChartParser::parse($this->portal->fetchChartsPage());
        if ($initial->locations === []) {
            throw new ScraperException('No distribution points found.');
        }

        $results = [];
        foreach ($initial->locations as $location) {
            $code = $location['code'];
            $chart = $initial->currentLocation === $code
                ? $initial
                : PowerChartParser::parse($this->portal->fetchChartsPage($code));

            if ($chart->currentLocation !== $code) {
                throw new ScraperException("Missing or unexpected power chart for $code.");
            }

            $results[] = new PowerSeries($code, $location['name'], $chart->readings);
        }

        return $results;
    }
}
