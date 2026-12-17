<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Support;

use Se7enxweb\ForkExponential\Http\ConcurrentHttpClient;
use Se7enxweb\ForkExponential\Http\HttpException;
use Se7enxweb\ForkExponential\Http\Response;

/**
 * Answers requests from a script of canned responses and records every request.
 * No request ever leaves the process.
 */
final class FakeHttpClient implements ConcurrentHttpClient
{
    /** @var array<string, list<Response>> */
    private array $responses = [];

    /** @var array<string, int> */
    private array $failures = [];

    /** @var list<int> sizes of the batches sent through requestMany() */
    public array $batches = [];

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

    /**
     * The next request for "METHOD /path" fails with a network error.
     */
    public function failNext(string $method, string $path): self
    {
        $this->failures[$method . ' ' . $path] = ($this->failures[$method . ' ' . $path] ?? 0) + 1;

        return $this;
    }

    public function request(string $method, string $url, array $headers = [], ?string $body = null): Response
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
        $path = (string) parse_url($url, PHP_URL_PATH);
        $key = $method . ' ' . $path;
        if (($this->failures[$key] ?? 0) > 0) {
            $this->failures[$key]--;
            throw new HttpException('connection reset');
        }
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

    public function requestMany(array $requests, int $concurrency): array
    {
        $this->batches[] = count($requests);
        $results = [];
        foreach ($requests as $request) {
            try {
                $results[] = $this->request($request->method(), $request->url(), $request->headers(), $request->body());
            } catch (HttpException $e) {
                $results[] = $e;
            }
        }

        return $results;
    }
}
