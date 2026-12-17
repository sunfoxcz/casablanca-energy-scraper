<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper;

use DateTimeImmutable;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Exception\GuzzleException;
use InvalidArgumentException;
use Sunfox\CasablancaIsScraper\DTO\DailyPowerConsumption;
use Sunfox\CasablancaIsScraper\DTO\EnergyConsumption;
use Sunfox\CasablancaIsScraper\DTO\LocationEnergyConsumption;
use Sunfox\CasablancaIsScraper\Exception\AuthenticationException;
use Sunfox\CasablancaIsScraper\Exception\ScraperException;
use Sunfox\CasablancaIsScraper\Parser\DailyPowerParser;
use Sunfox\CasablancaIsScraper\Parser\EnergyStatsParser;

final class CasablancaClient
{
    private const string BASE_URL = 'https://online.casablanca.cz';
    private const string LOGIN_PATH = '/login';
    private const string STATS_PATH = '/serverhousing/?mereni_energie&sub=stats';
    private const string CHARTS_PATH = '/serverhousing/?mereni_energie&sub=graphs';
    private const string USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
    private const int TOTAL_PAGES = 5;

    private ClientInterface $httpClient;
    private CookieJar $cookieJar;
    private bool $authenticated = false;

    public function __construct(
        private readonly string $email,
        private readonly string $password,
        ?ClientInterface $httpClient = null,
    ) {
        $this->cookieJar = new CookieJar();

        if ($httpClient !== null) {
            $this->httpClient = $httpClient;
        } else {
            $this->httpClient = new Client([
                'base_uri' => self::BASE_URL,
                'cookies' => $this->cookieJar,
                'timeout' => 30,
                'allow_redirects' => true,
                'headers' => [
                    'User-Agent' => self::USER_AGENT,
                ],
            ]);
        }
    }

    /**
     * Get energy consumption data from all available pages.
     *
     * @return array<EnergyConsumption>
     *
     * @throws AuthenticationException
     * @throws ScraperException
     */
    public function getEnergyConsumption(): array
    {
        $this->authenticate();

        $allData = [];

        for ($page = 1; $page <= self::TOTAL_PAGES; $page++) {
            $html = $this->fetchStatsPage($page);
            $pageData = EnergyStatsParser::parse($html);
            $allData = array_merge($allData, $pageData);
        }

        $allData = $this->deduplicateAndSort($allData);

        return $allData;
    }

