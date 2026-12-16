<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\GitHub;

final class GitHubException extends \RuntimeException
{
    public function __construct(string $message, private int $status = 0)
    {
        parent::__construct($message, $status);
    }

    public function status(): int
    {
        return $this->status;
    }
}
