<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Service;

use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;
use Se7enxweb\ForkExponential\GitHub\GitHubException;
use Se7enxweb\ForkExponential\Model\Outcome;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Model\Target;

final class SyncService
{
    public function __construct(private GitHubApi $api, private ForkInspector $inspector)
    {
    }

    public function sync(Repository $repository, Target $target, string $forkName, bool $dryRun): Result
    {
        $fork = $target->repository($forkName);
        if (!$target->isVerified()) {
            return new Result($repository->fullName(), $fork, Outcome::PLANNED, 'would sync ' . $fork);
        }
        try {
            [$state, $data] = $this->inspector->inspect($repository, $target->login(), $forkName);
            if ($state === ForkInspector::NONE) {
                return new Result($repository->fullName(), $fork, Outcome::MISSING, 'no fork at ' . $fork);
            }
            if ($state === ForkInspector::OTHER || $data === null) {
                return new Result($repository->fullName(), $fork, Outcome::FAILED, $fork . ' is not a fork of ' . $repository->fullName());
            }
            $branch = (string) ($data['default_branch'] ?? $repository->defaultBranch());
            if ($dryRun) {
                return new Result($repository->fullName(), $fork, Outcome::PLANNED, 'would sync ' . $branch, ['branch' => $branch]);
            }
            $merge = $this->api->mergeUpstream($target->login(), $forkName, $branch);
            $type = (string) ($merge['merge_type'] ?? 'none');
            $details = ['branch' => $branch, 'merge_type' => $type];

            return $type === 'none'
                ? new Result($repository->fullName(), $fork, Outcome::UP_TO_DATE, $branch . ' is up to date', $details)
                : new Result($repository->fullName(), $fork, Outcome::SYNCED, $branch . ' synced (' . $type . ')', $details);
        } catch (GitHubException $e) {
            if ($e->isRateLimited()) {
                throw $e;
            }
            $message = $e->status() === 409
                ? 'merge conflict: the fork has changes upstream cannot be merged into; sync it by hand'
                : $e->getMessage();

            return new Result($repository->fullName(), $fork, Outcome::FAILED, $message);
        }
    }
}
