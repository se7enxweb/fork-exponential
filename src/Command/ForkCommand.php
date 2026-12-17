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
use Se7enxweb\ForkExponential\Service\ForkService;
use Se7enxweb\ForkExponential\Service\TargetResolver;

final class ForkCommand extends RepositoryCommand
{
    public function __construct(
        Catalog $catalog,
        GitHubApi $api,
        TargetResolver $targets,
        Output $output,
        private ForkService $service,
        ?Prompt $prompt = null
    ) {
        parent::__construct($catalog, $api, $targets, $output, $prompt);
    }

    public function name(): string
    {
        return 'fork';
    }

    public function summary(): string
    {
        return 'Fork official repositories into an organization or your user account';
    }

    public function usage(): string
    {
        return 'fork --target=<login> ' . self::SELECTION_USAGE . ' [--default-branch-only] [--dry-run] [--json]';
    }

    public function options(): array
    {
        return array_merge(parent::options(), ['default-branch-only']);
    }

    protected function resolveTarget(string $login): Target
    {
        return $this->targets->resolve($login);
    }

    protected function process(Repository $repository, Target $target, string $forkName, Input $input): Result
    {
        return $this->service->fork($repository, $target, $forkName, $input->flag('dry-run'), $input->flag('default-branch-only'));
    }
}
