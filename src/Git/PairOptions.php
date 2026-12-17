<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Git;

final class PairOptions
{
    /**
     * @param list<string>|null $branches null = every branch of the source
     * @param bool $twoWay a copy that is ahead is pushed back to the source
     * @param bool $forceWithLease a diverged copy is overwritten, but only if it still is where it was seen
     */
    public function __construct(
        public ?array $branches,
        public bool $twoWay = false,
        public bool $forceWithLease = false,
        public bool $dryRun = false,
        public bool $tags = true
    ) {
    }
}
