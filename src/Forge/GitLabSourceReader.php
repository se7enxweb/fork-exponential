<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Forge;

use Se7enxweb\ForkExponential\Catalog\Repository;

final class GitLabSourceReader implements SourceReader
{
    public function __construct(private ForgeClient $client)
    {
    }

    public function branchSha(Repository $repository, string $branch): ?string
    {
        $data = $this->client->json(
            'GET',
            '/api/v4/projects/' . rawurlencode($repository->fullName()) . '/repository/branches/' . rawurlencode($branch),
            'read branch ' . $branch . ' of ' . $repository->fullName()
        );
        $sha = $data['commit']['id'] ?? null;

        return is_string($sha) ? $sha : null;
    }
}