    /**
     * Fetch all distribution points in one monthly detail request.
     *
     * @return list<LocationEnergyConsumption>
     *
     * @throws InvalidArgumentException
     * @throws AuthenticationException
     * @throws ScraperException
     */
    public function getEnergyConsumptionDetail(int $year, int $month): array
    {
        if ($year < 1000 || $year > 9999 || $month < 1 || $month > 12) {
            throw new InvalidArgumentException('Expected a four-digit year and a month from 1 to 12.');
        }

        $this->authenticate();
        try {
            $response = $this->httpClient->request('GET', '/serverhousing', [
                'query' => ['mereni_energie_detail' => 1, 'year' => $year, 'month' => $month],
                'headers' => ['X-Requested-With' => 'XMLHttpRequest'],
                'cookies' => $this->cookieJar,
            ]);
        } catch (GuzzleException $e) {
            throw new ScraperException("Failed to fetch energy detail for $month/$year.", 0, $e);
        }

        return EnergyStatsParser::parseDetail((string) $response->getBody(), $year, $month);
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
     * @throws ScraperException
     */
    public function getDailyPowerConsumption(?DateTimeImmutable $filterDate = null): array
    {
        $this->authenticate();

        // First fetch to get list of all locations
        $html = $this->fetchChartsPage();
        $parsed = DailyPowerParser::parse($html);

        $locations = $parsed['locations'];

        if (count($locations) === 0) {
            throw new ScraperException('No distribution points found');
        }

        $results = [];

        // Process first location from initial fetch
        $firstLocation = $locations[0];
        if (
            count($parsed['readings']) > 0
            && $parsed['currentLocation'] === $firstLocation['code']
        ) {
            $readings = $parsed['readings'];
            if ($filterDate !== null) {
                $readings = DailyPowerParser::filterReadingsByDate($readings, $filterDate);
            }

            if (count($readings) > 0) {
                $results[] = DailyPowerParser::calculateDailyConsumption(
                    locationCode: $firstLocation['code'],
                    locationName: $firstLocation['name'],
                    date: $filterDate ?? $readings[0]->timestamp->setTime(0, 0),
                    readings: $readings,
                );
            }
        }

        // Fetch remaining locations
        for ($i = 1; $i < count($locations); $i++) {
            $location = $locations[$i];
            $html = $this->fetchChartsPage($location['code']);
            $parsed = DailyPowerParser::parse($html);

            if (count($parsed['readings']) > 0) {
                $readings = $parsed['readings'];
                if ($filterDate !== null) {
                    $readings = DailyPowerParser::filterReadingsByDate($readings, $filterDate);
                }

                if (count($readings) > 0) {
                    $results[] = DailyPowerParser::calculateDailyConsumption(
                        locationCode: $location['code'],
                        locationName: $location['name'],
                        date: $filterDate ?? $readings[0]->timestamp->setTime(0, 0),
                        readings: $readings,
                    );
                }
            }
        }

        return $results;
    }

    /**
     * Authenticate with the portal.
     *
     * @throws AuthenticationException
     */
    private function authenticate(): void
    {
        if ($this->authenticated) {
            return;
        }

        try {
            $response = $this->httpClient->request('POST', self::LOGIN_PATH, [
                'form_params' => [
                    'login' => $this->email,
                    'password' => $this->password,
                    'logon' => '1',
                    'url' => '/login',
                ],
                'cookies' => $this->cookieJar,
            ]);

            $body = (string) $response->getBody();

            if (
                str_contains($body, 'login')
                && str_contains($body, 'password')
                && str_contains($body, 'logon')
            ) {
                throw new AuthenticationException('Authentication failed - invalid credentials');
            }

            $this->authenticated = true;
        } catch (GuzzleException $e) {
            throw new AuthenticationException('Authentication request failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Fetch a single page of stats.
     *
     * @throws ScraperException
     */
    private function fetchStatsPage(int $page): string
    {
        try {
            $response = $this->httpClient->request('GET', self::STATS_PATH . '&page=' . $page, [
                'cookies' => $this->cookieJar,
            ]);

            return (string) $response->getBody();
        } catch (GuzzleException $e) {
            throw new ScraperException("Failed to fetch page $page: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Fetch the charts page, optionally for a specific location.
     *
     * @throws ScraperException
     */
    private function fetchChartsPage(?string $locationCode = null): string
    {
        try {
            $url = self::CHARTS_PATH;

            if ($locationCode !== null) {
                $url .= '&location_code=' . urlencode($locationCode);
            }

            $response = $this->httpClient->request('GET', $url, [
                'cookies' => $this->cookieJar,
            ]);

            return (string) $response->getBody();
        } catch (GuzzleException $e) {
            throw new ScraperException('Failed to fetch charts page: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Remove duplicates and sort by date (newest first).
     *
     * @param array<EnergyConsumption> $data
     * @return array<EnergyConsumption>
     */
    private function deduplicateAndSort(array $data): array
    {
        $seen = [];
        $unique = [];

        foreach ($data as $item) {
            $key = $item->year . '-' . $item->month;
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $unique[] = $item;
            }
        }

        usort($unique, static function (EnergyConsumption $a, EnergyConsumption $b): int {
            $dateA = $a->year * 100 + $a->month;
            $dateB = $b->year * 100 + $b->month;
            return $dateB <=> $dateA;
        });

        return $unique;
    }
}
