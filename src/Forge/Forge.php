<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Forge;

use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Model\Target;

/**
 * Where the copies go (the target side). Every forge works with every source
 * (see Source): GitHub to GitHub is a real fork, GitLab to GitLab on one host a
 * GitLab fork, anything else a mirror or a pushed copy. The repository passed in
 * is already the source repository (Source::apply()).
 */
interface Forge
{
    public const FORK = 'fork';
    public const SYNC = 'sync';
    public const STATUS = 'status';

    public function name(): string;

    /**
     * Where the originals are read from.
     */
    public function source(): Source;

    /**
     * Whether a token for this forge is available.
     */
    public function canAuthenticate(): bool;

    /**
     * Checks the account or namespace that receives the copies. With $forWriting,
     * also checks that copies can be created there.
     */
    public function resolveTarget(string $login, bool $forWriting): Target;

    /**
     * The read-only part of an operation for all repositories at once (see RepositoryCommand).
     *
     * @param list<array{0: Repository, 1: string}> $items
     */
    public function prepare(string $operation, array $items, Target $target, int $concurrency): void;

    public function fork(Repository $repository, Target $target, string $name, bool $dryRun, bool $defaultBranchOnly): Result;

    public function sync(Repository $repository, Target $target, string $name, SyncOptions $options): Result;

    public function status(Repository $repository, Target $target, string $name, SyncOptions $options): Result;

    /**
     * The HTTPS git URL of the copy.
     */
    public function copyUrl(Target $target, string $name): string;
}
