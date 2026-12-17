<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Git;

/**
 * HTTP credentials for git, one per host, handed to git as
 * `http.<base>/.extraHeader` through GIT_CONFIG_COUNT/KEY/VALUE environment
 * variables (git 2.31+). The header is only sent to URLs under its base.
 */
final class Credentials
{
    /** @var array<string, string> base URL => Authorization header value */
    private array $headers = [];

    /**
     * @param string $user "x-access-token" for GitHub, "oauth2" for GitLab
     */
    public function add(string $baseUrl, string $user, ?string $token): void
    {
        if ($token === null || $token === '') {
            return;
        }
        $this->headers[rtrim($baseUrl, '/') . '/'] = 'Basic ' . base64_encode($user . ':' . $token);
    }

    /**
     * @return array<string, string>
     */
    public function environment(): array
    {
        $env = ['GIT_CONFIG_COUNT' => (string) count($this->headers)];
        $i = 0;
        foreach ($this->headers as $base => $header) {
            $env['GIT_CONFIG_KEY_' . $i] = 'http.' . $base . '.extraHeader';
            $env['GIT_CONFIG_VALUE_' . $i] = 'Authorization: ' . $header;
            $i++;
        }

        return $env;
    }
}
