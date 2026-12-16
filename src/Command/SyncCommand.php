<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\GitHub\GitHubException;

final class SyncCommand extends Command
{
    public function name(): string
    {
        return 'sync';
    }

    public function summary(): string
    {
        return "Sync each fork's default branch with upstream (merge-upstream)";
    }

    public function usage(): string
    {
        return 'sync --target=<login> (<name>... | --group=<groups> | --required | --all) [--exclude=<names>]'
            . ' [--prefix=<p>] [--suffix=<s>] [--dry-run] [--json]';
    }

    public function execute(Input $input): int
    {
        $target = $this->target($input);
        $repositories = $this->selection($input);
        $this->requireToken($input);

        $results = [];
        foreach ($repositories as $repository) {
            $forkName = $this->forkName($input, $repository);
            $result = ['repository' => $repository->fullName(), 'fork' => $target . '/' . $forkName];
            try {
                $fork = $this->api->hasToken() ? $this->api->getRepository($target, $forkName) : null;
                if (!$this->api->hasToken()) {
                    $result += ['result' => 'planned', 'message' => 'would sync ' . $target . '/' . $forkName];
                } elseif ($fork === null) {
                    $result += ['result' => 'missing', 'message' => 'no fork at ' . $target . '/' . $forkName];
                } elseif (!$this->isForkOf($fork, $repository)) {
                    $result += ['result' => 'failed', 'message' => $target . '/' . $forkName . ' is not a fork of ' . $repository->fullName()];
                } else {
                    $branch = (string) ($fork['default_branch'] ?? $repository->defaultBranch());
                    $result['branch'] = $branch;
                    if ($input->flag('dry-run')) {
                        $result += ['result' => 'planned', 'message' => 'would sync ' . $branch];
                    } else {
                        $merge = $this->api->mergeUpstream($target, $forkName, $branch);
                        $type = (string) ($merge['merge_type'] ?? 'none');
                        $result['merge_type'] = $type;
                        $result += $type === 'none'
                            ? ['result' => 'up-to-date', 'message' => $branch . ' is up to date']
                            : ['result' => 'synced', 'message' => $branch . ' synced (' . $type . ')'];
                    }
                }
            } catch (GitHubException $e) {
                $message = $e->status() === 409
                    ? 'merge conflict: the fork has changes upstream cannot be merged into; sync it by hand'
                    : $e->getMessage();
                $result += ['result' => 'failed', 'message' => $message];
            }
            $this->report($input, $result);
            $results[] = $result;
        }

        return $this->finish($input, 'sync', $results);
    }
}
