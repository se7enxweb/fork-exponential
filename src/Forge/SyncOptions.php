<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Forge;

use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Console\UsageException;

/**
 * How sync and status work on a source/copy pair.
 *
 * engine: "api" uses what the forges offer (GitHub merge-upstream and compare,
 * mirror updates); "git" fetches both sides and classifies every branch; "auto"
 * (default) uses the API where there is one and git where there is not, and
 * switches to git when a flag below needs it.
 */
final class SyncOptions
{
    public const ENGINES = ['auto', 'api', 'git'];

    public function __construct(
        public string $engine = 'auto',
        public bool $dryRun = false,
        public bool $twoWay = false,
        public bool $forceWithLease = false,
        public bool $allBranches = false,
        public bool $merge = false
    ) {
        if (!in_array($engine, self::ENGINES, true)) {
            throw new UsageException(sprintf('--engine takes %s.', implode(', ', self::ENGINES)));
        }
        if ($engine === 'api' && $this->needsGit()) {
            throw new UsageException('--two-way, --force-with-lease and --all-branches need --engine=git (or auto).');
        }
        if ($forceWithLease && $merge) {
            throw new UsageException('Choose --force-with-lease (replace the copy) or --merge (merge upstream into it), not both.');
        }
    }

    public static function fromInput(Input $input): self
    {
        return new self(
            $input->option('engine') ?? 'auto',
            $input->flag('dry-run'),
            $input->flag('two-way'),
            $input->flag('force-with-lease'),
            $input->flag('all-branches'),
            $input->flag('merge')
        );
    }

    public function needsGit(): bool
    {
        return $this->twoWay || $this->forceWithLease || $this->allBranches;
    }

    /**
     * Whether git is used even where the forge offers an API.
     */
    public function prefersGit(): bool
    {
        return $this->engine === 'git' || $this->needsGit();
    }
}
