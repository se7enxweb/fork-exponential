<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Model;

use Se7enxweb\ForkExponential\Catalog\Catalog;
use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Console\UsageException;

/**
 * Which repositories a command works on and how their forks are named.
 */
final class Selection
{
    /**
     * @param list<string> $names
     * @param list<string> $groups
     * @param list<string> $exclude
     */
    public function __construct(
        private array $names = [],
        private array $groups = [],
        private bool $all = false,
        private bool $requiredOnly = false,
        private array $exclude = [],
        private string $prefix = '',
        private string $suffix = ''
    ) {
        foreach ([$prefix, $suffix] as $affix) {
            if ($affix !== '' && !preg_match('/^[A-Za-z0-9._-]+$/', $affix)) {
                throw new UsageException(sprintf('"%s" cannot be part of a repository name.', $affix));
            }
        }
    }

    public static function fromInput(Input $input): self
    {
        return new self(
            $input->arguments(),
            $input->listOption('group'),
            $input->flag('all'),
            $input->flag('required'),
            $input->listOption('exclude'),
            $input->option('prefix') ?? '',
            $input->option('suffix') ?? ''
        );
    }

    public function isEmpty(): bool
    {
        return $this->names === [] && $this->groups === [] && !$this->all && !$this->requiredOnly;
    }

    /**
     * The same selection with groups and flags chosen interactively.
     *
     * @param list<string> $groups
     */
    public function with(array $groups, bool $all, bool $requiredOnly): self
    {
        return new self($this->names, $groups, $all, $requiredOnly, $this->exclude, $this->prefix, $this->suffix);
    }

    /**
     * @return list<Repository>
     */
    public function apply(Catalog $catalog): array
    {
        $selected = $catalog->select($this->names, $this->groups, $this->all, $this->requiredOnly, $this->exclude);
        if ($selected === []) {
            throw new UsageException('Nothing selected: name repositories, or use --group=<groups>, --required or --all.');
        }

        return $selected;
    }

    public function forkName(Repository $repository): string
    {
        return $this->prefix . $repository->name() . $this->suffix;
    }
}
