<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Catalog;

/**
 * The list of official repositories, loaded from data/official-repos.json.
 */
final class Catalog
{
    /**
     * @param list<string> $groups
     * @param list<Repository> $repositories
     */
    public function __construct(private string $owner, private array $groups, private array $repositories)
    {
    }

    public static function defaultPath(): string
    {
        return dirname(__DIR__, 2) . '/data/official-repos.json';
    }

    public static function fromFile(string $path): self
    {
        $json = @file_get_contents($path);
        if ($json === false) {
            throw new CatalogException(sprintf('Cannot read the repository list %s.', $path));
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            throw new CatalogException(sprintf('The repository list %s is not valid JSON.', $path));
        }

        return self::fromArray($data);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $owner = $data['owner'] ?? null;
        if (!is_string($owner) || $owner === '') {
            throw new CatalogException('The repository list has no "owner".');
        }
        $groups = [];
        foreach ((array) ($data['groups'] ?? []) as $group) {
            $groups[] = (string) $group;
        }
        $repositories = [];
        $seen = [];
        foreach ((array) ($data['repositories'] ?? []) as $entry) {
            $repository = Repository::fromArray($owner, (array) $entry);
            if (!in_array($repository->group(), $groups, true)) {
                throw new CatalogException(sprintf(
                    'Repository %s has the unknown group "%s".',
                    $repository->name(),
                    $repository->group()
                ));
            }
            if (isset($seen[strtolower($repository->name())])) {
                throw new CatalogException(sprintf('Repository %s is listed twice.', $repository->name()));
            }
            $seen[strtolower($repository->name())] = true;
            $repositories[] = $repository;
        }

        return new self($owner, $groups, $repositories);
    }

    public function owner(): string
    {
        return $this->owner;
    }

    /**
     * @return list<string>
     */
    public function groups(): array
    {
        return $this->groups;
    }

    /**
     * @return list<Repository>
     */
    public function all(): array
    {
        return $this->repositories;
    }

    /**
     * Selects repositories by name and/or group. With neither, nothing is selected
     * unless $all is true: forking everything must be asked for explicitly.
     *
     * @param list<string> $names
     * @param list<string> $groups
     * @param list<string> $exclude
     *
     * @return list<Repository>
     */
    public function select(array $names, array $groups, bool $all, bool $requiredOnly = false, array $exclude = []): array
    {
        foreach ($groups as $group) {
            if (!in_array($group, $this->groups, true)) {
                throw new CatalogException(sprintf(
                    'Unknown group "%s". Groups: %s.',
                    $group,
                    implode(', ', $this->groups)
                ));
            }
        }
        $byName = [];
        foreach ($this->repositories as $repository) {
            $byName[strtolower($repository->name())] = $repository;
        }
        foreach ($names as $name) {
            if (!isset($byName[strtolower($name)])) {
                throw new CatalogException(sprintf('"%s" is not an official repository (see `fork-exponential list`).', $name));
            }
        }
        $wanted = array_map('strtolower', $names);
        $skip = array_map('strtolower', $exclude);

        $selected = [];
        foreach ($this->repositories as $repository) {
            $key = strtolower($repository->name());
            $match = $all
                || in_array($key, $wanted, true)
                || in_array($repository->group(), $groups, true)
                || ($requiredOnly && $names === [] && $groups === []);
            if (!$match || in_array($key, $skip, true)) {
                continue;
            }
            if ($requiredOnly && !$repository->isRequired()) {
                continue;
            }
            $selected[] = $repository;
        }

        return $selected;
    }
}
