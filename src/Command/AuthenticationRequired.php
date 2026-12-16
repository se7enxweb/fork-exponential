<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

final class AuthenticationRequired extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('No GitHub token: set GITHUB_TOKEN or GH_TOKEN, or sign in with `gh auth login`.');
    }
}
