<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Forge\Forge;
use Se7enxweb\ForkExponential\Forge\SyncOptions;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Model\Target;

final class StatusCommand extends RepositoryCommand
{
    public function name(): string
    {
        return 'status';
    }

    public function summary(): string
    {
        return 'Show how far each fork is ahead of or behind upstream (or whether each mirror is current)';
    }

    public function usage(): string
    {
        return 'status --target=<login> ' . self::SELECTION_USAGE . ' [--source-forge=<forge> --source-url=<url> --source-owner=<owner>] [--forge=<forge> --forge-url=<url>]'
            . ' [--engine=auto|api|git] [--all-branches] [--json] (read-only)';
    }

    public function options(): array
    {
        return array_merge(parent::options(), ['engine', 'all-branches']);
    }

    protected function validate(Forge $forge, Input $input): void
    {
        new SyncOptions($input->option('engine') ?? 'auto', false, false, false, $input->flag('all-branches'));
    }

    protected function writes(): bool
    {
        return false;
    }

    protected function worksWithoutToken(): bool
    {
        return false;
    }

    protected function operation(): string
    {
        return Forge::STATUS;
    }

    protected function process(Forge $forge, Repository $repository, Target $target, string $forkName, Input $input): Result
    {
        return $forge->status($repository, $target, $forkName, new SyncOptions($input->option('engine') ?? 'auto', false, false, false, $input->flag('all-branches')));
    }
}
