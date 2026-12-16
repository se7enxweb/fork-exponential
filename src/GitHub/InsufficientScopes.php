<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\GitHub;

use Se7enxweb\ForkExponential\ExitCode;
use Se7enxweb\ForkExponential\ForkExponentialException;

/**
 * The token works but its scopes do not allow forking; found before anything is changed.
 */
final class InsufficientScopes extends \RuntimeException implements ForkExponentialException
{
    public function exitCode(): int
    {
        return ExitCode::AUTH;
    }
}
