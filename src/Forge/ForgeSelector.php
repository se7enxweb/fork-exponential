<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Forge;

use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Console\UsageException;

/**
 * Picks the source (--source-forge, --source-url, --source-owner) and the target
 * forge (--forge, --forge-url). Both are built lazily, so a GitHub-only run never
 * reads GitLab or Gitea settings.
 */
final class ForgeSelector
{
    public const DEFAULT_URLS = ['gitlab' => 'https://gitlab.com'];
    public const SOURCE_KINDS = ['github', 'gitlab'];

    /**
     * @param array<string, callable(?string, Source): Forge> $factories target forge name => factory(base URL, source)
     * @param array<string, callable(?string, ?string): Source> $sources source kind => factory(base URL, owner override)
     */
    public function __construct(private array $factories, private array $sources)
    {
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->factories);
    }

    public function select(Input $input): Forge
    {
        $source = $this->source($input);
        $name = $input->option('forge') ?? 'github';
        if (!isset($this->factories[$name])) {
            throw new UsageException(sprintf('Unknown forge "%s". Forges: %s.', $name, implode(', ', $this->names())));
        }

        return ($this->factories[$name])(self::url($name, $input->option('forge-url'), '--forge-url'), $source);
    }

    public function source(Input $input): Source
    {
        $kind = $input->option('source-forge') ?? 'github';
        if (!isset($this->sources[$kind])) {
            throw new UsageException(sprintf('--source-forge takes %s.', implode(' or ', array_keys($this->sources))));
        }
        $owner = $input->option('source-owner');
        if ($owner !== null && !preg_match('/^[A-Za-z0-9_.-]+(?:\/[A-Za-z0-9_.-]+)*$/', $owner)) {
            throw new UsageException(sprintf('"%s" is not a valid --source-owner.', $owner));
        }

        return ($this->sources[$kind])(self::url($kind, $input->option('source-url'), '--source-url'), $owner);
    }

    private static function url(string $kind, ?string $url, string $option): ?string
    {
        if ($kind === 'github') {
            if ($url !== null) {
                throw new UsageException($option . ' is for GitLab, Gitea or Forgejo; GitHub is always github.com.');
            }

            return null;
        }
        $url ??= self::DEFAULT_URLS[$kind] ?? null;
        if ($url === null) {
            throw new UsageException(sprintf('%s needs %s=<https://your-%s-host>.', $kind, $option, $kind));
        }

        return self::validateUrl($url, $option);
    }

    /**
     * HTTPS only (the token travels with every request); plain HTTP only for a local test instance.
     */
    public static function validateUrl(string $url, string $option = '--forge-url'): string
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        $local = in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true);
        if ($host === '' || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || !($scheme === 'https' || ($scheme === 'http' && $local))) {
            throw new UsageException(sprintf(
                '%s must be an https:// address without credentials, query or fragment (got "%s").',
                $option,
                $url
            ));
        }

        return rtrim($url, '/');
    }
}
