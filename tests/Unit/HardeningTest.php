<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Se7enxweb\ForkExponential\Catalog\Validator;
use Se7enxweb\ForkExponential\GitHub\TokenCheck;
use Se7enxweb\ForkExponential\Model\Outcome;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Tests\Support\FakeHttpClient;
use Se7enxweb\ForkExponential\Tests\Support\Fixtures;

final class HardeningTest extends TestCase
{
    private const TOKEN = 'ghp_abcdefghijklmnopqrstuvwxyz0123456789';

    public function testDoctorReportsTokenKindScopesAndRateLimitWithoutTheToken(): void
    {
        $http = (new FakeHttpClient())->on('GET', '/user', 200, ['login' => 'me'], [
            'X-OAuth-Scopes' => 'public_repo, read:org',
            'X-RateLimit-Remaining' => '4321',
            'X-RateLimit-Limit' => '5000',
        ]);

        [$code, $out] = Fixtures::run($http, ['doctor'], self::TOKEN);

        self::assertSame(0, $code, $out);
        self::assertStringContainsString('a classic personal access token is configured', $out);
        self::assertStringContainsString('signed in as me', $out);
        self::assertStringContainsString('PASS scopes', $out);
        self::assertStringContainsString('4321 of 5000 requests left', $out);
        self::assertStringNotContainsString(self::TOKEN, $out);
    }

    public function testDoctorWithoutTokenFailsWithTheAuthExitCode(): void
    {
        [$code, $out] = Fixtures::run(new FakeHttpClient(), ['doctor', '--json'], null);

        self::assertSame(3, $code);
        $data = json_decode($out, true);
        self::assertFalse($data['ok']);
        self::assertSame('token', $data['checks'][3]['check']);
        self::assertSame('fail', $data['checks'][3]['result']);
        self::assertSame('pass', $data['checks'][2]['result'], 'git (fake 2.45.0)');
    }

    public function testForkStopsBeforeAnyChangeWhenScopesAreMissing(): void
    {
        $http = (new FakeHttpClient())->on('GET', '/user', 200, ['login' => 'me'], ['X-OAuth-Scopes' => 'read:user']);

        [$code, , $err] = Fixtures::run($http, ['fork', 'expui', '--target=me']);

        self::assertSame(3, $code);
        self::assertStringContainsString('do not include public_repo or repo', $err);
        self::assertSame([], $http->requestsFor('POST'));
    }

    public function testTokenKindsAndScopeAdvice(): void
    {
        self::assertSame('fine-grained personal access token', TokenCheck::kind('github_pat_xyz'));
        self::assertSame('OAuth token (for example from the gh CLI)', TokenCheck::kind('gho_xyz'));
        self::assertSame('warn', TokenCheck::scopes(null)[1]);
        self::assertSame('warn', TokenCheck::scopes(['repo', 'delete_repo'])[1]);
        self::assertSame('pass', TokenCheck::scopes(['public_repo'])[1]);
        self::assertSame(['repo', 'gist'], TokenCheck::parseScopes(' repo , gist,'));
    }

    public function testMessagesFromOutsideCannotCarryTerminalEscapes(): void
    {
        $result = new Result('a/b', 'c/b', Outcome::FAILED, "bad \033[31mred\033[0m\x07 text");

        self::assertSame('bad [31mred[0m text', $result->message());
    }

    public function testDescriptionsWithControlCharactersAreRejected(): void
    {
        $data = Fixtures::catalogData();
        $data['repositories'][0]['description'] = "nice\033]0;owned\007";

        self::assertSame(['/repositories/0/description: must not contain control characters'], (new Validator())->validate($data));
    }

    public function testLogFileIsPrivate(): void
    {
        $log = sys_get_temp_dir() . '/fork-exponential-private-' . getmypid() . '-' . mt_rand() . '.jsonl';

        Fixtures::run(new FakeHttpClient(), ['list', '--log-file=' . $log], null);

        self::assertFileExists($log);
        self::assertSame('0600', substr(sprintf('%o', fileperms($log)), -4));
    }
}
