<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;
use Se7enxweb\ForkExponential\GitHub\GitHubException;
use Se7enxweb\ForkExponential\GitHub\RetryPolicy;
use Se7enxweb\ForkExponential\GitHub\TokenProvider;
use Se7enxweb\ForkExponential\Http\HttpException;
use Se7enxweb\ForkExponential\Tests\Support\FakeHttpClient;

final class GitHubApiTest extends TestCase
{
    /** @var list<int> */
    private array $waits = [];

    public function testRetriesServerErrorsWithBackoff(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 502)
            ->on('GET', '/user', 503)
            ->on('GET', '/user', 200, ['login' => 'me']);

        self::assertSame('me', $this->api($http)->getAuthenticatedUser()['login']);
        self::assertSame([1, 2], $this->waits);
    }

    public function testBackoffHasJitterAndACap(): void
    {
        $policy = new RetryPolicy(10, 300, 8, static fn (): float => 1.0);
        $http = (new FakeHttpClient())->on('GET', '/user', 500);
        $api = new GitHubApi($http, 't', $policy, null, function (int $s): void {
            $this->waits[] = $s;
        });

        try {
            $api->getAuthenticatedUser();
        } catch (GitHubException $e) {
        }
        self::assertSame([1, 2, 5, 10, 10, 10, 10, 10, 10, 10], $this->waits);
    }

    public function testWaitsForRateLimitReset(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 403, ['message' => 'API rate limit exceeded'], [
                'X-RateLimit-Remaining' => '0',
                'X-RateLimit-Reset' => (string) (time() + 10),
            ])
            ->on('GET', '/user', 200, ['login' => 'me']);

        $this->api($http)->getAuthenticatedUser();
        self::assertCount(1, $this->waits);
        self::assertGreaterThanOrEqual(9, $this->waits[0]);
        self::assertLessThanOrEqual(12, $this->waits[0]);
    }

    public function testHonorsRetryAfterOnSecondaryRateLimits(): void
    {
        $http = (new FakeHttpClient())
            ->on('POST', '/repos/se7enxweb/x/forks', 403, ['message' => 'secondary rate limit'], ['Retry-After' => '7'])
            ->on('POST', '/repos/se7enxweb/x/forks', 202, ['full_name' => 'me/x']);

        $this->api($http)->createFork('se7enxweb', 'x', null, null, false);
        self::assertSame([7], $this->waits);
    }

    public function testRateLimitBeyondTheLimitFailsFast(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 403, [], ['X-RateLimit-Remaining' => '0', 'X-RateLimit-Reset' => (string) (time() + 3600)]);
        $api = new GitHubApi($http, 't', new RetryPolicy(3, 60), null, static function (): void {
        });

        $this->expectException(GitHubException::class);
        $api->getAuthenticatedUser();
    }

    public function testWaitsBeforeSendingWhenTheWindowIsUsedUp(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 200, ['login' => 'me'], ['X-RateLimit-Remaining' => '0', 'X-RateLimit-Reset' => (string) (time() + 20)]);
        $api = $this->api($http);

        $api->getAuthenticatedUser();
        self::assertSame(0, $api->rateLimit()?->remaining());
        self::assertSame([], $this->waits);
        $api->getAuthenticatedUser();
        self::assertCount(1, $this->waits);
    }

    public function testGivesUpAfterMaxRetries(): void
    {
        $http = (new FakeHttpClient())->on('GET', '/user', 500);
        $api = new GitHubApi($http, 't', new RetryPolicy(2, 300, 30, static fn (): float => 0.0), null, static function (): void {
        });

        try {
            $api->getAuthenticatedUser();
            self::fail('expected an exception');
        } catch (GitHubException $e) {
            self::assertSame(500, $e->status());
        }
        self::assertCount(3, $http->requests);
    }

    public function testRetriesNetworkErrorsOnReadsOnly(): void
    {
        $http = (new FakeHttpClient())
            ->failNext('GET', '/user')
            ->on('GET', '/user', 200, ['login' => 'me'])
            ->failNext('POST', '/repos/se7enxweb/x/forks');
        $api = $this->api($http);

        self::assertSame('me', $api->getAuthenticatedUser()['login']);
        $this->expectException(HttpException::class);
        $api->createFork('se7enxweb', 'x', null, null, false);
    }

    public function testConditionalRequestsReuseTheCachedBody(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/repos/se7enxweb/x', 200, ['name' => 'x'], ['ETag' => '"abc"'])
            ->on('GET', '/repos/se7enxweb/x', 304);
        $api = $this->api($http);

        self::assertSame('x', $api->getRepository('se7enxweb', 'x')['name'] ?? null);
        self::assertSame('x', $api->getRepository('se7enxweb', 'x')['name'] ?? null);
        self::assertArrayNotHasKey('If-None-Match', $http->requests[0]['headers']);
        self::assertSame('"abc"', $http->requests[1]['headers']['If-None-Match']);
    }

    public function testTokenProviderOrder(): void
    {
        $env = ['GITHUB_TOKEN' => '', 'GH_TOKEN' => ' from-gh-token '];
        $provider = new TokenProvider(static fn (string $n) => $env[$n] ?? false, static fn () => 'from-cli');
        self::assertSame('from-gh-token', $provider->resolve());

        $provider = new TokenProvider(static fn (string $n) => false, static fn () => 'from-cli');
        self::assertSame('from-cli', $provider->resolve());

        $provider = new TokenProvider(static fn (string $n) => false, static fn () => null);
        self::assertNull($provider->resolve());
    }

    private function api(FakeHttpClient $http): GitHubApi
    {
        return new GitHubApi($http, 't', new RetryPolicy(3, 300, 30, static fn (): float => 0.0), null, function (int $s): void {
            $this->waits[] = $s;
        });
    }
}
