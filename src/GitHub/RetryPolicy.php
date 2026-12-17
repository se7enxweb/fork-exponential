<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\GitHub;

use Se7enxweb\ForkExponential\Http\Request;
use Se7enxweb\ForkExponential\Http\Response;

/**
 * Decides whether and how long to wait before repeating a request.
 *
 * - 5xx and network errors: exponential backoff with jitter (1, 2, 4 ... seconds, capped).
 * - 429 or 403 with Retry-After (secondary rate limit): the server's delay.
 * - 403/429 with x-ratelimit-remaining: 0 (primary rate limit): until the reset, unless
 *   that is longer than the allowed wait, then fail fast.
 * - Writes that failed with a network error are not repeated: GitHub may have done them.
 */
final class RetryPolicy
{
    /** @var callable(): float */
    private $random;

    /** @var callable(): int */
    private $clock;

    /**
     * @param callable(): float|null $random returns 0.0..1.0, for jitter
     * @param callable(): int|null $clock returns the Unix time
     */
    public function __construct(
        private int $maxRetries = 3,
        private int $maxWait = 300,
        private int $maxBackoff = 30,
        ?callable $random = null,
        ?callable $clock = null
    ) {
        $this->random = $random ?? static fn (): float => mt_rand() / mt_getrandmax();
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function maxRetries(): int
    {
        return $this->maxRetries;
    }

    /**
     * Seconds to wait before the next attempt, or null when the response is final.
     */
    public function delayAfterResponse(Response $response, int $attempt): ?int
    {
        if ($attempt >= $this->maxRetries) {
            return null;
        }
        $status = $response->status();
        if ($status === 403 || $status === 429) {
            $retryAfter = $response->header('retry-after');
            if ($retryAfter !== null && ctype_digit($retryAfter)) {
                return $this->bounded((int) $retryAfter, $status);
            }
            $limit = RateLimit::fromResponse($response);
            if ($limit !== null && $limit->isExhausted()) {
                return $this->bounded($limit->secondsUntilReset(($this->clock)()), $status);
            }

            return $status === 429 ? $this->backoff($attempt) : null;
        }
        if ($status >= 500) {
            return $this->backoff($attempt);
        }

        return null;
    }

    /**
     * Seconds to wait before sending anything, when the last response said the window is used up.
     */
    public function delayBeforeRequest(?RateLimit $limit): ?int
    {
        if ($limit === null || !$limit->isExhausted()) {
            return null;
        }
        $now = ($this->clock)();
        if ($limit->reset() <= $now) {
            return null;
        }

        return $this->bounded($limit->secondsUntilReset($now), 403);
    }

    /**
     * Seconds to wait after a network error, or null to give up.
     */
    public function delayAfterNetworkError(Request $request, int $attempt): ?int
    {
        if ($attempt >= $this->maxRetries || !$request->isRead()) {
            return null;
        }

        return $this->backoff($attempt);
    }

    private function backoff(int $attempt): int
    {
        $base = min($this->maxBackoff, 2 ** $attempt);
        $jitter = (int) floor(($this->random)() * $base * 0.25);

        return $base + $jitter;
    }

    private function bounded(int $seconds, int $status): int
    {
        if ($seconds > $this->maxWait) {
            throw new GitHubException(sprintf(
                'GitHub rate limit exhausted; it resets in %d seconds (more than the %d second limit, see --max-wait).',
                $seconds,
                $this->maxWait
            ), $status, true);
        }

        return max(1, $seconds);
    }
}
