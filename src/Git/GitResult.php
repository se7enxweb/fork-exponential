<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Git;

final class GitResult
{
    public function __construct(private int $exitCode, private string $stdout = '', private string $stderr = '')
    {
    }

    public function exitCode(): int
    {
        return $this->exitCode;
    }

    public function isSuccess(): bool
    {
        return $this->exitCode === 0;
    }

    public function stdout(): string
    {
        return $this->stdout;
    }

    public function stderr(): string
    {
        return $this->stderr;
    }
}
