<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Catalog\Catalog;
use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Console\Output;
use Se7enxweb\ForkExponential\Console\Prompt;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Model\Target;
use Se7enxweb\ForkExponential\Service\SyncService;
use Se7enxweb\ForkExponential\Service\TargetResolver;

final class SyncCommand extends RepositoryCommand
{
    public function __construct(
        Catalog $catalog,
        GitHubApi $api,
        TargetResolver $targets,
        Output $output,
        private SyncService $service,
        ?Prompt $prompt = null
    ) {
        parent::__construct($catalog, $api, $targets, $output, $prompt);
    }

    public function name(): string
    {
        return 'sync';
    }

    public function summary(): string
    {
        return "Sync each fork's default branch with upstream (merge-upstream)";
    }

    public function usage(): string
    {
        return 'sync --target=<login> ' . self::SELECTION_USAGE . ' [--dry-run] [--json]';
    }

    protected function process(Repository $repository, Target $target, string $forkName, Input $input): Result
    {
        return $this->service->sync($repository, $target, $forkName, $input->flag('dry-run'));
    }
}
