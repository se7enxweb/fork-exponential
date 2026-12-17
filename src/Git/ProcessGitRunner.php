<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Git;

/**
 * git through proc_open with an argument list (no shell). Credentials come in
 * through the environment, which other users cannot read, never through the
 * command line, which they can. Prompts are switched off.
 */
final class ProcessGitRunner implements GitRunner
{
    public function run(array $args, array $env = []): GitResult
    {
        $environment = array_merge(self::inherited(), [
            'GIT_TERMINAL_PROMPT' => '0',
            'GIT_ASKPASS' => 'echo',
            'LC_ALL' => 'C',
        ], $env);
        $stderr = tmpfile();
        if ($stderr === false) {
            throw new GitException('Cannot create a temporary file for git.');
        }
        $process = @proc_open(
            array_merge(['git'], $args),
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => $stderr],
            $pipes,
            null,
            $environment
        );
        if (!is_resource($process)) {
            throw new GitException('Cannot run git; is it installed?');
        }
        $stdout = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $code = proc_close($process);
        rewind($stderr);
        $errors = (string) stream_get_contents($stderr);
        fclose($stderr);

        return new GitResult($code, $stdout, $errors);
    }

    public function version(): ?string
    {
        try {
            $result = $this->run(['--version']);
        } catch (GitException $e) {
            return null;
        }

        return $result->isSuccess() && preg_match('/(\d+\.\d+(?:\.\d+)?)/', $result->stdout(), $m) ? $m[1] : null;
    }

    /**
     * @return array<string, string>
     */
    private static function inherited(): array
    {
        $env = [];
        foreach (['PATH', 'HOME', 'TMPDIR', 'HTTPS_PROXY', 'https_proxy', 'NO_PROXY', 'no_proxy', 'GIT_SSL_CAINFO', 'SSL_CERT_FILE'] as $name) {
            $value = getenv($name);
            if (is_string($value)) {
                $env[$name] = $value;
            }
        }

        return $env;
    }
}
