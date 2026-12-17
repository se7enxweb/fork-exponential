<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Catalog;

/**
 * One official repository as listed in data/official-repos.json.
 */
final class Repository
{
    /**
     * @param list<string> $sources
     */
    public function __construct(
        private string $owner,
        private string $name,
        private string $group,
        private string $description,
        private string $defaultBranch,
        private bool $required,
        private array $sources = [],
        private ?string $license = null,
        private ?string $upstream = null
    ) {
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(string $owner, array $data): self
    {
        foreach (['name', 'group', 'description', 'default_branch'] as $key) {
            if (!isset($data[$key]) || !is_string($data[$key]) || $data[$key] === '') {
                throw new CatalogException(sprintf('Repository entry is missing "%s".', $key));
            }
        }
        $sources = [];
        foreach ((array) ($data['sources'] ?? []) as $source) {
            $sources[] = (string) $source;
        }

        return new self(
            $owner,
            $data['name'],
            $data['group'],
            $data['description'],
            $data['default_branch'],
            (bool) ($data['required'] ?? false),
            $sources,
            isset($data['license']) ? (string) $data['license'] : null,
            isset($data['upstream']) ? (string) $data['upstream'] : null
        );
    }

    /**
     * The same repository under another account or group.
     */
    public function withOwner(string $owner): self
    {
        $copy = clone $this;
        $copy->owner = $owner;

        return $copy;
    }

    public function owner(): string
    {
        return $this->owner;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function fullName(): string
    {
        return $this->owner . '/' . $this->name;
    }

    public function group(): string
    {
        return $this->group;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function defaultBranch(): string
    {
        return $this->defaultBranch;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    /**
     * @return list<string>
     */
    public function sources(): array
    {
        return $this->sources;
    }

    /**
     * SPDX identifier as GitHub detects it, "other", or null without a license file.
     */
    public function license(): ?string
    {
        return $this->license;
    }

    /**
     * The repository this one was forked from ("owner/name"), if any.
     */
    public function upstream(): ?string
    {
        return $this->upstream;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'full_name' => $this->fullName(),
            'group' => $this->group,
            'description' => $this->description,
            'default_branch' => $this->defaultBranch,
            'required' => $this->required,
            'license' => $this->license,
            'upstream' => $this->upstream,
            'url' => 'https://github.com/' . $this->fullName(),
        ];
    }
}
