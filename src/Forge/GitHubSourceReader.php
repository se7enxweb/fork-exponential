<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Forge;

use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;

final class GitHubSourceReader implements SourceReader
{
    public function __construct(private GitHubApi $api)
    {
    }

    public function branchSha(Repository $repository, string $branch): ?string
    {
        return $this->api->branchSha($repository->owner(), $repository->name(), $branch);
    }
}
