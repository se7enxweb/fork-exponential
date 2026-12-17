<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Forge;

use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\Git\PairSync;

/**
 * Gitea and Forgejo (same API): pull mirrors through POST /repos/migrate, updates
 * through POST /repos/{owner}/{repo}/mirror-sync. Mirrors are read-only there,
 * so the git engine only applies to copies that are not mirrors.
 */
final class GiteaForge extends MirrorForge
{
    public function __construct(Source $source, PairSync $pairs, ForgeClient $client, private string $flavor = 'gitea')
    {
        parent::__construct($source, $pairs, $client);
    }

    public function name(): string
    {
        return $this->flavor;
    }

    protected function namespacePattern(): string
    {
        return '/^[A-Za-z0-9_.-]{1,40}$/';
    }

    protected function namespaceExists(string $namespace): bool
    {
        return $this->client->json('GET', '/api/v1/orgs/' . rawurlencode($namespace), 'read organization ' . $namespace) !== null
            || $this->client->json('GET', '/api/v1/users/' . rawurlencode($namespace), 'read user ' . $namespace) !== null;
    }

    protected function findProject(string $namespace, string $name): ?array
    {
        return $this->client->json('GET', $this->path($namespace, $name), 'read ' . $namespace . '/' . $name);
    }

    protected function isCopyOf(array $project, Repository $repository): bool
    {
        return $this->source->isUrlOf(is_string($project['original_url'] ?? null) ? $project['original_url'] : null, $repository);
    }

    protected function isPullMirror(array $project): bool
    {
        return ($project['mirror'] ?? false) === true;
    }

    protected function createCopy(Repository $repository, string $namespace, string $name): void
    {
        $this->client->json('POST', '/api/v1/repos/migrate', 'mirror ' . $repository->fullName(), [
            'clone_addr' => $this->source->gitUrl($repository),
            'repo_owner' => $namespace,
            'repo_name' => $name,
            'mirror' => true,
            'private' => false,
            'service' => 'git',
            'description' => $repository->description(),
        ]);
    }

    protected function triggerSync(array $project, string $namespace, string $name): void
    {
        $this->client->json('POST', $this->path($namespace, $name) . '/mirror-sync', 'update the mirror ' . $namespace . '/' . $name);
    }

    protected function defaultBranchOf(array $project): ?string
    {
        return is_string($project['default_branch'] ?? null) ? $project['default_branch'] : null;
    }

    protected function copyBranchSha(string $namespace, string $name, string $branch): ?string
    {
        $data = $this->client->json('GET', $this->path($namespace, $name) . '/branches/' . rawurlencode($branch), 'read branch ' . $branch);
        $sha = $data['commit']['id'] ?? null;

        return is_string($sha) ? $sha : null;
    }

    protected function projectUrl(string $namespace, string $name): string
    {
        return $this->client->baseUrl() . '/' . $namespace . '/' . $name;
    }

    private function path(string $namespace, string $name): string
    {
        return '/api/v1/repos/' . rawurlencode($namespace) . '/' . rawurlencode($name);
    }
}
