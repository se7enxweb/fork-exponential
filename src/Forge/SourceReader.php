<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Forge;

use Se7enxweb\ForkExponential\Catalog\Repository;

/**
 * Reads branch heads of the originals, for status without git.
 */
interface SourceReader
{
    public function branchSha(Repository $repository, string $branch): ?string;
}
