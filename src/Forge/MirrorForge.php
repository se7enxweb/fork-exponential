<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Forge;

use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\Console\UsageException;
use Se7enxweb\ForkExponential\Git\PairSync;
use Se7enxweb\ForkExponential\GitHub\GitHubException;
use Se7enxweb\ForkExponential\Model\Outcome;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Model\Target;

/**
 * Copies on GitLab, Gitea or Forgejo: pull mirrors of the source (or, on one
 * GitLab host, GitLab forks), with the git engine as the fallback and for
 * divergence checks, two-way sync and --force-with-lease.
 */
abstract class MirrorForge extends BaseForge
{
    public function __construct(Source $source, PairSync $pairs, protected ForgeClient $client)
    {
        parent::__construct($source, $pairs);
    }

    public function canAuthenticate(): bool
    {
        return $this->client->hasToken();
    }

    public function resolveTarget(string $login, bool $forWriting): Target
    {
        if (!preg_match($this->namespacePattern(), $login)) {
            throw new UsageException(sprintf('"%s" is not a valid %s namespace.', $login, $this->name()));
        }
        if (!$this->client->hasToken()) {
            return Target::unverified($login);
        }
        if ($forWriting && !$this->namespaceExists($login)) {
            throw new UsageException(sprintf('The %s namespace "%s" does not exist or is not visible to the token.', $this->name(), $login));
        }

        return Target::account($login);
    }

    public function prepare(string $operation, array $items, Target $target, int $concurrency): void
    {
    }

    public function fork(Repository $repository, Target $target, string $name, bool $dryRun, bool $defaultBranchOnly): Result
    {
        $copy = $target->repository($name);
        try {
            if ($target->isVerified()) {
                $project = $this->findProject($target->login(), $name);
                if ($project !== null) {
                    return $this->isCopyOf($project, $repository)
                        ? new Result($repository->fullName(), $copy, Outcome::EXISTS, 'copy exists: ' . $this->projectUrl($target->login(), $name))
                        : new Result($repository->fullName(), $copy, Outcome::FAILED, $copy . ' exists and is not a copy of ' . $this->source->webUrl($repository));
                }
            }
            $how = $this->createsFork() ? 'fork' : 'mirror';
            if ($dryRun) {
                return new Result($repository->fullName(), $copy, Outcome::PLANNED, sprintf('would %s to %s', $how, $this->projectUrl($target->login(), $name)));
            }
            $this->createCopy($repository, $target->login(), $name);

            return new Result($repository->fullName(), $copy, Outcome::CREATED, sprintf('%s to %s', $how === 'fork' ? 'forked' : 'mirrored', $this->projectUrl($target->login(), $name)));
        } catch (ForgeException $e) {
            return new Result($repository->fullName(), $copy, Outcome::FAILED, $e->getMessage());
        }
    }

    public function sync(Repository $repository, Target $target, string $name, SyncOptions $options): Result
    {
        $copy = $target->repository($name);
        if (!$target->isVerified()) {
            return new Result($repository->fullName(), $copy, Outcome::PLANNED, 'would update ' . $copy);
        }
        try {
            $project = $this->findProject($target->login(), $name);
            if ($project === null) {
                return new Result($repository->fullName(), $copy, Outcome::MISSING, 'no copy at ' . $copy);
            }
            if (!$this->isCopyOf($project, $repository)) {
                return new Result($repository->fullName(), $copy, Outcome::FAILED, $copy . ' is not a copy of ' . $this->source->webUrl($repository));
            }
            if ($options->prefersGit() || !$this->isPullMirror($project)) {
                return $this->pairSync($repository, $target, $name, $options, false);
            }
            if ($options->dryRun) {
                return new Result($repository->fullName(), $copy, Outcome::PLANNED, 'would ask ' . $this->name() . ' to update the mirror');
            }
            try {
                $this->triggerSync($project, $target->login(), $name);
            } catch (ForgeException $e) {
                if ($options->engine === 'api') {
                    throw $e;
                }

                return $this->pairSync($repository, $target, $name, $options, false, $this->name() . ' could not update the mirror (' . $e->getMessage() . '), synced with git');
            }

            return new Result($repository->fullName(), $copy, Outcome::SYNCED, 'mirror update started');
        } catch (ForgeException $e) {
            return new Result($repository->fullName(), $copy, Outcome::FAILED, $e->getMessage());
        }
    }

    public function status(Repository $repository, Target $target, string $name, SyncOptions $options): Result
    {
        if ($options->prefersGit()) {
            return $this->pairSync($repository, $target, $name, $options, true);
        }
        $copy = $target->repository($name);
        try {
            $project = $this->findProject($target->login(), $name);
            if ($project === null) {
                return new Result($repository->fullName(), $copy, Outcome::MISSING, 'no copy at ' . $copy);
            }
            $branch = $this->defaultBranchOf($project) ?? $repository->defaultBranch();
            $mine = $this->copyBranchSha($target->login(), $name, $branch);
            $upstream = $this->source->reader()->branchSha($repository, $branch);
            $inSync = $mine !== null && $mine === $upstream;

            return new Result(
                $repository->fullName(),
                $copy,
                Outcome::OK,
                $inSync
                    ? sprintf('%s in sync at %s', $branch, substr((string) $mine, 0, 10))
                    : sprintf('%s differs: copy %s, source %s (--engine=git counts commits)', $branch, substr($mine ?? 'none', 0, 10), substr($upstream ?? 'none', 0, 10)),
                ['branch' => $branch, 'in_sync' => $inSync, 'copy_sha' => $mine, 'source_sha' => $upstream]
            );
        } catch (ForgeException $e) {
            return new Result($repository->fullName(), $copy, Outcome::FAILED, $e->getMessage());
        } catch (GitHubException $e) {
            if ($e->isRateLimited()) {
                throw $e;
            }

            return new Result($repository->fullName(), $copy, Outcome::FAILED, $e->getMessage());
        }
    }

    public function copyUrl(Target $target, string $name): string
    {
        return $this->projectUrl($target->login(), $name) . '.git';
    }

    /**
     * Whether fork creates a native fork (GitLab, same host as the source) rather than a mirror.
     */
    protected function createsFork(): bool
    {
        return false;
    }

    abstract protected function namespacePattern(): string;

    abstract protected function namespaceExists(string $namespace): bool;

    /**
     * @return array<mixed>|null
     */
    abstract protected function findProject(string $namespace, string $name): ?array;

    /**
     * @param array<mixed> $project
     */
    abstract protected function isCopyOf(array $project, Repository $repository): bool;

    /**
     * @param array<mixed> $project
     */
    abstract protected function isPullMirror(array $project): bool;

    abstract protected function createCopy(Repository $repository, string $namespace, string $name): void;

    /**
     * @param array<mixed> $project
     */
    abstract protected function triggerSync(array $project, string $namespace, string $name): void;

    /**
     * @param array<mixed> $project
     */
    abstract protected function defaultBranchOf(array $project): ?string;

    abstract protected function copyBranchSha(string $namespace, string $name, string $branch): ?string;

    abstract protected function projectUrl(string $namespace, string $name): string;
}
