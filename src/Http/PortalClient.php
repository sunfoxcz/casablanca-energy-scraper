<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper\Http;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Exception\GuzzleException;
use SensitiveParameter;
use Sunfox\CasablancaIsScraper\Exception\AuthenticationException;
use Sunfox\CasablancaIsScraper\Exception\RequestException;
use Sunfox\CasablancaIsScraper\Parser\HtmlDocument;

/** @internal */
final class PortalClient
{
    private const string BASE_URL = 'https://online.casablanca.cz';
    private const string LOGIN_PATH = '/login';
    private const string STATS_PATH = '/serverhousing/?mereni_energie&sub=stats';
    private const string CHARTS_PATH = '/serverhousing/?mereni_energie&sub=graphs';
    private const string DETAIL_PATH = '/serverhousing';
    private const string USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36'
        . ' (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    private readonly ClientInterface $httpClient;
    private readonly CookieJar $cookieJar;
    private bool $authenticated = false;

    public function __construct(
        private readonly string $email,
        #[SensitiveParameter]
        private readonly string $password,
        ?ClientInterface $httpClient = null,
    ) {
        $this->cookieJar = new CookieJar();
        $this->httpClient = $httpClient ?? new Client([
            'base_uri' => self::BASE_URL,
            'timeout' => 30,
            'headers' => ['User-Agent' => self::USER_AGENT],
        ]);
    }

    public function fetchStatsPage(int $page): string
    {
        return $this->get(self::STATS_PATH . '&page=' . $page);
    }

    public function fetchDetail(int $year, int $month): string
    {
        return $this->get(self::DETAIL_PATH, [
            'query' => ['mereni_energie_detail' => 1, 'year' => $year, 'month' => $month],
            'headers' => ['X-Requested-With' => 'XMLHttpRequest'],
        ]);
    }

    public function fetchChartsPage(?string $locationCode = null): string
    {
        $url = self::CHARTS_PATH;
        if ($locationCode !== null) {
            $url .= '&location_code=' . urlencode($locationCode);
        }

        return $this->get($url);
    }

    /** @param array<string, mixed> $options */
    private function get(string $url, array $options = []): string
    {
        if (!$this->authenticated) {
            $this->authenticate();
        }

        try {
            return $this->request('GET', $url, $options);
        } catch (AuthenticationException) {
            // A session can expire between pages. Only replay this idempotent request, once.
            $this->authenticate();

            return $this->request('GET', $url, $options);
        }
    }

    private function authenticate(): void
    {
        $this->request('POST', self::LOGIN_PATH, [
            'form_params' => [
                'login' => $this->email,
                'password' => $this->password,
                'logon' => '1',
                'url' => self::LOGIN_PATH,
            ],
        ]);
        $this->authenticated = true;
    }

    private static function isLoginForm(string $html): bool
    {
        $query = 'boolean(//form[.//input[@name="login"] and .//input[@name="password"]])';

        return stripos($html, '<form') !== false && HtmlDocument::xpath($html)->evaluate($query) === true;
    }

    /** @param array<string, mixed> $options */
    private function request(string $method, string $url, #[SensitiveParameter] array $options): string
    {
        try {
            $response = $this->httpClient->request($method, $url, $options + [
                'cookies' => $this->cookieJar,
                'http_errors' => false,
            ]);
        } catch (GuzzleException) {
            // Guzzle exceptions can contain the request credentials, cookies and response body.
            throw new RequestException("Portal request failed ($method $url).");
        }

        $status = $response->getStatusCode();
        if ($status === 401 || ($method === 'POST' && $status === 403)) {
            $this->authenticated = false;
            throw new AuthenticationException('The portal rejected authentication.', $status);
        }
        if ($status < 200 || $status >= 300) {
            throw new RequestException("Portal request failed ($method $url, HTTP $status).", $status);
        }

        $html = (string) $response->getBody();
        if (self::isLoginForm($html)) {
            $this->authenticated = false;
            throw new AuthenticationException('The portal returned the login form.');
        }

        return $html;
    }
}
