<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\ExitCode;
use Se7enxweb\ForkExponential\ForkExponentialException;

final class AuthenticationRequired extends \RuntimeException implements ForkExponentialException
{
    public function __construct()
    {
        parent::__construct('No GitHub token: set GITHUB_TOKEN or GH_TOKEN, or sign in with `gh auth login`.');
    }

    public function exitCode(): int
    {
        return ExitCode::AUTH;
    }
}
