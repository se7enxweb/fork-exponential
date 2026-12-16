<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential;

/**
 * Process exit codes. Scripts depend on them; never renumber.
 */
final class ExitCode
{
    public const SUCCESS = 0;
    public const FAILURE = 1;
    public const USAGE = 2;
    public const AUTH = 3;

    private function __construct()
    {
    }
}
