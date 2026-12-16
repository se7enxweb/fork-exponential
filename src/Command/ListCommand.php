<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Console\Input;

final class ListCommand extends Command
{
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
        return 'list [--group=<groups>] [--required] [--json]';
    }

    public function execute(Input $input): int
    {
        $groups = $input->listOption('group');
        $repositories = $groups === [] && !$input->flag('required')
            ? $this->catalog->all()
            : $this->catalog->select([], $groups, $groups === [], $input->flag('required'));

        if ($input->flag('json')) {
            $this->output->json(array_map(static fn ($r) => $r->toArray(), $repositories));

            return self::SUCCESS;
        }

        $current = null;
        foreach ($repositories as $repository) {
            if ($repository->group() !== $current) {
                $current = $repository->group();
                $this->output->line(($current === $repositories[0]->group() ? '' : PHP_EOL) . '[' . $current . ']');
            }
            $this->output->line(sprintf(
                '  %-48s %s%s',
                $repository->fullName(),
                $repository->isRequired() ? '(required) ' : '',
                $repository->description()
            ));
        }
        $this->output->line(PHP_EOL . count($repositories) . ' repositories');

        return self::SUCCESS;
    }
}
