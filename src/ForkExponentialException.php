<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential;

/**
 * Implemented by every exception the tool throws on purpose; anything else is a bug.
 */
interface ForkExponentialException extends \Throwable
{
    /**
     * The ExitCode this error ends the process with.
     */
    public function exitCode(): int;
}
