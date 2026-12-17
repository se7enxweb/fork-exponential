<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Support;

use Se7enxweb\ForkExponential\Git\GitResult;
use Se7enxweb\ForkExponential\Git\GitRunner;

/**
 * Answers git calls from rules (regular expression on the joined arguments) and
 * records every call with its environment. Nothing touches a real repository.
 */
final class FakeGitRunner implements GitRunner
{
    /** @var list<array{0: string, 1: GitResult}> */
    private array $rules = [];

    /** @var list<array{args: list<string>, env: array<string, string>}> */
    public array $calls = [];

    public function __construct(private ?string $version = '2.45.0')
    {
    }

    public function on(string $pattern, int $exitCode = 0, string $stdout = '', string $stderr = ''): self
    {
        array_unshift($this->rules, [$pattern, new GitResult($exitCode, $stdout, $stderr)]);

        return $this;
    }

    /**
     * Refs as `git for-each-ref` prints them after the two fetches.
     *
     * @param array<string, string> $refs e.g. ['source/heads/main' => sha, 'copy/tags/v1' => sha]
     */
    public function refs(array $refs): self
    {
        $lines = [];
        foreach ($refs as $ref => $sha) {
            $lines[] = $sha . ' refs/fetched/' . $ref;
        }

        return $this->on('/ for-each-ref /', 0, implode("\n", $lines) . "\n");
    }

    public function count(string $from, string $to, int $count): self
    {
        return $this->on('/ rev-list --count ' . preg_quote($from . '..' . $to, '/') . '$/', 0, $count . "\n");
    }

    public function run(array $args, array $env = []): GitResult
    {
        $this->calls[] = ['args' => $args, 'env' => $env];
        $joined = ' ' . implode(' ', $args);
        foreach ($this->rules as [$pattern, $result]) {
            if (preg_match($pattern, $joined)) {
                return $result;
            }
        }

        return new GitResult(0);
    }

    public function version(): ?string
    {
        return $this->version;
    }

    /**
     * @return list<list<string>>
     */
    public function pushes(): array
    {
        return array_values(array_map(
            static fn (array $c) => $c['args'],
            array_filter($this->calls, static fn (array $c) => in_array('push', $c['args'], true))
        ));
    }
}
