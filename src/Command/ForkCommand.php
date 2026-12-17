<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Console\UsageException;
use Se7enxweb\ForkExponential\Forge\Forge;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Model\Target;

final class ForkCommand extends RepositoryCommand
{
    public function name(): string
    {
        return 'fork';
    }

    public function summary(): string
    {
        return 'Fork official repositories into an organization or your account (or mirror them to GitLab, Gitea, Forgejo)';
    }

    public function usage(): string
    {
        return 'fork --target=<login> ' . self::SELECTION_USAGE . ' [--source-forge=<forge> --source-url=<url> --source-owner=<owner>] [--forge=<forge> --forge-url=<url>]'
            . ' [--default-branch-only] [--dry-run] [--json]';
    }

    public function options(): array
    {
        return array_merge(parent::options(), ['default-branch-only']);
    }

    protected function validate(Forge $forge, Input $input): void
    {
        if ($input->flag('default-branch-only') && $forge->name() !== 'github') {
            throw new UsageException('--default-branch-only only applies to copies on GitHub; mirrors copy every branch.');
        }
    }

    protected function operation(): string
    {
        return Forge::FORK;
    }

    protected function process(Forge $forge, Repository $repository, Target $target, string $forkName, Input $input): Result
    {
        return $forge->fork($repository, $target, $forkName, $input->flag('dry-run'), $input->flag('default-branch-only'));
    }
}
