<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\GitHub;

use Se7enxweb\ForkExponential\ExitCode;
use Se7enxweb\ForkExponential\ForkExponentialException;

final class GitHubException extends \RuntimeException implements ForkExponentialException
{
    public function __construct(string $message, private int $status = 0, private bool $rateLimited = false)
    {
        parent::__construct($message, $status);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function isRateLimited(): bool
    {
        return $this->rateLimited;
    }

    public function exitCode(): int
    {
        if ($this->rateLimited) {
            return ExitCode::RATE_LIMIT;
        }
        if ($this->status === 401) {
            return ExitCode::AUTH;
        }

        return $this->status >= 500 ? ExitCode::UNAVAILABLE : ExitCode::FAILURE;
    }
}
