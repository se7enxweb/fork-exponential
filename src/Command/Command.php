<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Catalog\Catalog;
use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Console\Output;
use Se7enxweb\ForkExponential\Console\UsageException;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;

abstract class Command
{
    public const SUCCESS = 0;
    public const FAILURE = 1;
    public const USAGE = 2;
    public const AUTH = 3;

    public function __construct(protected Catalog $catalog, protected GitHubApi $api, protected Output $output)
    {
    }

    abstract public function name(): string;

    abstract public function summary(): string;

    abstract public function usage(): string;

    abstract public function execute(Input $input): int;

    /**
     * @return list<Repository>
     */
    protected function selection(Input $input): array
    {
        $selected = $this->catalog->select(
            $input->arguments(),
            $input->listOption('group'),
            $input->flag('all'),
            $input->flag('required'),
            $input->listOption('exclude')
        );
        if ($selected === []) {
            throw new UsageException('Nothing selected: name repositories, or use --group=<groups>, --required or --all.');
        }

        return $selected;
    }

    protected function target(Input $input): string
    {
        $target = $input->option('target');
        if ($target === null || !preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})$/', $target)) {
            throw new UsageException('Give the GitHub organization or user to work on: --target=<login>.');
        }

        return $target;
    }

    protected function forkName(Input $input, Repository $repository): string
    {
        return ($input->option('prefix') ?? '') . $repository->name() . ($input->option('suffix') ?? '');
    }

    /**
     * @param array<mixed> $fork
     */
    protected function isForkOf(array $fork, Repository $repository): bool
    {
        $parent = $fork['parent']['full_name'] ?? null;

        return ($fork['fork'] ?? false) === true
            && is_string($parent)
            && strcasecmp($parent, $repository->fullName()) === 0;
    }

    /**
     * @param list<array<string, mixed>> $results
     */
    protected function finish(Input $input, string $action, array $results): int
    {
        $counts = [];
        foreach ($results as $result) {
            $counts[$result['result']] = ($counts[$result['result']] ?? 0) + 1;
        }
        ksort($counts);
        $failed = $counts['failed'] ?? 0;
        if ($input->flag('json')) {
            $this->output->json([
                'command' => $action,
                'dry_run' => $input->flag('dry-run'),
                'ok' => $failed === 0,
                'counts' => $counts,
                'results' => $results,
            ]);
        } else {
            $parts = [];
            foreach ($counts as $name => $count) {
                $parts[] = $count . ' ' . $name;
            }
            $this->output->line(sprintf('%s: %s %s', $failed === 0 ? 'PASS' : 'FAIL', $action, implode(', ', $parts)));
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param array<string, mixed> $result
     */
    protected function report(Input $input, array $result): void
    {
        if ($input->flag('json')) {
            return;
        }
        $label = [
            'created' => 'PASS',
            'synced' => 'PASS',
            'up-to-date' => 'PASS',
            'ok' => 'PASS',
            'exists' => 'SKIP',
            'missing' => 'SKIP',
            'planned' => 'DRY ',
            'failed' => 'FAIL',
        ][$result['result']] ?? 'INFO';
        $this->output->line(sprintf('%s %s%s', $label, $result['repository'], isset($result['message']) ? ' - ' . $result['message'] : ''));
    }

    protected function requireToken(Input $input): void
    {
        if (!$this->api->hasToken() && !$input->flag('dry-run')) {
            throw new AuthenticationRequired();
        }
    }
}
