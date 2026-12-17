<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Forge;

use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\Git\GitException;
use Se7enxweb\ForkExponential\Git\PairOptions;
use Se7enxweb\ForkExponential\Git\PairSync;
use Se7enxweb\ForkExponential\Model\Outcome;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Model\Target;

/**
 * What every forge shares: the source and the git pair engine.
 */
abstract class BaseForge implements Forge
{
    public function __construct(protected Source $source, protected PairSync $pairs)
    {
    }

    public function source(): Source
    {
        return $this->source;
    }

    /**
     * Re-syncs (or, with $statusOnly, only classifies) a source/copy pair with git.
     */
    protected function pairSync(Repository $repository, Target $target, string $name, SyncOptions $options, bool $statusOnly, ?string $note = null): Result
    {
        $copy = $target->repository($name);
        if (!$target->isVerified()) {
            return new Result($repository->fullName(), $copy, Outcome::PLANNED, 'would compare and sync with git');
        }
        if (!$this->pairs->available()) {
            return new Result($repository->fullName(), $copy, Outcome::FAILED, 'this needs the git command line, which was not found');
        }
        try {
            $report = $this->pairs->sync(
                $this->source->gitUrl($repository),
                $this->copyUrl($target, $name),
                new PairOptions(
                    $options->allBranches ? null : [$repository->defaultBranch()],
                    $options->twoWay,
                    $options->forceWithLease,
                    $statusOnly || $options->dryRun,
                    !$statusOnly
                )
            );
        } catch (GitException $e) {
            return new Result($repository->fullName(), $copy, Outcome::FAILED, $e->getMessage());
        }
        $result = $report->toResult($repository->fullName(), $copy, $statusOnly);
        if ($note === null) {
            return $result;
        }

        return new Result($result->repository(), $result->fork(), $result->outcome(), $note . '; ' . $result->message(), $result->details());
    }

    /**
     * Pushes every branch (or only the default one) and all tags into a new, empty copy.
     */
    protected function pushInto(Repository $repository, Target $target, string $name, bool $defaultBranchOnly): Result
    {
        $copy = $target->repository($name);
        try {
            $report = $this->pairs->sync(
                $this->source->gitUrl($repository),
                $this->copyUrl($target, $name),
                new PairOptions($defaultBranchOnly ? [$repository->defaultBranch()] : null)
            );
        } catch (GitException $e) {
            return new Result($repository->fullName(), $copy, Outcome::FAILED, 'created the repository, but the push failed: ' . $e->getMessage());
        }

        return new Result(
            $repository->fullName(),
            $copy,
            Outcome::CREATED,
            sprintf('copied to %s (%d branches, %d tags)', $copy, count($report->moves()), $report->tags())
        );
    }
}
