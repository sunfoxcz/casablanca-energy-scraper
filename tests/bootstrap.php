<?php

declare(strict_types=1);

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Sunfox\CasablancaEnergyScraper\CasablancaClient;
use Tester\Environment;

require_once __DIR__ . '/../vendor/autoload.php';

Environment::setup();

function fixture(string $name): string
{
    $html = file_get_contents(__DIR__ . '/fixtures/' . $name . '.html');
    if ($html === false) {
        throw new RuntimeException("Missing fixture: $name");
    }

    return $html;
}

final class MockPortal implements ClientInterface
{
    public readonly CasablancaClient $client;

    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<ResponseInterface|ClientExceptionInterface> */
    private array $responses;

    public function __construct(ResponseInterface|ClientExceptionInterface ...$responses)
    {
        $this->responses = array_values($responses);
        $this->client = new CasablancaClient('test@example.invalid', 'test', $this);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $next = array_shift($this->responses) ?? throw new LogicException('Unexpected portal request.');
        if ($next instanceof ClientExceptionInterface) {
            throw $next;
        }

        return $next;
    }
}
