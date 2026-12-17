<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Forge;

/**
 * Asks the GitLab CLI for the token it keeps for a host
 * (`glab config get token --host <host>`), like `gh auth token` for GitHub.
 */
final class GlabToken
{
    private function __construct()
    {
    }

    public static function read(string $host): ?string
    {
        if ($host === '' || !preg_match('/^[A-Za-z0-9.-]+(?::\d+)?$/', $host)) {
            return null;
        }
        $process = @proc_open(
            ['glab', 'config', 'get', 'token', '--host', $host],
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            return null;
        }
        $out = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        if (proc_close($process) !== 0 || !is_string($out)) {
            return null;
        }
        $token = trim($out);

        return $token === '' ? null : $token;
    }
}
