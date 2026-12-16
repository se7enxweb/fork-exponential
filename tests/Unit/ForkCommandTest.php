<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Se7enxweb\ForkExponential\Tests\Support\FakeHttpClient;
use Se7enxweb\ForkExponential\Tests\Support\Fixtures;

final class ForkCommandTest extends TestCase
{
    public function testForksIntoAnOrganizationAndSkipsExistingForks(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 200, ['login' => 'me'])
            ->on('GET', '/users/acme', 200, ['login' => 'acme', 'type' => 'Organization'])
            ->on('GET', '/repos/acme/ezfind', 200, Fixtures::fork('acme', 'ezfind', 'se7enxweb/ezfind'))
            ->on('POST', '/repos/se7enxweb/expui/forks', 202, ['full_name' => 'acme/expui']);

        [$code, $out] = Fixtures::run($http, ['fork', '--target=acme', '--group=extensions']);

        self::assertSame(0, $code, $out);
        self::assertStringContainsString('SKIP se7enxweb/ezfind', $out);
        self::assertStringContainsString('PASS se7enxweb/expui - forked to acme/expui', $out);
        $posts = $http->requestsFor('POST');
        self::assertCount(1, $posts);
        self::assertSame(['default_branch_only' => false, 'organization' => 'acme'], json_decode((string) $posts[0]['body'], true));
    }

    public function testForksIntoTheOwnAccountWithoutOrganization(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 200, ['login' => 'me'])
            ->on('POST', '/repos/se7enxweb/expui/forks', 202, ['full_name' => 'me/x-expui']);

        [$code] = Fixtures::run($http, ['fork', 'expui', '--target=me', '--prefix=x-', '--default-branch-only']);

        self::assertSame(0, $code);
        self::assertSame(
            ['default_branch_only' => true, 'name' => 'x-expui'],
            json_decode((string) $http->requestsFor('POST')[0]['body'], true)
        );
    }

    public function testRefusesAnotherUsersAccount(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 200, ['login' => 'me'])
            ->on('GET', '/users/someone', 200, ['login' => 'someone', 'type' => 'User']);

        [$code, , $err] = Fixtures::run($http, ['fork', 'expui', '--target=someone']);

        self::assertSame(2, $code);
        self::assertStringContainsString('another user', $err);
        self::assertSame([], $http->requestsFor('POST'));
    }

    public function testDryRunNeverWrites(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 200, ['login' => 'me'])
            ->on('GET', '/users/acme', 200, ['type' => 'Organization']);

        [$code, $out] = Fixtures::run($http, ['fork', '--all', '--target=acme', '--dry-run']);

        self::assertSame(0, $code);
        self::assertSame([], $http->requestsFor('POST'));
        self::assertSame(4, substr_count($out, 'DRY '));
    }

    public function testDryRunWorksWithoutAToken(): void
    {
        $http = new FakeHttpClient();
        [$code, $out] = Fixtures::run($http, ['fork', '--required', '--target=acme', '--dry-run'], null);

        self::assertSame(0, $code);
        self::assertSame([], $http->requests);
        self::assertSame(3, substr_count($out, 'DRY '));
    }

    public function testMissingTokenIsAnAuthenticationError(): void
    {
        [$code, , $err] = Fixtures::run(new FakeHttpClient(), ['fork', 'expui', '--target=acme'], null);

        self::assertSame(3, $code);
        self::assertStringContainsString('GITHUB_TOKEN', $err);
    }

    public function testNameTakenByAnotherRepositoryFails(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 200, ['login' => 'acme'])
            ->on('GET', '/repos/acme/expui', 200, ['full_name' => 'acme/expui', 'fork' => false]);

        [$code, $out] = Fixtures::run($http, ['fork', 'expui', '--target=acme', '--json']);

        self::assertSame(1, $code);
        $data = json_decode($out, true);
        self::assertFalse($data['ok']);
        self::assertSame('failed', $data['results'][0]['result']);
    }

    public function testTokenNeverAppearsInOutput(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 401, ['message' => 'Bad credentials']);

        [$code, $out, $err] = Fixtures::run($http, ['fork', 'expui', '--target=acme'], 'secret-token-123');

        self::assertSame(3, $code);
        self::assertStringNotContainsString('secret-token-123', $out . $err);
        self::assertSame('Bearer secret-token-123', $http->requests[0]['headers']['Authorization']);
    }
}
