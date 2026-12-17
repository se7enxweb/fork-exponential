<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Forge;

use Se7enxweb\ForkExponential\Catalog\Repository;

/**
 * Copies on GitLab (gitlab.com or self-hosted).
 *
 * - Source on the same GitLab host: a GitLab fork (POST /projects/:id/fork).
 * - Any other source (GitHub, another GitLab): a project imported from the
 *   source's git URL with pull mirroring requested. Pull mirroring needs GitLab
 *   Premium or Ultimate; without it the project is a one-time import, and sync
 *   falls back to the git engine (fetch both, push safe moves).
 */
final class GitLabForge extends MirrorForge
{
    public function name(): string
    {
        return 'gitlab';
    }

    protected function createsFork(): bool
    {
        return $this->source->kind() === 'gitlab'
            && strcasecmp($this->source->webBase(), $this->client->baseUrl()) === 0;
    }

    protected function namespacePattern(): string
    {
        return '/^[A-Za-z0-9_.-]+(?:\/[A-Za-z0-9_.-]+)*$/';
    }

    protected function namespaceExists(string $namespace): bool
    {
        return $this->namespaceId($namespace) !== null;
    }

    protected function findProject(string $namespace, string $name): ?array
    {
        return $this->client->json('GET', $this->path($namespace . '/' . $name), 'read ' . $namespace . '/' . $name);
    }

    protected function isCopyOf(array $project, Repository $repository): bool
    {
        if ($this->createsFork()) {
            $parent = $project['forked_from_project']['path_with_namespace'] ?? null;

            return is_string($parent) && strcasecmp($parent, $repository->fullName()) === 0;
        }

        return $this->source->isUrlOf(is_string($project['import_url'] ?? null) ? $project['import_url'] : null, $repository);
    }

    protected function isPullMirror(array $project): bool
    {
        return ($project['mirror'] ?? false) === true;
    }

    protected function createCopy(Repository $repository, string $namespace, string $name): void
    {
        if ($this->createsFork()) {
            $this->client->json('POST', $this->path($repository->fullName()) . '/fork', 'fork ' . $repository->fullName(), [
                'namespace_path' => $namespace,
                'name' => $name,
                'path' => $name,
            ]);

            return;
        }
        $namespaceId = $this->namespaceId($namespace);
        if ($namespaceId === null) {
            throw new ForgeException(sprintf('The GitLab namespace "%s" does not exist.', $namespace), 404);
        }
        $this->client->json('POST', '/api/v4/projects', 'mirror ' . $repository->fullName(), [
            'name' => $name,
            'path' => $name,
            'namespace_id' => $namespaceId,
            'import_url' => $this->source->gitUrl($repository),
            'mirror' => true,
            'visibility' => 'public',
            'description' => $repository->description(),
        ]);
    }

    protected function triggerSync(array $project, string $namespace, string $name): void
    {
        $response = $this->client->send('POST', $this->path($namespace . '/' . $name) . '/mirror/pull');
        if (!$response->isSuccess()) {
            throw new ForgeException(sprintf(
                'HTTP %d; pull mirroring needs GitLab Premium or Ultimate',
                $response->status()
            ), $response->status());
        }
    }

    protected function defaultBranchOf(array $project): ?string
    {
        return is_string($project['default_branch'] ?? null) ? $project['default_branch'] : null;
    }

    protected function copyBranchSha(string $namespace, string $name, string $branch): ?string
    {
        $data = $this->client->json('GET', $this->path($namespace . '/' . $name) . '/repository/branches/' . rawurlencode($branch), 'read branch ' . $branch);
        $sha = $data['commit']['id'] ?? null;

        return is_string($sha) ? $sha : null;
    }

    protected function projectUrl(string $namespace, string $name): string
    {
        return $this->client->baseUrl() . '/' . $namespace . '/' . $name;
    }

    private function namespaceId(string $namespace): ?int
    {
        $data = $this->client->json('GET', '/api/v4/namespaces/' . rawurlencode($namespace), 'read namespace ' . $namespace);

        return isset($data['id']) ? (int) $data['id'] : null;
    }

    private function path(string $fullPath): string
    {
        return '/api/v4/projects/' . rawurlencode($fullPath);
    }
}
