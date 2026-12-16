<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Http;

final class MemoryEtagCache implements EtagCache
{
    /** @var array<string, Response> */
    private array $entries = [];

    public function __construct(private int $maxEntries = 2000)
    {
    }

    public function get(string $url): ?Response
    {
        return $this->entries[$url] ?? null;
    }

    public function put(string $url, Response $response): void
    {
        if (count($this->entries) >= $this->maxEntries) {
            array_shift($this->entries);
        }
        $this->entries[$url] = $response;
    }
}
