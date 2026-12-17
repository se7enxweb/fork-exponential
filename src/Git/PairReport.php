<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Git;

use Se7enxweb\ForkExponential\Model\Outcome;
use Se7enxweb\ForkExponential\Model\Result;

final class PairReport
{
    /**
     * @param list<BranchMove> $moves
     */
    public function __construct(private array $moves, private int $tags = 0, private bool $dryRun = false)
    {
    }

    /**
     * @return list<BranchMove>
     */
    public function moves(): array
    {
        return $this->moves;
    }

    public function tags(): int
    {
        return $this->tags;
    }

    public function isDiverged(): bool
    {
        foreach ($this->moves as $move) {
            if ($move->action === BranchMove::DIVERGED) {
                return true;
            }
        }

        return false;
    }

    public function hasChanges(): bool
    {
        foreach ($this->moves as $move) {
            if ($move->changes()) {
                return true;
            }
        }

        return $this->tags > 0;
    }

    /**
     * One Result for the command output: FAILED when a branch diverged (nothing
     * was overwritten), SYNCED/PLANNED when something moved, else UP_TO_DATE.
     * $status turns it into a report (OK) that never fails or claims a change.
     */
    public function toResult(string $repository, string $copy, bool $status = false): Result
    {
        $parts = array_map(static fn (BranchMove $m) => $m->describe(), $this->moves);
        if ($this->tags > 0) {
            $parts[] = sprintf('%d tags %s', $this->tags, $this->dryRun ? 'to copy' : 'copied');
        }
        $message = implode('; ', $parts);
        $details = ['moves' => array_map(static fn (BranchMove $m) => $m->toArray(), $this->moves), 'tags' => $this->tags];
        if ($status) {
            return new Result($repository, $copy, Outcome::OK, $message, $details + ['diverged' => $this->isDiverged()]);
        }
        if ($this->isDiverged()) {
            return new Result(
                $repository,
                $copy,
                Outcome::FAILED,
                $message . '; nothing was overwritten (use --force-with-lease to replace the copy, or --two-way only moves fast-forwards)',
                $details
            );
        }
        if (!$this->hasChanges()) {
            return new Result($repository, $copy, Outcome::UP_TO_DATE, $message, $details);
        }

        return new Result($repository, $copy, $this->dryRun ? Outcome::PLANNED : Outcome::SYNCED, ($this->dryRun ? 'would move: ' : '') . $message, $details);
    }
}
