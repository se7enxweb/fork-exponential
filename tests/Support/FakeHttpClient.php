<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Support;

use Se7enxweb\ForkExponential\Http\HttpClient;
use Se7enxweb\ForkExponential\Http\Response;

/**
 * Answers requests from a script of canned responses and records every request.
 * No request ever leaves the process.
 */
final class FakeHttpClient implements HttpClient
{
    /** @var array<string, list<Response>> */
    private array $responses = [];

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string}> */
    public array $requests = [];

    /**
     * Queues a response for "METHOD /path". The last response for a key repeats.
     *
     * @param array<mixed>|null $json
     * @param array<string, string> $headers
     */
    public function on(string $method, string $path, int $status, ?array $json = null, array $headers = []): self
    {
        $this->responses[$method . ' ' . $path][] = new Response(
            $status,
            $headers,
            $json === null ? '' : (string) json_encode($json)
        );

        return $this;
    }

    public function request(string $method, string $url, array $headers = [], ?string $body = null): Response
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        $path = (string) parse_url($url, PHP_URL_PATH);
        $key = $method . ' ' . $path;
        if (!isset($this->responses[$key]) || $this->responses[$key] === []) {
            return new Response(404, [], '{"message":"Not Found"}');
        }
        if (count($this->responses[$key]) > 1) {
            return array_shift($this->responses[$key]);
        }

        return $this->responses[$key][0];
    }

    /**
     * @return list<array{method: string, url: string, headers: array<string, string>, body: ?string}>
     */
    public function requestsFor(string $method): array
    {
        return array_values(array_filter($this->requests, static fn (array $r) => $r['method'] === $method));
    }
}
