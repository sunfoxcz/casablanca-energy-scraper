<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Sunfox\CasablancaIsScraper\CasablancaClient;

require_once __DIR__ . '/../vendor/autoload.php';

function check(bool $valid, string $message): void
{
    if (!$valid) {
        throw new RuntimeException($message);
    }
}

/** @param class-string<Throwable> $exception */
function expectException(string $exception, callable $action): void
{
    try {
        $action();
    } catch (Throwable $e) {
        if ($e instanceof $exception) {
            return;
        }

        throw $e;
    }

    throw new RuntimeException("Expected $exception");
}

function fixture(string $name): string
{
    $html = file_get_contents(__DIR__ . '/fixtures/' . $name . '.html');
    if ($html === false) {
        throw new RuntimeException("Missing fixture: $name");
    }

    return $html;
}

final class MockPortal
{
    public readonly CasablancaClient $client;

    /** @var list<RequestInterface> */
    public array $requests = [];

    public function __construct(Response ...$responses)
    {
        $stack = HandlerStack::create(new MockHandler(array_values($responses)));
        $stack->push(Middleware::mapRequest(function (RequestInterface $request): RequestInterface {
            $this->requests[] = $request;
            return $request;
        }));

        $http = new Client(['base_uri' => 'https://portal.example.invalid', 'handler' => $stack]);
        $this->client = new CasablancaClient('test@example.invalid', 'test', $http);
    }
}
