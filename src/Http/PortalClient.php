<?php

declare(strict_types=1);

namespace Sunfox\CasablancaIsScraper\Http;

use InvalidArgumentException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use SensitiveParameter;
use Sunfox\CasablancaIsScraper\Exception\AuthenticationException;
use Sunfox\CasablancaIsScraper\Exception\RequestException;
use Sunfox\CasablancaIsScraper\Parser\HtmlDocument;
use Symfony\Component\BrowserKit\CookieJar;
use Symfony\Component\DomCrawler\UriResolver;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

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

    private readonly Psr17Factory $factory;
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
        $this->factory = new Psr17Factory();
        $this->httpClient = $httpClient ?? new Psr18Client(
            HttpClient::create(['timeout' => 30, 'max_redirects' => 0]),
            $this->factory,
            $this->factory,
        );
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
            $response = $this->sendOnce($request);
            $status = $response->getStatusCode();
            if (!in_array($status, [301, 302, 303, 307, 308], true)) {
                return $response;
            }

            $location = $response->getHeader('Location');
            if ($redirects >= self::MAX_REDIRECTS || count($location) !== 1 || trim($location[0]) === '') {
                throw new RequestException('Invalid or excessive portal redirects.', $status);
            }

            $target = UriResolver::resolve($location[0], (string) $request->getUri());
            $uri = $this->factory->createUri($target)->withFragment('');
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

    private function sendOnce(#[SensitiveParameter] RequestInterface $request): ResponseInterface
    {
        $url = (string) $request->getUri();
        $outgoing = $request->withHeader('User-Agent', self::USER_AGENT);
        $cookies = [];
        /** @var array<string, string> $values */
        $values = $this->cookieJar->allRawValues($url);
        foreach ($values as $name => $value) {
            $cookies[] = "$name=$value";
        }
        if ($cookies !== []) {
            $outgoing = $outgoing->withHeader('Cookie', implode('; ', $cookies));
        }

        $response = $this->httpClient->sendRequest($outgoing);
        $this->cookieJar->updateFromSetCookie($response->getHeader('Set-Cookie'), $url);

        return $response;
    }
}
