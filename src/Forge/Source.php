<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Forge;

use Se7enxweb\ForkExponential\Catalog\Repository;

/**
 * Where the originals live: GitHub (the official se7enxweb account by default)
 * or a GitLab instance that mirrors them. --source-owner moves the whole list to
 * another account or group, for example to re-sync your own copies.
 */
final class Source
{
    public function __construct(
        private string $kind,
        private string $webBase,
        private ?string $owner,
        private SourceReader $reader
    ) {
        $this->webBase = rtrim($webBase, '/');
    }

    public function kind(): string
    {
        return $this->kind;
    }

    public function isGitHub(): bool
    {
        return $this->kind === 'github';
    }

    public function webBase(): string
    {
        return $this->webBase;
    }

    public function reader(): SourceReader
    {
        return $this->reader;
    }

    /**
     * The catalog entry as it exists at this source (owner replaced when --source-owner is given).
     */
    public function apply(Repository $repository): Repository
    {
        return $this->owner === null ? $repository : $repository->withOwner($this->owner);
    }

    public function gitUrl(Repository $repository): string
    {
        return $this->webBase . '/' . $repository->fullName() . '.git';
    }

    public function webUrl(Repository $repository): string
    {
        return $this->webBase . '/' . $repository->fullName();
    }

    /**
     * Whether a remote URL (import URL, original URL) points at this repository here.
     */
    public function isUrlOf(?string $url, Repository $repository): bool
    {
        if ($url === null) {
            return false;
        }
        $normalized = strtolower((string) preg_replace('/\.git$/', '', rtrim($url, '/')));
        $normalized = (string) preg_replace('#^(https?://)[^@/]+@#', '$1', $normalized);

        return $normalized === strtolower($this->webUrl($repository));
    }
}
