<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Catalog\Catalog;
use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Console\InteractiveSelection;
use Se7enxweb\ForkExponential\Console\Output;
use Se7enxweb\ForkExponential\Console\Prompt;
use Se7enxweb\ForkExponential\Console\Reporter;
use Se7enxweb\ForkExponential\Console\UsageException;
use Se7enxweb\ForkExponential\ExitCode;
use Se7enxweb\ForkExponential\ForkExponentialException;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Model\Selection;
use Se7enxweb\ForkExponential\Model\Target;
use Se7enxweb\ForkExponential\Service\TargetResolver;

/**
 * Shared flow of fork, sync and status: select repositories, resolve the target,
 * run one operation per repository, report.
 */
abstract class RepositoryCommand implements Command
{
    public const SELECTION_USAGE = '(<name>... | --group=<groups> | --required | --all) [--exclude=<names>] [--prefix=<p>] [--suffix=<s>]';

    public function __construct(
        protected Catalog $catalog,
        protected GitHubApi $api,
        protected TargetResolver $targets,
        protected Output $output,
        protected ?Prompt $prompt = null
    ) {
    }

    public function options(): array
    {
        return ['target', 'group', 'exclude', 'prefix', 'suffix', 'all', 'required', 'dry-run', 'json', 'concurrency', 'interactive', 'yes'];
    }

    final public function execute(Input $input): int
    {
        $login = $input->option('target');
        if ($login === null) {
            throw new UsageException('Give the GitHub organization or user to work on: --target=<login>.');
        }
        $selection = Selection::fromInput($input);
        $interactive = $input->flag('interactive') && !$input->flag('json');
        if ($interactive && $this->prompt === null) {
            throw new UsageException('--interactive needs a terminal.');
        }
        if ($interactive && $selection->isEmpty() && $this->prompt !== null) {
            $selection = (new InteractiveSelection($this->catalog, $this->output, $this->prompt))->choose($selection);
        }
        $repositories = $selection->apply($this->catalog);
        if (!$this->api->hasToken() && (!$input->flag('dry-run') || !$this->worksWithoutToken())) {
            throw new AuthenticationRequired();
        }
        $target = $this->resolveTarget($login);
        $concurrency = $input->option('concurrency') ?? '8';
        if (!ctype_digit($concurrency) || (int) $concurrency < 1 || (int) $concurrency > 32) {
            throw new UsageException('--concurrency takes a number from 1 to 32.');
        }
        $items = [];
        foreach ($repositories as $repository) {
            $items[] = [$repository, $selection->forkName($repository)];
        }

        if ($interactive && $this->prompt !== null && $this->writes() && !$input->flag('dry-run') && !$input->flag('yes')) {
            $question = sprintf('%s %d repositories into %s?', ucfirst($this->name()), count($repositories), $target->login());
            if (!$this->prompt->confirm($question)) {
                $this->output->line('Nothing done.');

                return ExitCode::SUCCESS;
            }
        }

        $reporter = new Reporter($this->output, $input->flag('json'));
        try {
            if ($target->isVerified()) {
                $this->prepare($items, $target, (int) $concurrency);
            }
            foreach ($items as $i => [$repository, $forkName]) {
                $reporter->progress($i + 1, count($items), $repository->fullName());
                $reporter->add($this->process($repository, $target, $forkName, $input));
            }
        } catch (ForkExponentialException $e) {
            // Rate limit or network trouble: stop, but still report what was done.
            return $reporter->abort($this->name(), $input->flag('dry-run'), $e);
        }

        return $reporter->finish($this->name(), $input->flag('dry-run'));
    }

    protected function resolveTarget(string $login): Target
    {
        return $this->targets->resolveForReading($login);
    }

    /**
     * Runs the read-only part of the work for all repositories at once, before
     * the one-by-one loop. Default: look up every fork concurrently.
     *
     * @param list<array{0: Repository, 1: string}> $items
     */
    protected function prepare(array $items, Target $target, int $concurrency): void
    {
        $pairs = [];
        foreach ($items as [, $forkName]) {
            $pairs[] = [$target->login(), $forkName];
        }
        $this->api->prefetchRepositories($pairs, $concurrency);
    }

    /**
     * Whether the command changes anything on GitHub (asks for confirmation with --interactive).
     */
    protected function writes(): bool
    {
        return true;
    }

    /**
     * Whether --dry-run can plan without a token.
     */
    protected function worksWithoutToken(): bool
    {
        return true;
    }

    abstract protected function process(Repository $repository, Target $target, string $forkName, Input $input): Result;
}
