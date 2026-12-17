<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Git;

use Se7enxweb\ForkExponential\ExitCode;
use Se7enxweb\ForkExponential\ForkExponentialException;

final class GitException extends \RuntimeException implements ForkExponentialException
{
    public function exitCode(): int
    {
        return ExitCode::FAILURE;
    }
}
