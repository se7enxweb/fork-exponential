<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\GitHub;

use Se7enxweb\ForkExponential\Application;
use Se7enxweb\ForkExponential\Http\ConcurrentHttpClient;
use Se7enxweb\ForkExponential\Http\EtagCache;
use Se7enxweb\ForkExponential\Http\HttpClient;
use Se7enxweb\ForkExponential\Http\HttpException;
use Se7enxweb\ForkExponential\Http\MemoryEtagCache;
use Se7enxweb\ForkExponential\Http\Request;
use Se7enxweb\ForkExponential\Http\Response;

/**
 * The few GitHub REST calls the tool needs. Retries and rate-limit waits follow
 * RetryPolicy; reads are conditional (ETag) so repeated checks cost no quota. The token is only ever put in the Authorization header;
 * it never appears in an exception message or in output.
 */
final class GitHubApi
{
    /** @var callable(int): void */
    private $sleeper;

    private RetryPolicy $retry;

    private EtagCache $etags;

    private ?RateLimit $rateLimit = null;

    /** @var array<string, Response> answers fetched ahead by prefetch(), used once */
    private array $prefetched = [];

    /**
     * @param callable(int): void|null $sleeper receives seconds to wait; tests pass a recorder
     */
    public function __construct(
        private HttpClient $http,
        private ?string $token,
        ?RetryPolicy $retry = null,
        ?EtagCache $etags = null,
        ?callable $sleeper = null,
        private string $baseUrl = 'https://api.github.com'
    ) {
        $this->retry = $retry ?? new RetryPolicy();
        $this->etags = $etags ?? new MemoryEtagCache();
        $this->sleeper = $sleeper ?? static function (int $seconds): void {
            sleep($seconds);
        };
    }

