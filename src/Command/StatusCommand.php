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
use Se7enxweb\ForkExponential\Service\StatusService;
use Se7enxweb\ForkExponential\Service\TargetResolver;

final class StatusCommand extends RepositoryCommand
{
    public function __construct(
        Catalog $catalog,
        GitHubApi $api,
        TargetResolver $targets,
        Output $output,
        private StatusService $service,
        ?Prompt $prompt = null
    ) {
        parent::__construct($catalog, $api, $targets, $output, $prompt);
    }

    public function name(): string
    {
        return 'status';
    }

    public function summary(): string
    {
        return 'Show how far each fork is ahead of or behind upstream';
    }

    public function usage(): string
    {
        return 'status --target=<login> ' . self::SELECTION_USAGE . ' [--json] (read-only; --dry-run is accepted and changes nothing)';
    }

    protected function prepare(array $items, Target $target, int $concurrency): void
    {
        parent::prepare($items, $target, $concurrency);
        $this->service->prepare($items, $target, $concurrency);
    }

    protected function writes(): bool
    {
        return false;
    }

    protected function worksWithoutToken(): bool
    {
        return false;
    }

    protected function process(Repository $repository, Target $target, string $forkName, Input $input): Result
    {
        return $this->service->status($repository, $target, $forkName);
    }
}
