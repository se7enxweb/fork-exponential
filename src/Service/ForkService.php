<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Service;

use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;
use Se7enxweb\ForkExponential\GitHub\GitHubException;
use Se7enxweb\ForkExponential\Model\Outcome;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Model\Target;

final class ForkService
{
    public function __construct(private GitHubApi $api, private ForkInspector $inspector)
    {
    }

    public function fork(Repository $repository, Target $target, string $forkName, bool $dryRun, bool $defaultBranchOnly): Result
    {
        $fork = $target->repository($forkName);
        try {
            if ($target->isVerified()) {
                [$state] = $this->inspector->inspect($repository, $target->login(), $forkName);
                if ($state === ForkInspector::FORK) {
                    return new Result($repository->fullName(), $fork, Outcome::EXISTS, 'fork exists: ' . $fork);
                }
                if ($state === ForkInspector::OTHER) {
                    return new Result($repository->fullName(), $fork, Outcome::FAILED, $fork . ' exists and is not a fork of ' . $repository->fullName());
                }
            }
            if ($dryRun) {
                return new Result($repository->fullName(), $fork, Outcome::PLANNED, 'would fork to ' . $fork);
            }
            $created = $this->api->createFork(
                $repository->owner(),
                $repository->name(),
                $target->organizationParameter(),
                $forkName,
                $defaultBranchOnly
            );
            // GitHub answers with the existing fork when the account already has one of the same network.
            $actual = is_string($created['full_name'] ?? null) ? $created['full_name'] : $fork;

            return new Result($repository->fullName(), $actual, Outcome::CREATED, 'forked to ' . $actual);
        } catch (GitHubException $e) {
            if ($e->isRateLimited()) {
                throw $e;
            }
            return new Result($repository->fullName(), $fork, Outcome::FAILED, $e->getMessage());
        }
    }
}
