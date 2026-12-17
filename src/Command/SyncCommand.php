<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Forge\Forge;
use Se7enxweb\ForkExponential\Forge\SyncOptions;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Model\Target;

final class SyncCommand extends RepositoryCommand
{
    public function name(): string
    {
        return 'sync';
    }

    public function summary(): string
    {
        return "Sync each fork's default branch with upstream (or update each mirror)";
    }

    public function usage(): string
    {
        return 'sync --target=<login> ' . self::SELECTION_USAGE . ' [--source-forge=<forge> --source-url=<url> --source-owner=<owner>] [--forge=<forge> --forge-url=<url>]'
            . ' [--engine=auto|api|git] [--all-branches] [--two-way] [--force-with-lease | --merge] [--dry-run] [--json]';
    }

    public function options(): array
    {
        return array_merge(parent::options(), ['engine', 'two-way', 'force-with-lease', 'all-branches', 'merge']);
    }

    protected function validate(Forge $forge, Input $input): void
    {
        SyncOptions::fromInput($input);
    }

    protected function operation(): string
    {
        return Forge::SYNC;
    }

    protected function process(Forge $forge, Repository $repository, Target $target, string $forkName, Input $input): Result
    {
        return $forge->sync($repository, $target, $forkName, SyncOptions::fromInput($input));
    }
}
