<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Git;

/**
 * What happened (or would happen) to one branch of a source/copy pair.
 */
final class BranchMove
{
    public const UP_TO_DATE = 'up-to-date';
    public const CREATE = 'create';
    public const FAST_FORWARD = 'fast-forward';
    public const COPY_AHEAD = 'copy-ahead';
    public const PUSH_BACK = 'push-back';
    public const DIVERGED = 'diverged';
    public const OVERWRITE = 'overwrite';
    public const MISSING = 'missing-in-source';

    public function __construct(
        public string $branch,
        public string $action,
        public ?string $source,
        public ?string $copy,
        public int $onlySource = 0,
        public int $onlyCopy = 0,
        public bool $applied = false
    ) {
    }

    public function changes(): bool
    {
        return in_array($this->action, [self::CREATE, self::FAST_FORWARD, self::PUSH_BACK, self::OVERWRITE], true);
    }

    public function describe(): string
    {
        $short = static fn (?string $sha): string => $sha === null ? 'none' : substr($sha, 0, 7);
        switch ($this->action) {
            case self::CREATE:
                return sprintf('%s created at %s', $this->branch, $short($this->source));
            case self::FAST_FORWARD:
                return sprintf('%s %s..%s (+%d)', $this->branch, $short($this->copy), $short($this->source), $this->onlySource);
            case self::PUSH_BACK:
                return sprintf('%s pushed back to the source %s..%s (+%d)', $this->branch, $short($this->source), $short($this->copy), $this->onlyCopy);
            case self::OVERWRITE:
                return sprintf('%s overwritten %s -> %s (dropped %d commits of the copy)', $this->branch, $short($this->copy), $short($this->source), $this->onlyCopy);
            case self::DIVERGED:
                return sprintf('%s diverged: %d commits only in the source, %d only in the copy', $this->branch, $this->onlySource, $this->onlyCopy);
            case self::COPY_AHEAD:
                return sprintf('%s: the copy is %d commits ahead, left alone', $this->branch, $this->onlyCopy);
            case self::MISSING:
                return sprintf('%s does not exist in the source', $this->branch);
            default:
                return sprintf('%s up to date at %s', $this->branch, $short($this->source));
        }
    }

    /**
     * @return array<string, scalar|null>
     */
    public function toArray(): array
    {
        return [
            'branch' => $this->branch,
            'action' => $this->action,
            'source' => $this->source,
            'copy' => $this->copy,
            'only_source' => $this->onlySource,
            'only_copy' => $this->onlyCopy,
            'applied' => $this->applied,
        ];
    }
}
