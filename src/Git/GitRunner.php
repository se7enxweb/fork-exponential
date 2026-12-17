<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Git;

/**
 * Runs the git command line. Tests replace it with a scripted fake.
 */
interface GitRunner
{
    /**
     * @param list<string> $args arguments after `git`; never contain a token
     * @param array<string, string> $env extra environment (credentials travel here, never in arguments)
     */
    public function run(array $args, array $env = []): GitResult;

    /**
     * The installed git version ("2.43.0"), or null when git is missing.
     */
    public function version(): ?string;
}
