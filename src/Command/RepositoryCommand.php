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
use Se7enxweb\ForkExponential\Forge\Forge;
use Se7enxweb\ForkExponential\Forge\ForgeSelector;
use Se7enxweb\ForkExponential\ForkExponentialException;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Model\Selection;
use Se7enxweb\ForkExponential\Model\Target;

/**
 * Shared flow of fork, sync and status: select repositories, resolve the target,
 * run one operation per repository, report.
 */
abstract class RepositoryCommand implements Command
{
    public const SELECTION_USAGE = '(<name>... | --group=<groups> | --required | --all) [--exclude=<names>] [--prefix=<p>] [--suffix=<s>]';

    public function __construct(
        protected Catalog $catalog,
        protected ForgeSelector $forges,
        protected Output $output,
        protected ?Prompt $prompt = null
    ) {
    }

    public function options(): array
    {
        return ['target', 'group', 'exclude', 'prefix', 'suffix', 'all', 'required', 'dry-run', 'json', 'concurrency', 'interactive', 'yes', 'forge', 'forge-url', 'source-forge', 'source-url', 'source-owner'];
    }

    final public function execute(Input $input): int
    {
        $login = $input->option('target');
        if ($login === null) {
            throw new UsageException('Give the organization, group or user that holds the copies: --target=<login>.');
        }
        $forge = $this->forges->select($input);
        $this->validate($forge, $input);
        $selection = Selection::fromInput($input);
        $interactive = $input->flag('interactive') && !$input->flag('json');
        $prompt = $interactive ? $this->prompt : null;
        if ($interactive && $prompt === null) {
            throw new UsageException('--interactive needs a terminal.');
        }
        if ($prompt !== null && $selection->isEmpty()) {
            $selection = (new InteractiveSelection($this->catalog, $this->output, $prompt))->choose($selection);
        }
        $repositories = $selection->apply($this->catalog);
        if (!$forge->canAuthenticate() && (!$input->flag('dry-run') || !$this->worksWithoutToken())) {
            throw new AuthenticationRequired($forge->name());
        }
        $target = $forge->resolveTarget($login, $this->operation() === Forge::FORK);
        $concurrency = $input->option('concurrency') ?? '8';
        if (!ctype_digit($concurrency) || (int) $concurrency < 1 || (int) $concurrency > 32) {
            throw new UsageException('--concurrency takes a number from 1 to 32.');
        }
        $items = [];
        foreach ($repositories as $repository) {
            $items[] = [$forge->source()->apply($repository), $selection->forkName($repository)];
        }

        if ($prompt !== null && $this->writes() && !$input->flag('dry-run') && !$input->flag('yes')) {
            $question = sprintf('%s %d repositories into %s?', ucfirst($this->name()), count($repositories), $target->login());
            if (!$prompt->confirm($question)) {
                $this->output->line('Nothing done.');

                return ExitCode::SUCCESS;
            }
        }

        $reporter = new Reporter($this->output, $input->flag('json'));
        try {
            if ($target->isVerified()) {
                $forge->prepare($this->operation(), $items, $target, (int) $concurrency);
            }
            foreach ($items as $i => [$repository, $forkName]) {
                $reporter->progress($i + 1, count($items), $repository->fullName());
                $reporter->add($this->process($forge, $repository, $target, $forkName, $input));
            }
        } catch (ForkExponentialException $e) {
            // Rate limit or network trouble: stop, but still report what was done.
            return $reporter->abort($this->name(), $input->flag('dry-run'), $e);
        }

        return $reporter->finish($this->name(), $input->flag('dry-run'));
    }

    /**
     * Checks command options that depend on the forge, before anything runs.
     */
    protected function validate(Forge $forge, Input $input): void
    {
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

    /**
     * Forge::FORK, Forge::SYNC or Forge::STATUS.
     */
    abstract protected function operation(): string;

    abstract protected function process(Forge $forge, Repository $repository, Target $target, string $forkName, Input $input): Result;
}
