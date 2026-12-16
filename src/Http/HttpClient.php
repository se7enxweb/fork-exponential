<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Http;

/**
 * The one seam between the tool and the network. Tests replace it with a fake.
 */
interface HttpClient
{
    /**
     * @param array<string, string> $headers
     */
    public function request(string $method, string $url, array $headers = [], ?string $body = null): Response;
}
