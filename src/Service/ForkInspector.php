<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Service;

use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;

/**
 * Looks up the fork of an official repository in the target account.
 */
final class ForkInspector
{
    public const NONE = 'none';
    public const FORK = 'fork';
    public const OTHER = 'other';

    public function __construct(private GitHubApi $api)
    {
    }

    /**
     * @return array{0: string, 1: array<mixed>|null} [NONE|FORK|OTHER, repository data]
     */
    public function inspect(Repository $repository, string $owner, string $name): array
    {
        $data = $this->api->getRepository($owner, $name);
        if ($data === null) {
            return [self::NONE, null];
        }

        return [self::isForkOf($data, $repository) ? self::FORK : self::OTHER, $data];
    }

    /**
     * @param array<mixed> $data
     */
    public static function isForkOf(array $data, Repository $repository): bool
    {
        $parent = $data['parent']['full_name'] ?? null;

        return ($data['fork'] ?? false) === true
            && is_string($parent)
            && strcasecmp($parent, $repository->fullName()) === 0;
    }
}
