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

    /** @var array<string, array{0: string, 1: array<mixed>|null}> forks looked up by prepare() */
    private array $inspected = [];

    /**
     * Looks up every fork, then fetches all comparisons concurrently.
     *
     * @param list<array{0: Repository, 1: string}> $items
     */
    public function prepare(array $items, Target $target, int $concurrency): void
    {
        $comparisons = [];
        foreach ($items as [$repository, $forkName]) {
            try {
                $inspection = $this->inspector->inspect($repository, $target->login(), $forkName);
            } catch (GitHubException $e) {
                if ($e->isRateLimited()) {
                    throw $e;
                }
                continue;
            }
            $this->inspected[$target->repository($forkName)] = $inspection;
            [$state, $data] = $inspection;
            if ($state === ForkInspector::FORK && $data !== null) {
                [$base, $head] = $this->branches($repository, $data);
                $comparisons[] = [$repository->owner(), $repository->name(), $base, $target->login(), $head];
            }
        }
        $this->api->prefetchComparisons($comparisons, $concurrency);
    }

    public function status(Repository $repository, Target $target, string $forkName): Result
    {
        $fork = $target->repository($forkName);
        try {
            [$state, $data] = $this->inspected[$fork] ?? $this->inspector->inspect($repository, $target->login(), $forkName);
            unset($this->inspected[$fork]);
            if ($state === ForkInspector::NONE) {
                return new Result($repository->fullName(), $fork, Outcome::MISSING, 'no fork at ' . $fork);
            }
            if ($state === ForkInspector::OTHER || $data === null) {
                return new Result($repository->fullName(), $fork, Outcome::FAILED, $fork . ' is not a fork of ' . $repository->fullName());
            }
            [$upstreamBranch, $forkBranch] = $this->branches($repository, $data);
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

    /**
     * @param array<mixed> $fork
     *
     * @return array{0: string, 1: string} [upstream branch, fork branch]
     */
    private function branches(Repository $repository, array $fork): array
    {
        $upstream = (string) ($fork['parent']['default_branch'] ?? $repository->defaultBranch());

        return [$upstream, (string) ($fork['default_branch'] ?? $upstream)];
    }
}
