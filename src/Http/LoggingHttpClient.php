<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Http;

use Se7enxweb\ForkExponential\Console\Logger;

/**
 * Logs method, URL, status, time and remaining rate limit of every request at
 * debug level. Headers and bodies are never logged: they carry the token.
 */
final class LoggingHttpClient implements ConcurrentHttpClient
{
    public function __construct(private HttpClient $inner, private Logger $logger)
    {
    }

    public function request(string $method, string $url, array $headers = [], ?string $body = null): Response
    {
        $start = microtime(true);
        try {
            $response = $this->inner->request($method, $url, $headers, $body);
        } catch (HttpException $e) {
            $this->logger->warning(sprintf('%s %s failed: %s', $method, $url, $e->getMessage()));
            throw $e;
        }
        $remaining = $response->header('x-ratelimit-remaining');
        $this->logger->debug(sprintf(
            '%s %s -> %d (%d ms%s)',
            $method,
            $url,
            $response->status(),
            (int) round((microtime(true) - $start) * 1000),
            $remaining !== null ? ', ' . $remaining . ' requests left' : ''
        ));

        return $response;
    }

    public function requestMany(array $requests, int $concurrency): array
    {
        if (!$this->inner instanceof ConcurrentHttpClient) {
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
        $start = microtime(true);
        $results = $this->inner->requestMany($requests, $concurrency);
        foreach ($results as $i => $result) {
            $request = $requests[$i];
            if ($result instanceof HttpException) {
                $this->logger->warning(sprintf('%s %s failed: %s', $request->method(), $request->url(), $result->getMessage()));
            } else {
                $this->logger->debug(sprintf('%s %s -> %d (concurrent)', $request->method(), $request->url(), $result->status()));
            }
        }
        $this->logger->info(sprintf(
            '%d requests, %d at a time, in %d ms',
            count($requests),
            $concurrency,
            (int) round((microtime(true) - $start) * 1000)
        ));

        return $results;
    }
}
