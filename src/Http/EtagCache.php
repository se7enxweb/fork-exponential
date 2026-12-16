<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Http;

/**
 * Remembers GET responses by URL so the next request can be conditional
 * (If-None-Match). GitHub does not count a 304 answer against the rate limit.
 */
interface EtagCache
{
    public function get(string $url): ?Response;

    public function put(string $url, Response $response): void;
}
