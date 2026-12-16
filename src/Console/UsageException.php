<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Console;

use Se7enxweb\ForkExponential\ExitCode;
use Se7enxweb\ForkExponential\ForkExponentialException;

final class UsageException extends \InvalidArgumentException implements ForkExponentialException
{
    public function exitCode(): int
    {
        return ExitCode::USAGE;
    }
}
