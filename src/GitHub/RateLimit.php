<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\GitHub;

use Se7enxweb\ForkExponential\Http\Response;

/**
 * GitHub's primary rate limit as reported by the x-ratelimit-* headers of the last response.
 */
final class RateLimit
{
    public function __construct(private int $limit, private int $remaining, private int $reset)
    {
    }

    public static function fromResponse(Response $response): ?self
    {
        $remaining = $response->header('x-ratelimit-remaining');
        if ($remaining === null || !ctype_digit($remaining)) {
            return null;
        }

        return new self(
            (int) ($response->header('x-ratelimit-limit') ?? '0'),
            (int) $remaining,
            (int) ($response->header('x-ratelimit-reset') ?? '0')
        );
    }

    public function limit(): int
    {
        return $this->limit;
    }

    public function remaining(): int
    {
        return $this->remaining;
    }

    /**
     * Unix time at which the window resets.
     */
    public function reset(): int
    {
        return $this->reset;
    }

    public function isExhausted(): bool
    {
        return $this->remaining === 0;
    }

    public function secondsUntilReset(int $now): int
    {
        return max(1, $this->reset - $now + 1);
    }
}
