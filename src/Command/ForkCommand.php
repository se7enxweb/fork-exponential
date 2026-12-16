<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Console\UsageException;
use Se7enxweb\ForkExponential\GitHub\GitHubException;

final class ForkCommand extends Command
{
    public function name(): string
    {
        return 'fork';
    }

    public function summary(): string
    {
        return 'Fork official repositories into an organization or your user account';
    }

    public function usage(): string
    {
        return 'fork --target=<login> (<name>... | --group=<groups> | --required | --all) [--exclude=<names>]'
            . ' [--prefix=<p>] [--suffix=<s>] [--default-branch-only] [--dry-run] [--json]';
    }

    public function execute(Input $input): int
    {
        $target = $this->target($input);
        $repositories = $this->selection($input);
        $this->requireToken($input);
        $dryRun = $input->flag('dry-run');

        $organization = null;
        if ($this->api->hasToken()) {
            $organization = $this->organizationFor($target);
        }

        $results = [];
        foreach ($repositories as $repository) {
            $forkName = $this->forkName($input, $repository);
            $result = ['repository' => $repository->fullName(), 'fork' => $target . '/' . $forkName];
            try {
                $existing = $this->api->hasToken() ? $this->api->getRepository($target, $forkName) : null;
                if ($existing !== null) {
                    if ($this->isForkOf($existing, $repository)) {
                        $result += ['result' => 'exists', 'message' => 'fork exists: ' . $target . '/' . $forkName];
                    } else {
                        $result += ['result' => 'failed', 'message' => $target . '/' . $forkName . ' exists and is not a fork of ' . $repository->fullName()];
                    }
                } elseif ($dryRun) {
                    $result += ['result' => 'planned', 'message' => 'would fork to ' . $target . '/' . $forkName];
                } else {
                    $fork = $this->api->createFork(
                        $repository->owner(),
                        $repository->name(),
                        $organization,
                        $forkName,
                        $input->flag('default-branch-only')
                    );
                    $created = is_string($fork['full_name'] ?? null) ? $fork['full_name'] : $target . '/' . $forkName;
                    $result['fork'] = $created;
                    $result += ['result' => 'created', 'message' => 'forked to ' . $created];
                }
            } catch (GitHubException $e) {
                $result += ['result' => 'failed', 'message' => $e->getMessage()];
            }
            $this->report($input, $result);
            $results[] = $result;
        }

        return $this->finish($input, 'fork', $results);
    }

    /**
     * The fork API takes `organization` for an organization and nothing for the
     * authenticated user's own account. Forking into another user's account is
     * not possible.
     */
    private function organizationFor(string $target): ?string
    {
        $me = $this->api->getAuthenticatedUser();
        if (strcasecmp((string) ($me['login'] ?? ''), $target) === 0) {
            return null;
        }
        $account = $this->api->getAccount($target);
        if ($account === null) {
            throw new UsageException(sprintf('The GitHub account "%s" does not exist.', $target));
        }
        if (($account['type'] ?? '') !== 'Organization') {
            throw new UsageException(sprintf(
                '"%s" is another user. Forks can go to your own account (%s) or to an organization you belong to.',
                $target,
                (string) ($me['login'] ?? '?')
            ));
        }

        return $target;
    }
}