    /**
     * The rate limit reported by the last response, if any.
     */
    public function rateLimit(): ?RateLimit
    {
        return $this->rateLimit;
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
        $response = $this->send('GET', self::repositoryPath($owner, $name));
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
     * The authenticated user and the token's scopes (X-OAuth-Scopes; null when GitHub sends none).
     *
     * @return array{0: array<mixed>, 1: list<string>|null}
     */
    public function getAuthenticatedUserAndScopes(): array
    {
        $response = $this->send('GET', '/user');
        $this->assertSuccess($response, 'read the authenticated user');

        return [$response->json(), TokenCheck::parseScopes($response->header('x-oauth-scopes'))];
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
     * Creates an empty public repository in an organization, or in the user's own account when $organization is null.
     *
     * @return array<mixed>
     */
    public function createRepository(?string $organization, string $name, string $description): array
    {
        $response = $this->send(
            'POST',
            $organization === null ? '/user/repos' : '/orgs/' . rawurlencode($organization) . '/repos',
            ['name' => $name, 'description' => $description, 'private' => false]
        );
        $this->assertSuccess($response, 'create repository ' . $name);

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
     * The commit a branch points to, or null when the repository or branch does not exist.
     */
    public function branchSha(string $owner, string $name, string $branch): ?string
    {
        $response = $this->send('GET', sprintf('/repos/%s/%s/branches/%s', rawurlencode($owner), rawurlencode($name), rawurlencode($branch)));
        if ($response->status() === 404) {
            return null;
        }
        $this->assertSuccess($response, 'read branch ' . $branch . ' of ' . $owner . '/' . $name);
        $sha = $response->json()['commit']['sha'] ?? null;

        return is_string($sha) ? $sha : null;
    }

    /**
     * Compares upstream {base} with the fork's {headOwner}:{head}.
     *
     * @return array<mixed>
     */
    public function compare(string $owner, string $name, string $base, string $headOwner, string $head): array
    {
        $response = $this->send('GET', self::comparePath($owner, $name, $base, $headOwner, $head));
        $this->assertSuccess($response, 'compare ' . $owner . '/' . $name);

        return $response->json();
    }

    /**
     * Reads the given repositories concurrently, so the per-repository steps that
     * follow find the answers ready. Does nothing on a transport without concurrency.
     *
     * @param list<array{0: string, 1: string}> $repositories [owner, name] pairs
     */
    public function prefetchRepositories(array $repositories, int $concurrency): void
    {
        $paths = [];
        foreach ($repositories as [$owner, $name]) {
            $paths[] = self::repositoryPath($owner, $name);
        }
        $this->prefetch($paths, $concurrency);
    }

    /**
     * @param list<array{0: string, 1: string, 2: string, 3: string, 4: string}> $comparisons
     *        [owner, name, base, head owner, head] as for compare()
     */
    public function prefetchComparisons(array $comparisons, int $concurrency): void
    {
        $paths = [];
        foreach ($comparisons as [$owner, $name, $base, $headOwner, $head]) {
            $paths[] = self::comparePath($owner, $name, $base, $headOwner, $head);
        }
        $this->prefetch($paths, $concurrency);
    }

    /**
     * Only final answers are kept (200, 304 with a cached body, 404). Anything that
     * would need a retry is left out, and the normal path fetches it again with
     * the full retry policy. Writes are never sent concurrently.
     *
     * @param list<string> $paths
     */
    private function prefetch(array $paths, int $concurrency): void
    {
        if ($concurrency < 2 || count($paths) < 2 || !$this->http instanceof ConcurrentHttpClient) {
            return;
        }
        $requests = [];
        $cached = [];
        foreach ($paths as $i => $path) {
            [$requests[$i], $cached[$i]] = $this->conditional($this->buildRequest('GET', $path, null));
        }
        $this->waitForExhaustedLimit();
        foreach ($this->http->requestMany(array_values($requests), $concurrency) as $i => $response) {
            if ($response instanceof HttpException) {
                continue;
            }
            $this->rateLimit = RateLimit::fromResponse($response) ?? $this->rateLimit;
            $url = $requests[$i]->url();
            if ($response->status() === 304 && $cached[$i] !== null) {
                $this->prefetched[$url] = $cached[$i];
            } elseif ($response->status() === 200 || $response->status() === 404) {
                $this->prefetched[$url] = $response;
                $this->remember($requests[$i], $response);
            }
        }
    }

    private static function repositoryPath(string $owner, string $name): string
    {
        return sprintf('/repos/%s/%s', rawurlencode($owner), rawurlencode($name));
    }

    private static function comparePath(string $owner, string $name, string $base, string $headOwner, string $head): string
    {
        return sprintf(
            '/repos/%s/%s/compare/%s...%s:%s',
            rawurlencode($owner),
            rawurlencode($name),
            rawurlencode($base),
            rawurlencode($headOwner),
            rawurlencode($head)
        );
    }

    /**
     * @param array<mixed>|null $payload
     */
    private function buildRequest(string $method, string $path, ?array $payload): Request
    {
        $headers = [
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent' => 'fork-exponential/' . Application::VERSION,
        ];
        if ($this->hasToken()) {
            $headers['Authorization'] = 'Bearer ' . $this->token;
        }
        $body = null;
        if ($payload !== null) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode($payload, JSON_THROW_ON_ERROR);
        }

        return new Request($method, $this->baseUrl . $path, $headers, $body);
    }

    /**
     * @return array{0: Request, 1: Response|null} the request with If-None-Match, and the cached answer
     */
    private function conditional(Request $request): array
    {
        $cached = $request->isRead() ? $this->etags->get($request->url()) : null;
        $etag = $cached !== null ? $cached->header('etag') : null;

        return [$etag !== null ? $request->withHeader('If-None-Match', $etag) : $request, $etag !== null ? $cached : null];
    }

    private function remember(Request $request, Response $response): void
    {
        if ($request->isRead() && $response->status() === 200 && $response->header('etag') !== null) {
            $this->etags->put($request->url(), $response);
        }
    }

    /**
     * @param array<mixed>|null $payload
     */
    private function send(string $method, string $path, ?array $payload = null): Response
    {
        $request = $this->buildRequest($method, $path, $payload);
        if ($request->isRead() && isset($this->prefetched[$request->url()])) {
            $response = $this->prefetched[$request->url()];
            unset($this->prefetched[$request->url()]);

            return $response;
        }
        [$request, $cached] = $this->conditional($request);

        $attempt = 0;
        while (true) {
            $this->waitForExhaustedLimit();
            try {
                $response = $this->http->request($request->method(), $request->url(), $request->headers(), $request->body());
            } catch (HttpException $e) {
                $wait = $this->retry->delayAfterNetworkError($request, $attempt);
                if ($wait === null) {
                    throw $e;
                }
                ($this->sleeper)($wait);
                $attempt++;
                continue;
            }
            $this->rateLimit = RateLimit::fromResponse($response) ?? $this->rateLimit;
            if ($response->status() === 304 && $cached !== null) {
                return $cached;
            }
            $wait = $this->retry->delayAfterResponse($response, $attempt);
            if ($wait === null) {
                $this->remember($request, $response);

                return $response;
            }
            ($this->sleeper)($wait);
            // The wait above already covered any reset; do not wait for it twice.
            $this->rateLimit = null;
            $attempt++;
        }
    }

    /**
     * When the last response said the window is used up, wait for the reset
     * instead of spending a request on a certain 403.
     */
    private function waitForExhaustedLimit(): void
    {
        $wait = $this->retry->delayBeforeRequest($this->rateLimit);
        if ($wait !== null) {
            ($this->sleeper)($wait);
            $this->rateLimit = null;
        }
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
