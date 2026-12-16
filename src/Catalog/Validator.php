<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Catalog;

/**
 * Checks a decoded repository list against data/official-repos.schema.json and
 * the two rules JSON Schema cannot express (known group, unique name).
 *
 * Hand-written so the runtime stays free of dependencies; the test suite checks
 * the bundled list with a real JSON Schema validator as well.
 */
final class Validator
{
    public const VERSION = 1;

    private const LOGIN = '/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})$/';
    private const GROUP = '/^[a-z][a-z0-9-]*$/';
    private const NAME = '/^[A-Za-z0-9._-]{1,100}$/';
    private const BRANCH = '/^[^\s~^:?*\[\\\\]{1,255}$/';
    private const UPSTREAM = '/^[A-Za-z0-9-]+\/[A-Za-z0-9._-]+$/';
    private const SOURCES = [
        'kernel',
        'kernel-composer-require',
        'official-status-supported',
        'client-list',
        'client-family',
        'expcomponents',
        'curated',
    ];
    private const TOP_KEYS = ['$schema', 'version', 'owner', 'groups', 'repositories'];
    private const REPOSITORY_KEYS = ['name', 'group', 'description', 'default_branch', 'required', 'license', 'upstream', 'sources'];

    /**
     * @param mixed $data
     *
     * @return list<string> errors as "<JSON pointer>: <message>"; empty when valid
     */
    public function validate($data): array
    {
        if (!is_array($data) || ($data !== [] && self::isList($data))) {
            return ['/: must be an object'];
        }
        $errors = [];
        foreach (array_diff(array_keys($data), self::TOP_KEYS) as $key) {
            $errors[] = sprintf('/%s: unknown property', $key);
        }
        if (($data['version'] ?? null) !== self::VERSION) {
            $errors[] = sprintf('/version: must be %d', self::VERSION);
        }
        if (!is_string($data['owner'] ?? null) || !preg_match(self::LOGIN, $data['owner'])) {
            $errors[] = '/owner: must be a GitHub login';
        }

        $groups = $data['groups'] ?? null;
        if (!is_array($groups) || $groups === [] || !self::isList($groups)) {
            $errors[] = '/groups: must be a non-empty array';
            $groups = [];
        }
        foreach ($groups as $i => $group) {
            if (!is_string($group) || !preg_match(self::GROUP, $group)) {
                $errors[] = sprintf('/groups/%d: must be a lower-case identifier', $i);
            }
        }
        if (count($groups) !== count(array_unique($groups, SORT_REGULAR))) {
            $errors[] = '/groups: must not repeat a group';
        }

        $repositories = $data['repositories'] ?? null;
        if (!is_array($repositories) || !self::isList($repositories)) {
            $errors[] = '/repositories: must be an array';

            return $errors;
        }
        $seen = [];
        foreach ($repositories as $i => $entry) {
            $path = '/repositories/' . $i;
            if (!is_array($entry) || ($entry !== [] && self::isList($entry))) {
                $errors[] = $path . ': must be an object';
                continue;
            }
            foreach ($this->validateRepository($entry, $groups) as $error) {
                $errors[] = $path . $error;
            }
            if (is_string($entry['name'] ?? null)) {
                $key = strtolower($entry['name']);
                if (isset($seen[$key])) {
                    $errors[] = sprintf('%s/name: "%s" is already listed at /repositories/%d', $path, $entry['name'], $seen[$key]);
                }
                $seen[$key] = $i;
            }
        }

        return $errors;
    }

    /**
     * @param array<mixed> $entry
     * @param array<mixed> $groups
     *
     * @return list<string>
     */
    private function validateRepository(array $entry, array $groups): array
    {
        $errors = [];
        foreach (array_diff(array_keys($entry), self::REPOSITORY_KEYS) as $key) {
            $errors[] = sprintf('/%s: unknown property', $key);
        }
        if (!is_string($entry['name'] ?? null) || !preg_match(self::NAME, $entry['name'])) {
            $errors[] = '/name: must be a repository name';
        }
        $group = $entry['group'] ?? null;
        if (!is_string($group) || !in_array($group, $groups, true)) {
            $errors[] = '/group: must be one of /groups';
        }
        $description = $entry['description'] ?? null;
        if (!is_string($description) || $description === '' || mb_strlen($description) > 400) {
            $errors[] = '/description: must be 1 to 400 characters';
        } elseif (preg_match('/[\x00-\x1F\x7F]/', $description)) {
            $errors[] = '/description: must not contain control characters';
        }
        if (!is_string($entry['default_branch'] ?? null) || !preg_match(self::BRANCH, $entry['default_branch'])) {
            $errors[] = '/default_branch: must be a branch name';
        }
        if (!is_bool($entry['required'] ?? null)) {
            $errors[] = '/required: must be true or false';
        }
        if (array_key_exists('license', $entry) && $entry['license'] !== null && !is_string($entry['license'])) {
            $errors[] = '/license: must be a string or null';
        }
        if (array_key_exists('upstream', $entry) && $entry['upstream'] !== null
            && (!is_string($entry['upstream']) || !preg_match(self::UPSTREAM, $entry['upstream']))) {
            $errors[] = '/upstream: must be "owner/name" or null';
        }
        if (array_key_exists('sources', $entry)) {
            $sources = $entry['sources'];
            if (!is_array($sources) || !self::isList($sources)) {
                $errors[] = '/sources: must be an array';
            } else {
                foreach ($sources as $j => $source) {
                    if (!in_array($source, self::SOURCES, true)) {
                        $errors[] = sprintf('/sources/%d: unknown source', $j);
                    }
                }
                if (count($sources) !== count(array_unique($sources, SORT_REGULAR))) {
                    $errors[] = '/sources: must not repeat a source';
                }
            }
        }

        return $errors;
    }

    /**
     * array_is_list() for PHP 8.0.
     *
     * @param array<mixed> $value
     */
    private static function isList(array $value): bool
    {
        return $value === [] || array_keys($value) === range(0, count($value) - 1);
    }
}
