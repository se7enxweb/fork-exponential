<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Http;

/**
 * A transport that can run several requests at once.
 */
interface ConcurrentHttpClient extends HttpClient
{
    /**
     * Sends the requests with at most $concurrency in flight. The result has the
     * same keys and order as $requests; a request that got no HTTP answer yields
     * its HttpException instead of a Response.
     *
     * @param list<Request> $requests
     *
     * @return list<Response|HttpException>
     */
    public function requestMany(array $requests, int $concurrency): array;
}
