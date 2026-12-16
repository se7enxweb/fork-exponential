<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Se7enxweb\ForkExponential\Application;
use Se7enxweb\ForkExponential\Console\Output;
use Se7enxweb\ForkExponential\Console\Redactor;
use Se7enxweb\ForkExponential\Http\HttpClient;
use Se7enxweb\ForkExponential\Http\Response;
use Se7enxweb\ForkExponential\Tests\Support\FakeHttpClient;
use Se7enxweb\ForkExponential\Tests\Support\Fixtures;

final class ErrorHandlingTest extends TestCase
{
    private const TOKEN = 'ghp_abcdefghijklmnopqrstuvwxyz0123456789';

    public function testUnknownOptionsAreRejectedWithASuggestion(): void
    {
        [$code, , $err] = Fixtures::run(new FakeHttpClient(), ['fork', 'expui', '--targt=acme']);

        self::assertSame(2, $code);
        self::assertStringContainsString('Unknown option --targt (did you mean --target?)', $err);
    }

    public function testOptionsOfOtherCommandsAreRejected(): void
    {
        [$code, , $err] = Fixtures::run(new FakeHttpClient(), ['list', '--target=acme']);

        self::assertSame(2, $code);
        self::assertStringContainsString('Unknown option --target', $err);
    }

    public function testErrorsAreJsonInJsonMode(): void
    {
        [$code, $out, $err] = Fixtures::run(new FakeHttpClient(), ['frobnicate', '--json']);

        self::assertSame(2, $code);
        self::assertSame('', $err);
        $data = json_decode($out, true);
        self::assertFalse($data['ok']);
        self::assertSame('usage', $data['error']['type']);
        self::assertSame(2, $data['error']['exit_code']);
    }

    public function testExhaustedRateLimitStopsTheRunWithExitCode4(): void
    {
        $http = $this->orgTarget()
            ->on('GET', '/repos/acme/ezfind', 403, ['message' => 'rate limit'], [
                'X-RateLimit-Remaining' => '0',
                'X-RateLimit-Reset' => (string) (time() + 3600),
            ]);

        [$code, $out] = Fixtures::run($http, ['fork', '--group=extensions', '--target=acme', '--json']);

        self::assertSame(4, $code);
        $data = json_decode($out, true);
        self::assertSame('rate-limit', $data['error']['type']);
        self::assertSame([], $data['results']);
        self::assertSame([], $http->requestsFor('POST'));
    }

    public function testNetworkErrorOnAWriteStopsTheRunAndKeepsTheResultsSoFar(): void
    {
        $http = $this->orgTarget()
            ->on('GET', '/repos/acme/ezfind', 200, Fixtures::fork('acme', 'ezfind', 'se7enxweb/ezfind'))
            ->failNext('POST', '/repos/se7enxweb/expui/forks');

        [$code, $out] = Fixtures::run($http, ['fork', '--group=extensions', '--target=acme']);

        self::assertSame(5, $code);
        self::assertStringContainsString('SKIP se7enxweb/ezfind', $out);
        self::assertStringContainsString('FAIL: stopped after 1 repositories', $out);
    }

    public function testUnexpectedErrorsAreInternalErrors(): void
    {
        $http = new class () implements HttpClient {
            public function request(string $method, string $url, array $headers = [], ?string $body = null): Response
            {
                throw new \LogicException('boom');
            }
        };
        $err = fopen('php://memory', 'w+');
        $out = fopen('php://memory', 'w+');
        self::assertIsResource($err);
        self::assertIsResource($out);
        $app = new Application($http, static fn () => 't', new Output($out, $err));

        $code = $app->run(['fork-exponential', 'status', 'expui', '--target=acme', '--data=' . Fixtures::catalogFile()]);

        self::assertSame(70, $code);
        rewind($err);
        self::assertStringContainsString('internal error (LogicException: boom)', (string) stream_get_contents($err));
    }

    public function testDebugLoggingShowsRequestsButNeverTheToken(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/repos/acme/expui', 200, Fixtures::fork('acme', 'expui', 'se7enxweb/expui'), ['X-RateLimit-Remaining' => '4999'])
            ->on('GET', '/repos/se7enxweb/expui/compare/main...acme:main', 200, ['ahead_by' => 0, 'behind_by' => 0]);
        $log = sys_get_temp_dir() . '/fork-exponential-log-' . getmypid() . '.jsonl';
        @unlink($log);

        [$code, $out, $err] = Fixtures::run($http, ['status', 'expui', '--target=acme', '-vv', '--log-file=' . $log], self::TOKEN);

        self::assertSame(0, $code, $err);
        self::assertStringContainsString('debug: GET https://api.github.com/repos/acme/expui -> 200', $err);
        self::assertStringContainsString('4999 requests left', $err);
        $logged = (string) file_get_contents($log);
        self::assertStringContainsString('"level":"debug"', $logged);
        self::assertStringNotContainsString(self::TOKEN, $out . $err . $logged);
    }

    public function testQuietByDefaultOnStandardError(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/repos/acme/expui', 200, Fixtures::fork('acme', 'expui', 'se7enxweb/expui'))
            ->on('GET', '/repos/se7enxweb/expui/compare/main...acme:main', 200, []);

        [, , $err] = Fixtures::run($http, ['status', 'expui', '--target=acme']);

        self::assertSame('', $err);
    }

    public function testRedactorRemovesTokens(): void
    {
        $redactor = new Redactor();
        $redactor->addSecret('my-plain-secret');

        self::assertSame(
            'a [redacted] b [redacted] c [redacted] d [redacted]',
            $redactor->redact('a my-plain-secret b ' . self::TOKEN . ' c github_pat_ABCDEFGHIJKLMNOPQRSTUVWXYZ d Bearer abcdefghijklmnopqrstuvwxyz')
        );
    }

    public function testVersionAsJson(): void
    {
        [$code, $out] = Fixtures::run(new FakeHttpClient(), ['--version', '--json'], null);

        self::assertSame(0, $code);
        self::assertSame(Application::VERSION, json_decode($out, true)['version']);
    }

    private function orgTarget(): FakeHttpClient
    {
        return (new FakeHttpClient())
            ->on('GET', '/user', 200, ['login' => 'me'])
            ->on('GET', '/users/acme', 200, ['login' => 'acme', 'type' => 'Organization']);
    }
}
