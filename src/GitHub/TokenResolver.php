<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\GitHub;

/**
 * Finds a GitHub token: GITHUB_TOKEN, then GH_TOKEN, then `gh auth token`.
 * The token is returned to the caller only; nothing here prints or logs it.
 */
final class TokenResolver
{
    /** @var callable(string): (string|false) */
    private $env;

    /** @var callable(): ?string */
    private $ghCli;

    /**
     * @param callable(string): (string|false)|null $env
     * @param callable(): ?string|null $ghCli
     */
    public function __construct(?callable $env = null, ?callable $ghCli = null)
    {
        $this->env = $env ?? static fn (string $name) => getenv($name);
        $this->ghCli = $ghCli ?? [self::class, 'fromGhCli'];
    }

    public function resolve(): ?string
    {
        foreach (['GITHUB_TOKEN', 'GH_TOKEN'] as $name) {
            $value = ($this->env)($name);
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return ($this->ghCli)();
    }

    public static function fromGhCli(): ?string
    {
        $process = @proc_open(
            ['gh', 'auth', 'token'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            return null;
        }
        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($process) !== 0 || !is_string($out)) {
            return null;
        }
        $token = trim($out);

        return $token === '' ? null : $token;
    }
}
