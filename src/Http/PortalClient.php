<?php

declare(strict_types=1);

namespace Sunfox\CasablancaEnergyScraper\Http;

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\UriResolver;
use InvalidArgumentException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use SensitiveParameter;
use Sunfox\CasablancaEnergyScraper\Exception\AuthenticationException;
use Sunfox\CasablancaEnergyScraper\Exception\RequestException;
use Sunfox\CasablancaEnergyScraper\Parser\HtmlDocument;

/** @internal */
final class PortalClient
{
    private const int MAX_REDIRECTS = 5;
    private const string BASE_URL = 'https://online.casablanca.cz';
    private const string LOGIN_PATH = '/login';
    private const string STATS_PATH = '/serverhousing/?mereni_energie&sub=stats';
    private const string CHARTS_PATH = '/serverhousing/?mereni_energie&sub=graphs';
    private const string DETAIL_PATH = '/serverhousing';
    private const string USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36'
        . ' (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    private readonly HttpFactory $factory;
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
        $this->factory = new HttpFactory();
        $this->httpClient = $httpClient ?? new Client(['timeout' => 30, 'allow_redirects' => false]);
    }

    public function fetchStatsPage(int $page): string
    {
        return $this->get(self::STATS_PATH . '&page=' . $page);
    }

    public function fetchDetail(int $year, int $month): string
    {
        $query = http_build_query(['mereni_energie_detail' => 1, 'year' => $year, 'month' => $month], '', '&');

        return $this->get(self::DETAIL_PATH . '?' . $query, xhr: true);
    }

    public function fetchChartsPage(?string $locationCode = null): string
    {
        $url = self::CHARTS_PATH;
        if ($locationCode !== null) {
            $url .= '&location_code=' . urlencode($locationCode);
        }

        return $this->get($url);
    }

    private function get(string $path, bool $xhr = false): string
    {
        $request = $this->factory->createRequest('GET', self::BASE_URL . $path);
        if ($xhr) {
            $request = $request->withHeader('X-Requested-With', 'XMLHttpRequest');
        }

        if (!$this->authenticated) {
            $this->authenticate();
        }

        try {
            return $this->request($request);
        } catch (AuthenticationException) {
            // A session can expire between pages. Only replay this idempotent request, once.
            $this->authenticate();

            return $this->request($request);
        }
    }

    private function authenticate(): void
    {
        $body = http_build_query([
            'login' => $this->email,
            'password' => $this->password,
            'logon' => '1',
            'url' => self::LOGIN_PATH,
        ], '', '&');
        $request = $this
            ->factory
            ->createRequest('POST', self::BASE_URL . self::LOGIN_PATH)
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody($this->factory->createStream($body));

        $this->request($request);
        $this->authenticated = true;
    }

    private static function isLoginForm(string $html): bool
    {
        $query = 'boolean(//form[.//input[@name="login"] and .//input[@name="password"]])';

        return stripos($html, '<form') !== false && HtmlDocument::xpath($html)->evaluate($query) === true;
    }

    private function request(#[SensitiveParameter] RequestInterface $request): string
    {
        try {
            $response = $this->send($request);
        } catch (ClientExceptionInterface|InvalidArgumentException) {
            // HTTP exceptions can expose the full request, credentials or response.
            throw new RequestException('Portal request failed.');
        }

        $status = $response->getStatusCode();
        if ($status === 401 || ($request->getMethod() === 'POST' && $status === 403)) {
            $this->authenticated = false;
            throw new AuthenticationException('The portal rejected authentication.', $status);
        }
        if ($status < 200 || $status >= 300) {
            throw new RequestException("Portal request failed (HTTP $status).", $status);
        }

        try {
            $html = (string) $response->getBody();
        } catch (RuntimeException) {
            throw new RequestException('Failed to read the portal response.');
        }

        if (self::isLoginForm($html)) {
            $this->authenticated = false;
            throw new AuthenticationException('The portal returned the login form.');
        }

        return $html;
    }

    private function send(#[SensitiveParameter] RequestInterface $request): ResponseInterface
    {
        for ($redirects = 0;; $redirects++) {
            $outgoing = $this->cookieJar->withCookieHeader($request->withHeader('User-Agent', self::USER_AGENT));
            $response = $this->httpClient->sendRequest($outgoing);
            $this->cookieJar->extractCookies($outgoing, $response);

            $status = $response->getStatusCode();
            if (!in_array($status, [301, 302, 303, 307, 308], true)) {
                return $response;
            }

            $location = $response->getHeader('Location');
            if ($redirects >= self::MAX_REDIRECTS || count($location) !== 1 || trim($location[0]) === '') {
                throw new RequestException('Invalid or excessive portal redirects.', $status);
            }

            $target = $this->factory->createUri($location[0]);
            $uri = UriResolver::resolve($request->getUri(), $target)->withFragment('');
            if ($uri->getScheme() . '://' . $uri->getAuthority() !== self::BASE_URL) {
                throw new RequestException('Refused a redirect outside the portal.', $status);
            }

            if ($request->getMethod() === 'POST' && $status !== 307 && $status !== 308) {
                $request = $this->factory->createRequest('GET', $uri);
            } else {
                $request = $request->withUri($uri);
                if ($request->getMethod() === 'POST') {
                    $request->getBody()->rewind();
                }
            }
        }
    }
}
