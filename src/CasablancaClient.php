<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Exception\GuzzleException;
use Sunfox\CasablancaIsScraper\DTO\EnergyConsumption;
use Sunfox\CasablancaIsScraper\Exception\AuthenticationException;
use Sunfox\CasablancaIsScraper\Exception\ScraperException;
use Sunfox\CasablancaIsScraper\Parser\EnergyStatsParser;

final class CasablancaClient
{
    private const string BASE_URL = 'https://online.casablanca.cz';
    private const string LOGIN_PATH = '/login';
    private const string STATS_PATH = '/serverhousing/?mereni_energie&sub=stats';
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
