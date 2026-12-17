<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\ExitCode;
use Se7enxweb\ForkExponential\ForkExponentialException;

final class AuthenticationRequired extends \RuntimeException implements ForkExponentialException
{
    private const HINTS = [
        'github' => 'No GitHub token: set GITHUB_TOKEN or GH_TOKEN, or sign in with `gh auth login`.',
        'gitlab' => 'No GitLab token: set GITLAB_TOKEN.',
        'gitea' => 'No Gitea token: set GITEA_TOKEN.',
        'forgejo' => 'No Forgejo token: set FORGEJO_TOKEN (or GITEA_TOKEN).',
    ];

    public function __construct(string $forge = 'github')
    {
        parent::__construct(self::HINTS[$forge] ?? 'No token for ' . $forge . '.');
    }

    public function exitCode(): int
    {
        return ExitCode::AUTH;
    }
}
