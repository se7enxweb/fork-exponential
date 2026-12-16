<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\GitHub\GitHubException;

final class StatusCommand extends Command
{
    public function name(): string
    {
        return 'status';
    }

    public function summary(): string
    {
        return 'Show how far each fork is ahead of or behind upstream';
    }

    public function usage(): string
    {
        return 'status --target=<login> (<name>... | --group=<groups> | --required | --all) [--exclude=<names>]'
            . ' [--prefix=<p>] [--suffix=<s>] [--json]';
    }

    public function execute(Input $input): int
    {
        $target = $this->target($input);
        $repositories = $this->selection($input);
        if (!$this->api->hasToken()) {
            throw new AuthenticationRequired();
        }

        $results = [];
        foreach ($repositories as $repository) {
            $forkName = $this->forkName($input, $repository);
            $result = ['repository' => $repository->fullName(), 'fork' => $target . '/' . $forkName];
            try {
                $fork = $this->api->getRepository($target, $forkName);
                if ($fork === null) {
                    $result += ['result' => 'missing', 'message' => 'no fork at ' . $target . '/' . $forkName];
                } elseif (!$this->isForkOf($fork, $repository)) {
                    $result += ['result' => 'failed', 'message' => $target . '/' . $forkName . ' is not a fork of ' . $repository->fullName()];
                } else {
                    $upstreamBranch = (string) ($fork['parent']['default_branch'] ?? $repository->defaultBranch());
                    $forkBranch = (string) ($fork['default_branch'] ?? $upstreamBranch);
                    $compare = $this->api->compare($repository->owner(), $repository->name(), $upstreamBranch, $target, $forkBranch);
                    $ahead = (int) ($compare['ahead_by'] ?? 0);
                    $behind = (int) ($compare['behind_by'] ?? 0);
                    $result += [
                        'result' => 'ok',
                        'ahead_by' => $ahead,
                        'behind_by' => $behind,
                        'message' => sprintf('%d ahead, %d behind %s', $ahead, $behind, $upstreamBranch),
                    ];
                }
            } catch (GitHubException $e) {
                $result += ['result' => 'failed', 'message' => $e->getMessage()];
            }
            $this->report($input, $result);
            $results[] = $result;
        }

        return $this->finish($input, 'status', $results);
    }
}
