<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Service;

use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;
use Se7enxweb\ForkExponential\GitHub\GitHubException;
use Se7enxweb\ForkExponential\Model\Outcome;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Model\Target;

final class StatusService
{
    public function __construct(private GitHubApi $api, private ForkInspector $inspector)
    {
    }

    public function status(Repository $repository, Target $target, string $forkName): Result
    {
        $fork = $target->repository($forkName);
        try {
            [$state, $data] = $this->inspector->inspect($repository, $target->login(), $forkName);
            if ($state === ForkInspector::NONE) {
                return new Result($repository->fullName(), $fork, Outcome::MISSING, 'no fork at ' . $fork);
            }
            if ($state === ForkInspector::OTHER || $data === null) {
                return new Result($repository->fullName(), $fork, Outcome::FAILED, $fork . ' is not a fork of ' . $repository->fullName());
            }
            $upstreamBranch = (string) ($data['parent']['default_branch'] ?? $repository->defaultBranch());
            $forkBranch = (string) ($data['default_branch'] ?? $upstreamBranch);
            $compare = $this->api->compare($repository->owner(), $repository->name(), $upstreamBranch, $target->login(), $forkBranch);
            $ahead = (int) ($compare['ahead_by'] ?? 0);
            $behind = (int) ($compare['behind_by'] ?? 0);

            return new Result(
                $repository->fullName(),
                $fork,
                Outcome::OK,
                sprintf('%d ahead, %d behind %s', $ahead, $behind, $upstreamBranch),
                ['branch' => $forkBranch, 'ahead_by' => $ahead, 'behind_by' => $behind]
            );
        } catch (GitHubException $e) {
            if ($e->isRateLimited()) {
                throw $e;
            }
            return new Result($repository->fullName(), $fork, Outcome::FAILED, $e->getMessage());
        }
    }
}
