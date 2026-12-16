<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\GitHub;

use Se7enxweb\ForkExponential\Http\HttpClient;
use Se7enxweb\ForkExponential\Http\Response;

/**
 * The few GitHub REST calls the tool needs, with retries on server errors and
 * waits on rate limits. The token is only ever put in the Authorization header;
 * it never appears in an exception message or in output.
 */
final class GitHubApi
{
    /** @var callable(int): void */
    private $sleeper;

    /**
     * @param callable(int): void|null $sleeper receives seconds to wait; tests pass a recorder
     */
    public function __construct(
        private HttpClient $http,
        private ?string $token,
        private string $baseUrl = 'https://api.github.com',
        private int $maxRetries = 3,
        private int $maxRateLimitWait = 300,
        ?callable $sleeper = null
    ) {
        $this->sleeper = $sleeper ?? static function (int $seconds): void {
            sleep($seconds);
        };
    }

    public function hasToken(): bool
    {
        return $this->token !== null && $this->token !== '';
    }

    /**
     * @return array<mixed>|null null when the repository does not exist (or is not visible)
     */
    public function getRepository(string $owner, string $name): ?array
    {
        $response = $this->send('GET', sprintf('/repos/%s/%s', rawurlencode($owner), rawurlencode($name)));
        if ($response->status() === 404) {
            return null;
        }
        $this->assertSuccess($response, 'read repository ' . $owner . '/' . $name);

        return $response->json();
    }

    /**
     * @return array<mixed>
     */
    public function getAuthenticatedUser(): array
    {
        $response = $this->send('GET', '/user');
        $this->assertSuccess($response, 'read the authenticated user');

        return $response->json();
    }

    /**
     * @return array<mixed>|null null when the account does not exist
     */
    public function getAccount(string $login): ?array
    {
        $response = $this->send('GET', '/users/' . rawurlencode($login));
        if ($response->status() === 404) {
            return null;
        }
        $this->assertSuccess($response, 'read account ' . $login);

        return $response->json();
    }

    /**
     * POST /repos/{owner}/{repo}/forks. GitHub creates the fork asynchronously and answers 202.
     *
     * @return array<mixed>
     */
    public function createFork(
        string $owner,
        string $name,
        ?string $organization,
        ?string $forkName,
        bool $defaultBranchOnly
    ): array {
        $payload = ['default_branch_only' => $defaultBranchOnly];
        if ($organization !== null) {
            $payload['organization'] = $organization;
        }
        if ($forkName !== null && $forkName !== $name) {
            $payload['name'] = $forkName;
        }
        $response = $this->send(
            'POST',
            sprintf('/repos/%s/%s/forks', rawurlencode($owner), rawurlencode($name)),
            $payload
        );
        $this->assertSuccess($response, 'fork ' . $owner . '/' . $name);

        return $response->json();
    }

    /**
     * POST /repos/{owner}/{repo}/merge-upstream.
     *
     * @return array<mixed>
     */
    public function mergeUpstream(string $owner, string $name, string $branch): array
    {
        $response = $this->send(
            'POST',
            sprintf('/repos/%s/%s/merge-upstream', rawurlencode($owner), rawurlencode($name)),
            ['branch' => $branch]
        );
        $this->assertSuccess($response, 'sync ' . $owner . '/' . $name);

        return $response->json();
    }

    /**
     * Compares upstream {base} with the fork's {headOwner}:{head}.
     *
     * @return array<mixed>
     */
    public function compare(string $owner, string $name, string $base, string $headOwner, string $head): array
    {
        $response = $this->send('GET', sprintf(
            '/repos/%s/%s/compare/%s...%s:%s',
            rawurlencode($owner),
            rawurlencode($name),
            rawurlencode($base),
            rawurlencode($headOwner),
            rawurlencode($head)
        ));
        $this->assertSuccess($response, 'compare ' . $owner . '/' . $name);

        return $response->json();
    }

    /**
     * @param array<mixed>|null $payload
     */
    private function send(string $method, string $path, ?array $payload = null): Response
    {
        $headers = [
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent' => 'fork-exponential',
        ];
        if ($this->hasToken()) {
            $headers['Authorization'] = 'Bearer ' . $this->token;
        }
        $body = null;
        if ($payload !== null) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode($payload, JSON_THROW_ON_ERROR);
        }

        $attempt = 0;
        while (true) {
            $response = $this->http->request($method, $this->baseUrl . $path, $headers, $body);
            $wait = $this->retryDelay($response, $attempt);
            if ($wait === null || $attempt >= $this->maxRetries) {
                return $response;
            }
            ($this->sleeper)($wait);
            $attempt++;
        }
    }

    /**
     * Seconds to wait before retrying, or null when the response is final.
     */
    private function retryDelay(Response $response, int $attempt): ?int
    {
        $status = $response->status();
        if ($status === 403 || $status === 429) {
            $retryAfter = $response->header('retry-after');
            if ($retryAfter !== null && ctype_digit($retryAfter)) {
                return min((int) $retryAfter, $this->maxRateLimitWait);
            }
            if ($response->header('x-ratelimit-remaining') === '0') {
                $reset = (int) ($response->header('x-ratelimit-reset') ?? '0');
                $wait = max(1, $reset - time() + 1);
                if ($wait > $this->maxRateLimitWait) {
                    throw new GitHubException(sprintf(
                        'GitHub rate limit exhausted; it resets in %d seconds (more than the %d second limit).',
                        $wait,
                        $this->maxRateLimitWait
                    ), $status);
                }

                return $wait;
            }

            return null;
        }
        if ($status >= 500) {
            return 2 ** $attempt;
        }

        return null;
    }

    private function assertSuccess(Response $response, string $action): void
    {
        if ($response->isSuccess()) {
            return;
        }
        $message = $response->json()['message'] ?? '';
        throw new GitHubException(sprintf(
            'Could not %s: HTTP %d%s',
            $action,
            $response->status(),
            is_string($message) && $message !== '' ? ' (' . $message . ')' : ''
        ), $response->status());
    }
}
