<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Model;

/**
 * The result of one operation on one repository.
 */
final class Result
{
    /**
     * @param array<string, scalar|null> $details extra fields for --json (branch, ahead_by ...)
     */
    public function __construct(
        private string $repository,
        private string $fork,
        private string $outcome,
        private string $message,
        private array $details = []
    ) {
        if (!Outcome::isKnown($outcome)) {
            throw new \InvalidArgumentException(sprintf('Unknown outcome "%s".', $outcome));
        }
    }

    public function repository(): string
    {
        return $this->repository;
    }

    public function fork(): string
    {
        return $this->fork;
    }

    public function outcome(): string
    {
        return $this->outcome;
    }

    public function message(): string
    {
        return $this->message;
    }

    public function isFailure(): bool
    {
        return $this->outcome === Outcome::FAILED;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function details(): array
    {
        return $this->details;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function toArray(): array
    {
        return [
            'repository' => $this->repository,
            'fork' => $this->fork,
            'result' => $this->outcome,
            'message' => $this->message,
        ] + $this->details;
    }
}
