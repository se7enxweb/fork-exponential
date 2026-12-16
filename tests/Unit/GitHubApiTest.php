<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;
use Se7enxweb\ForkExponential\GitHub\GitHubException;
use Se7enxweb\ForkExponential\GitHub\TokenResolver;
use Se7enxweb\ForkExponential\Tests\Support\FakeHttpClient;

final class GitHubApiTest extends TestCase
{
    public function testRetriesServerErrorsWithBackoff(): void
    {
        $waits = [];
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 502)
            ->on('GET', '/user', 503)
            ->on('GET', '/user', 200, ['login' => 'me']);
        $api = new GitHubApi($http, 't', 'https://api.github.com', 3, 300, static function (int $s) use (&$waits): void {
            $waits[] = $s;
        });

        self::assertSame('me', $api->getAuthenticatedUser()['login']);
        self::assertSame([1, 2], $waits);
    }

    public function testWaitsForRateLimitReset(): void
    {
        $waits = [];
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 403, ['message' => 'API rate limit exceeded'], [
                'X-RateLimit-Remaining' => '0',
                'X-RateLimit-Reset' => (string) (time() + 10),
            ])
            ->on('GET', '/user', 200, ['login' => 'me']);
        $api = new GitHubApi($http, 't', 'https://api.github.com', 3, 300, static function (int $s) use (&$waits): void {
            $waits[] = $s;
        });

        $api->getAuthenticatedUser();
        self::assertCount(1, $waits);
        self::assertGreaterThanOrEqual(9, $waits[0]);
        self::assertLessThanOrEqual(12, $waits[0]);
    }

    public function testRateLimitBeyondTheLimitFailsFast(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 403, [], ['X-RateLimit-Remaining' => '0', 'X-RateLimit-Reset' => (string) (time() + 3600)]);
        $api = new GitHubApi($http, 't', 'https://api.github.com', 3, 60, static function (): void {
        });

        $this->expectException(GitHubException::class);
        $api->getAuthenticatedUser();
    }

    public function testGivesUpAfterMaxRetries(): void
    {
        $http = (new FakeHttpClient())->on('GET', '/user', 500);
        $api = new GitHubApi($http, 't', 'https://api.github.com', 2, 300, static function (): void {
        });

        try {
            $api->getAuthenticatedUser();
            self::fail('expected an exception');
        } catch (GitHubException $e) {
            self::assertSame(500, $e->status());
        }
        self::assertCount(3, $http->requests);
    }

    public function testTokenResolverOrder(): void
    {
        $env = ['GITHUB_TOKEN' => '', 'GH_TOKEN' => ' from-gh-token '];
        $resolver = new TokenResolver(static fn (string $n) => $env[$n] ?? false, static fn () => 'from-cli');
        self::assertSame('from-gh-token', $resolver->resolve());

        $resolver = new TokenResolver(static fn (string $n) => false, static fn () => 'from-cli');
        self::assertSame('from-cli', $resolver->resolve());

        $resolver = new TokenResolver(static fn (string $n) => false, static fn () => null);
        self::assertNull($resolver->resolve());
    }
}
