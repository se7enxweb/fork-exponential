<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Se7enxweb\ForkExponential\Application;
use Se7enxweb\ForkExponential\Console\Output;
use Se7enxweb\ForkExponential\Http\FileEtagCache;
use Se7enxweb\ForkExponential\Http\Response;
use Se7enxweb\ForkExponential\Tests\Support\FakeHttpClient;
use Se7enxweb\ForkExponential\Tests\Support\Fixtures;

final class PerformanceTest extends TestCase
{
    public function testStatusFetchesForksAndComparisonsInTwoConcurrentBatches(): void
    {
        $http = $this->twoForks();

        [$code, $out] = Fixtures::run($http, ['status', '--group=extensions', '--target=acme', '--json']);

        self::assertSame(0, $code, $out);
        self::assertSame([2, 2], $http->batches);
        self::assertCount(4, $http->requests, 'every answer is used once, nothing is fetched twice');
        $data = json_decode($out, true);
        self::assertSame([3, 1], array_column($data['results'], 'behind_by'));
    }

    public function testConcurrencyOneIsSequential(): void
    {
        $http = $this->twoForks();

        [$code] = Fixtures::run($http, ['status', '--group=extensions', '--target=acme', '--concurrency=1']);

        self::assertSame(0, $code);
        self::assertSame([], $http->batches);
        self::assertCount(4, $http->requests);
    }

    public function testConcurrencyIsBounded(): void
    {
        [$code, , $err] = Fixtures::run(new FakeHttpClient(), ['sync', '--all', '--target=acme', '--concurrency=0']);

        self::assertSame(2, $code);
        self::assertStringContainsString('--concurrency takes a number from 1 to 32', $err);
    }

    public function testForkLooksUpAllTargetsAtOnceButWritesOneByOne(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 200, ['login' => 'me'])
            ->on('GET', '/users/acme', 200, ['login' => 'acme', 'type' => 'Organization'])
            ->on('POST', '/repos/se7enxweb/ezfind/forks', 202, ['full_name' => 'acme/ezfind'])
            ->on('POST', '/repos/se7enxweb/expui/forks', 202, ['full_name' => 'acme/expui']);

        [$code] = Fixtures::run($http, ['fork', '--group=extensions', '--target=acme']);

        self::assertSame(0, $code);
        self::assertSame([2], $http->batches);
        self::assertCount(2, $http->requestsFor('POST'));
    }

    public function testFileCacheKeepsOnlyWhatItNeedsWithPrivatePermissions(): void
    {
        $directory = sys_get_temp_dir() . '/fork-exponential-cache-' . getmypid() . '-' . mt_rand();
        $cache = new FileEtagCache($directory);
        $url = 'https://api.github.com/repos/se7enxweb/x';

        self::assertNull($cache->get($url));
        $cache->put($url, new Response(200, ['ETag' => '"v1"', 'X-OAuth-Scopes' => 'repo', 'Content-Type' => 'application/json'], '{"name":"x"}'));

        $cached = $cache->get($url);
        self::assertNotNull($cached);
        self::assertSame('"v1"', $cached->header('etag'));
        self::assertNull($cached->header('x-oauth-scopes'));
        self::assertSame('x', $cached->json()['name']);
        $files = glob($directory . '/*.json') ?: [];
        self::assertCount(1, $files);
        self::assertSame('0600', substr(sprintf('%o', fileperms($files[0])), -4));
        self::assertSame('0700', substr(sprintf('%o', fileperms($directory)), -4));
    }

    public function testCacheMakesTheNextRunConditional(): void
    {
        $directory = sys_get_temp_dir() . '/fork-exponential-cache-' . getmypid() . '-' . mt_rand();
        $http = (new FakeHttpClient())
            ->on('GET', '/repos/acme/expui', 200, Fixtures::fork('acme', 'expui', 'se7enxweb/expui'), ['ETag' => '"e1"'])
            ->on('GET', '/repos/acme/expui', 304)
            ->on('GET', '/repos/se7enxweb/expui/compare/main...acme:main', 200, ['ahead_by' => 0, 'behind_by' => 0]);
        $args = ['fork-exponential', 'status', 'expui', '--target=acme', '--data=' . Fixtures::catalogFile()];
        $sink = fopen('php://memory', 'w+');
        self::assertIsResource($sink);

        foreach ([1, 2] as $run) {
            $app = new Application($http, static fn () => 't', new Output($sink, $sink), static function (): void {
            }, $directory);
            self::assertSame(0, $app->run($args), 'run ' . $run);
        }
        $reads = array_values(array_filter($http->requests, static fn (array $r) => str_ends_with($r['url'], '/repos/acme/expui')));
        self::assertArrayNotHasKey('If-None-Match', $reads[0]['headers']);
        self::assertSame('"e1"', $reads[1]['headers']['If-None-Match']);
    }

    private function twoForks(): FakeHttpClient
    {
        return (new FakeHttpClient())
            ->on('GET', '/repos/acme/ezfind', 200, Fixtures::fork('acme', 'ezfind', 'se7enxweb/ezfind', 'master'))
            ->on('GET', '/repos/acme/expui', 200, Fixtures::fork('acme', 'expui', 'se7enxweb/expui'))
            ->on('GET', '/repos/se7enxweb/ezfind/compare/master...acme:master', 200, ['ahead_by' => 0, 'behind_by' => 3])
            ->on('GET', '/repos/se7enxweb/expui/compare/main...acme:main', 200, ['ahead_by' => 0, 'behind_by' => 1]);
    }
}
