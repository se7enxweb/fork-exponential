<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Console\Output;
use Se7enxweb\ForkExponential\ExitCode;
use Se7enxweb\ForkExponential\ForkExponentialException;
use Se7enxweb\ForkExponential\Git\GitRunner;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;
use Se7enxweb\ForkExponential\GitHub\TokenCheck;

/**
 * Checks the environment before a large run: PHP, curl, the token (kind, scopes,
 * account) and the rate limit. Never prints the token.
 */
final class DoctorCommand implements Command
{
    public function __construct(private GitHubApi $api, private ?string $token, private Output $output, private GitRunner $git)
    {
    }

    public function name(): string
    {
        return 'doctor';
    }

    public function summary(): string
    {
        return 'Check PHP, curl, git, the GitHub token and its scopes, and the rate limit';
    }

    public function usage(): string
    {
        return 'doctor [--json]';
    }

    public function options(): array
    {
        return ['json'];
    }

    public function execute(Input $input): int
    {
        $checks = [];
        $checks[] = ['php', PHP_VERSION_ID >= 80000 ? 'pass' : 'fail', 'PHP ' . PHP_VERSION];
        $checks[] = extension_loaded('curl')
            ? ['curl', 'pass', 'curl ' . ((curl_version() ?: [])['version'] ?? '?')]
            : ['curl', 'fail', 'the curl extension is missing'];

        $git = $this->git->version();
        if ($git === null) {
            $checks[] = ['git', 'warn', 'git was not found; GitHub-to-GitHub forks work without it, the git engine (GitLab to GitHub, two-way and forced re-sync) does not'];
        } else {
            $checks[] = ['git', version_compare($git, '2.31', '>=') ? 'pass' : 'warn', 'git ' . $git . (version_compare($git, '2.31', '>=') ? '' : '; the git engine needs 2.31 or later')];
        }

        $kind = TokenCheck::kind($this->token);
        if ($this->token === null) {
            $checks[] = ['token', 'fail', 'no token: set GITHUB_TOKEN or GH_TOKEN, or run `gh auth login`'];
        } else {
            $checks[] = ['token', 'pass', 'a ' . $kind . ' is configured'];
            try {
                [$user, $scopes] = $this->api->getAuthenticatedUserAndScopes();
                $checks[] = ['account', 'pass', 'signed in as ' . (string) ($user['login'] ?? '?')];
                $checks[] = TokenCheck::scopes($scopes);
                $limit = $this->api->rateLimit();
                if ($limit !== null) {
                    $checks[] = [
                        'rate-limit',
                        $limit->remaining() < 100 ? 'warn' : 'pass',
                        sprintf('%d of %d requests left in this hour', $limit->remaining(), $limit->limit()),
                    ];
                }
            } catch (ForkExponentialException $e) {
                $checks[] = ['account', 'fail', $e->getMessage()];
            }
        }

        $failed = count(array_filter($checks, static fn (array $c) => $c[1] === 'fail'));
        if ($input->flag('json')) {
            $this->output->json([
                'ok' => $failed === 0,
                'checks' => array_map(static fn (array $c) => ['check' => $c[0], 'result' => $c[1], 'message' => $c[2]], $checks),
            ]);
        } else {
            foreach ($checks as [$name, $result, $message]) {
                $label = ['pass' => 'PASS', 'warn' => 'WARN', 'fail' => 'FAIL'][$result];
                $color = ['pass' => 'green', 'warn' => 'yellow', 'fail' => 'red'][$result];
                $this->output->line(sprintf('%s %-10s %s', $this->output->color($label, $color), $name, $message));
            }
        }

        return $failed === 0 ? ExitCode::SUCCESS : ($this->token === null ? ExitCode::AUTH : ExitCode::FAILURE);
    }
}
