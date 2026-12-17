<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Forge;

use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\Git\PairSync;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;
use Se7enxweb\ForkExponential\GitHub\GitHubException;
use Se7enxweb\ForkExponential\Model\Outcome;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Model\Target;
use Se7enxweb\ForkExponential\Service\ForkService;
use Se7enxweb\ForkExponential\Service\StatusService;
use Se7enxweb\ForkExponential\Service\SyncService;
use Se7enxweb\ForkExponential\Service\TargetResolver;

/**
 * Copies on GitHub. From a GitHub source: real forks (forks, merge-upstream and
 * compare APIs). From a GitLab source: a new repository filled with git push,
 * kept current with the git engine (GitHub has no pull mirrors).
 */
final class GitHubForge extends BaseForge
{
    public function __construct(
        Source $source,
        PairSync $pairs,
        private GitHubApi $api,
        private TargetResolver $targets,
        private ForkService $forks,
        private SyncService $syncs,
        private StatusService $statuses
    ) {
        parent::__construct($source, $pairs);
    }

    public function name(): string
    {
        return 'github';
    }

    public function canAuthenticate(): bool
    {
        return $this->api->hasToken();
    }

    public function resolveTarget(string $login, bool $forWriting): Target
    {
        return $forWriting ? $this->targets->resolve($login) : $this->targets->resolveForReading($login);
    }

    public function prepare(string $operation, array $items, Target $target, int $concurrency): void
    {
        $pairs = [];
        foreach ($items as [, $name]) {
            $pairs[] = [$target->login(), $name];
        }
        $this->api->prefetchRepositories($pairs, $concurrency);
        if ($this->source->isGitHub() && $operation !== self::FORK) {
            $this->statuses->prepare($items, $target, $concurrency);
        }
    }

    public function fork(Repository $repository, Target $target, string $name, bool $dryRun, bool $defaultBranchOnly): Result
    {
        if ($this->source->isGitHub()) {
            return $this->forks->fork($repository, $target, $name, $dryRun, $defaultBranchOnly);
        }
        $copy = $target->repository($name);
        try {
            if ($target->isVerified() && $this->api->getRepository($target->login(), $name) !== null) {
                return new Result($repository->fullName(), $copy, Outcome::EXISTS, 'repository exists: ' . $copy . ' (sync compares its history with the source)');
            }
            if ($dryRun) {
                return new Result($repository->fullName(), $copy, Outcome::PLANNED, 'would create ' . $copy . ' and push ' . $this->source->webUrl($repository) . ' into it');
            }
            $this->api->createRepository($target->organizationParameter(), $name, $repository->description());
        } catch (GitHubException $e) {
            if ($e->isRateLimited()) {
                throw $e;
            }

            return new Result($repository->fullName(), $copy, Outcome::FAILED, $e->getMessage());
        }

        return $this->pushInto($repository, $target, $name, $defaultBranchOnly);
    }

    public function sync(Repository $repository, Target $target, string $name, SyncOptions $options): Result
    {
        if (!$this->source->isGitHub() || $options->prefersGit()) {
            return $this->pairSync($repository, $target, $name, $options, false);
        }
        if (!$target->isVerified()) {
            return $this->syncs->sync($repository, $target, $name, $options->dryRun);
        }

        // Look before merging: report what would move and refuse diverged history.
        $status = $this->statuses->status($repository, $target, $name);
        if ($status->outcome() === Outcome::MISSING) {
            return $status;
        }
        if ($status->outcome() === Outcome::OK) {
            $ahead = (int) ($status->details()['ahead_by'] ?? 0);
            $behind = (int) ($status->details()['behind_by'] ?? 0);
            $branch = (string) ($status->details()['branch'] ?? $repository->defaultBranch());
            if ($behind === 0) {
                return new Result($repository->fullName(), $status->fork(), Outcome::UP_TO_DATE, $branch . ' is up to date'
                    . ($ahead > 0 ? sprintf(' (the fork is %d commits ahead)', $ahead) : ''), $status->details());
            }
            if ($ahead > 0 && !$options->merge) {
                return new Result($repository->fullName(), $status->fork(), Outcome::FAILED, sprintf(
                    '%s diverged: %d commits only upstream, %d only in the fork; nothing was changed (--merge lets GitHub merge upstream into the fork, --force-with-lease replaces the fork\'s branch)',
                    $branch,
                    $behind,
                    $ahead
                ), $status->details());
            }
            $result = $this->syncs->sync($repository, $target, $name, $options->dryRun);

            return new Result($result->repository(), $result->fork(), $result->outcome(), $result->message() . sprintf(' (+%d)', $behind), $result->details() + ['behind_by' => $behind, 'ahead_by' => $ahead]);
        }

        return $this->syncs->sync($repository, $target, $name, $options->dryRun);
    }

    public function status(Repository $repository, Target $target, string $name, SyncOptions $options): Result
    {
        if (!$this->source->isGitHub() || $options->prefersGit()) {
            return $this->pairSync($repository, $target, $name, $options, true);
        }

        return $this->statuses->status($repository, $target, $name);
    }

    public function copyUrl(Target $target, string $name): string
    {
        return 'https://github.com/' . $target->login() . '/' . $name . '.git';
    }
}
