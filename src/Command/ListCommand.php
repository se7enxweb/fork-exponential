<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Catalog\Catalog;
use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Console\Output;
use Se7enxweb\ForkExponential\ExitCode;

final class ListCommand implements Command
{
    public function __construct(private Catalog $catalog, private Output $output)
    {
    }

    public function name(): string
    {
        return 'list';
    }

    public function summary(): string
    {
        return 'List the official repositories';
    }

    public function usage(): string
    {
        return 'list [--group=<groups>] [--required] [--json | --names | --groups]';
    }

    public function options(): array
    {
        return ['group', 'required', 'json', 'names', 'groups'];
    }

    public function execute(Input $input): int
    {
        if ($input->flag('groups')) {
            $this->output->line(implode("\n", $this->catalog->groups()));

            return ExitCode::SUCCESS;
        }
        $groups = $input->listOption('group');
        $repositories = $this->catalog->select([], $groups, $groups === [], $input->flag('required'));

        if ($input->flag('names')) {
            foreach ($repositories as $repository) {
                $this->output->line($repository->name());
            }

            return ExitCode::SUCCESS;
        }
        if ($input->flag('json')) {
            $this->output->json(array_map(static fn (Repository $r) => $r->toArray(), $repositories));

            return ExitCode::SUCCESS;
        }

        $current = null;
        foreach ($repositories as $repository) {
            if ($repository->group() !== $current) {
                $this->output->line(($current === null ? '' : PHP_EOL) . $this->output->color('[' . $repository->group() . ']', 'bold'));
                $current = $repository->group();
            }
            $this->output->line(sprintf(
                '  %-48s %s%s',
                $repository->fullName(),
                $repository->isRequired() ? $this->output->color('(required) ', 'cyan') : '',
                $repository->description()
            ));
        }
        $this->output->line(PHP_EOL . count($repositories) . ' repositories');

        return ExitCode::SUCCESS;
    }
}
