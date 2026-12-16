<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Se7enxweb\ForkExponential\Catalog\Repository;
use Se7enxweb\ForkExponential\Console\Output;
use Se7enxweb\ForkExponential\Console\Reporter;
use Se7enxweb\ForkExponential\Console\UsageException;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;
use Se7enxweb\ForkExponential\Model\Outcome;
use Se7enxweb\ForkExponential\Model\Result;
use Se7enxweb\ForkExponential\Model\Selection;
use Se7enxweb\ForkExponential\Model\Target;
use Se7enxweb\ForkExponential\Service\ForkInspector;
use Se7enxweb\ForkExponential\Service\ForkService;
use Se7enxweb\ForkExponential\Service\TargetResolver;
use Se7enxweb\ForkExponential\Tests\Support\FakeHttpClient;
use Se7enxweb\ForkExponential\Tests\Support\Fixtures;

final class ServicesTest extends TestCase
{
    public function testForkServiceReportsTheNameGitHubActuallyUsed(): void
    {
        // An account can hold only one fork per network; GitHub then returns the existing one.
        $http = (new FakeHttpClient())->on('POST', '/repos/se7enxweb/expui/forks', 202, ['full_name' => 'acme/expui-old']);
        $api = new GitHubApi($http, 't');
        $service = new ForkService($api, new ForkInspector($api));

        $result = $service->fork($this->repository(), Target::organization('acme'), 'expui', false, false);

        self::assertSame(Outcome::CREATED, $result->outcome());
        self::assertSame('acme/expui-old', $result->fork());
    }

    public function testUnverifiedTargetPlansWithoutCallingGitHub(): void
    {
        $http = new FakeHttpClient();
        $api = new GitHubApi($http, null);
        $service = new ForkService($api, new ForkInspector($api));

        $result = $service->fork($this->repository(), Target::unverified('acme'), 'expui', true, false);

        self::assertSame(Outcome::PLANNED, $result->outcome());
        self::assertSame([], $http->requests);
    }

    public function testTargetResolverTypes(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 200, ['login' => 'Me'])
            ->on('GET', '/users/acme', 200, ['login' => 'acme', 'type' => 'Organization']);
        $resolver = new TargetResolver(new GitHubApi($http, 't'));

        self::assertNull($resolver->resolve('me')->organizationParameter());
        self::assertSame('acme', $resolver->resolve('acme')->organizationParameter());
        self::assertFalse((new TargetResolver(new GitHubApi($http, null)))->resolve('acme')->isVerified());
        self::assertTrue($resolver->resolveForReading('someone-else')->isVerified());
        self::assertCount(3, $http->requests);

        $this->expectException(UsageException::class);
        $resolver->resolve('-bad');
    }

    public function testSelectionNamesForksAndRejectsUnsafeAffixes(): void
    {
        $selection = new Selection(['ezfind'], [], false, false, [], 'exp-', '-fork');
        self::assertSame('exp-ezfind-fork', $selection->forkName(Fixtures::catalog()->all()[1]));

        $this->expectException(UsageException::class);
        new Selection([], [], true, false, [], '../');
    }

    public function testResultRejectsUnknownOutcomes(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Result('a/b', 'c/b', 'exploded', '');
    }

    public function testReporterJsonDocumentAndExitCode(): void
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $reporter = new Reporter(new Output($stream, $stream), true);
        $reporter->add(new Result('se7enxweb/a', 'x/a', Outcome::CREATED, 'forked'));
        $reporter->add(new Result('se7enxweb/b', 'x/b', Outcome::FAILED, 'nope', ['branch' => 'main']));

        self::assertSame(1, $reporter->finish('fork', false));
        rewind($stream);
        $data = json_decode((string) stream_get_contents($stream), true);
        self::assertSame(['created' => 1, 'failed' => 1], $data['counts']);
        self::assertSame('main', $data['results'][1]['branch']);
    }

    private function repository(): Repository
    {
        return new Repository('se7enxweb', 'expui', 'extensions', 'UI.', 'main', false);
    }
}
