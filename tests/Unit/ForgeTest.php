<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Se7enxweb\ForkExponential\Tests\Support\FakeGitRunner;
use Se7enxweb\ForkExponential\Tests\Support\FakeHttpClient;
use Se7enxweb\ForkExponential\Tests\Support\Fixtures;

/**
 * Every direction between GitHub and GitLab (and Gitea/Forgejo as targets).
 */
final class ForgeTest extends TestCase
{
    private const S = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const C = 'cccccccccccccccccccccccccccccccccccccccc';
    private const GITEA = ['--forge=gitea', '--forge-url=https://git.example.com'];
    private const GITLAB_SOURCE = ['--source-forge=gitlab', '--source-url=https://gitlab.example.com'];
    private const GL_TOKEN = 'glpat-targettargettargettarget';

    protected function tearDown(): void
    {
        Fixtures::$env = [];
        Fixtures::$git = null;
    }

    // GitHub -> Gitea / Forgejo

    public function testGiteaForkCreatesAPullMirror(): void
    {
        Fixtures::$env = ['GITEA_TOKEN' => 'gitea-secret-value'];
        $http = (new FakeHttpClient())
            ->on('GET', '/api/v1/orgs/acme', 200, ['username' => 'acme'])
            ->on('POST', '/api/v1/repos/migrate', 201, ['full_name' => 'acme/expui']);

        [$code, $out] = Fixtures::run($http, array_merge(['fork', 'expui', '--target=acme'], self::GITEA), 'github-secret');

        self::assertSame(0, $code, $out);
        self::assertStringContainsString('PASS se7enxweb/expui - mirrored to https://git.example.com/acme/expui', $out);
        $post = $http->requestsFor('POST')[0];
        self::assertSame('token gitea-secret-value', $post['headers']['Authorization']);
        $body = json_decode((string) $post['body'], true);
        self::assertSame('https://github.com/se7enxweb/expui.git', $body['clone_addr']);
        self::assertTrue($body['mirror']);
        foreach ($http->requests as $request) {
            self::assertStringNotContainsString('github-secret', (string) json_encode($request['headers']));
        }
    }

    public function testGiteaRecognizesExistingCopiesAndRefusesOtherRepositories(): void
    {
        Fixtures::$env = ['GITEA_TOKEN' => 'gitea-secret-value'];
        $http = (new FakeHttpClient())
            ->on('GET', '/api/v1/orgs/acme', 200, [])
            ->on('GET', '/api/v1/repos/acme/ezfind', 200, ['mirror' => true, 'original_url' => 'https://github.com/se7enxweb/ezfind.git'])
            ->on('GET', '/api/v1/repos/acme/expui', 200, ['mirror' => false]);

        [$code, $out] = Fixtures::run($http, array_merge(['fork', '--group=extensions', '--target=acme'], self::GITEA));

        self::assertSame(1, $code);
        self::assertStringContainsString('SKIP se7enxweb/ezfind - copy exists', $out);
        self::assertStringContainsString('FAIL se7enxweb/expui - acme/expui exists and is not a copy of https://github.com/se7enxweb/expui', $out);
    }

    public function testForgejoMirrorSyncUsesGiteaTokenAsFallback(): void
    {
        Fixtures::$env = ['GITEA_TOKEN' => 'shared-secret-value'];
        $http = (new FakeHttpClient())
            ->on('GET', '/api/v1/repos/acme/expui', 200, ['mirror' => true, 'original_url' => 'https://github.com/se7enxweb/expui'])
            ->on('POST', '/api/v1/repos/acme/expui/mirror-sync', 200, []);

        [$code, $out] = Fixtures::run($http, ['sync', 'expui', '--target=acme', '--forge=forgejo', '--forge-url=https://codeberg.example']);

        self::assertSame(0, $code, $out);
        self::assertStringContainsString('mirror update started', $out);
        self::assertSame('token shared-secret-value', $http->requestsFor('POST')[0]['headers']['Authorization']);
    }

    // GitHub -> GitLab

    public function testGitHubToGitLabImportsWithPullMirroring(): void
    {
        Fixtures::$env = ['GITLAB_TOKEN' => self::GL_TOKEN];
        $http = (new FakeHttpClient())
            ->on('GET', '/api/v4/namespaces/acme', 200, ['id' => 42])
            ->on('POST', '/api/v4/projects', 201, ['id' => 7]);

        [$code, $out, $err] = Fixtures::run($http, ['fork', 'expui', '--target=acme', '--forge=gitlab']);

        self::assertSame(0, $code, $out . $err);
        $post = $http->requestsFor('POST')[0];
        self::assertSame('https://gitlab.com/api/v4/projects', $post['url']);
        self::assertSame(self::GL_TOKEN, $post['headers']['PRIVATE-TOKEN']);
        $body = json_decode((string) $post['body'], true);
        self::assertSame(42, $body['namespace_id']);
        self::assertSame('https://github.com/se7enxweb/expui.git', $body['import_url']);
        self::assertTrue($body['mirror']);
    }

    public function testSelfHostedGitLabWithoutPremiumIsSyncedWithGit(): void
    {
        Fixtures::$env = ['GITLAB_TOKEN' => self::GL_TOKEN];
        Fixtures::$git = $this->fastForward();
        $http = (new FakeHttpClient())
            ->on('GET', '/api/v4/projects/acme%2Fexpui', 200, ['import_url' => 'https://github.com/se7enxweb/expui.git', 'mirror' => false]);

        [$code, $out] = Fixtures::run($http, ['sync', 'expui', '--target=acme', '--forge=gitlab', '--forge-url=https://git.7x.example']);

        self::assertSame(0, $code, $out);
        self::assertStringContainsString('PASS se7enxweb/expui - main ccccccc..aaaaaaa (+3)', $out);
        $push = Fixtures::$git->pushes()[0];
        self::assertContains('https://git.7x.example/acme/expui.git', $push);
        $env = Fixtures::$git->calls[0]['env'];
        self::assertContains('http.https://git.7x.example/.extraHeader', $env);
        self::assertContains('Authorization: Basic ' . base64_encode('oauth2:' . self::GL_TOKEN), $env);
    }

    public function testGitLabMirrorWithoutPremiumFallsBackToGitOrFailsWithEngineApi(): void
    {
        Fixtures::$env = ['GITLAB_TOKEN' => self::GL_TOKEN];
        Fixtures::$git = $this->fastForward();
        $http = (new FakeHttpClient())
            ->on('GET', '/api/v4/projects/acme%2Fexpui', 200, ['import_url' => 'https://github.com/se7enxweb/expui.git', 'mirror' => true])
            ->on('POST', '/api/v4/projects/acme%2Fexpui/mirror/pull', 403, ['message' => '403 Forbidden']);

        [$code, $out] = Fixtures::run($http, ['sync', 'expui', '--target=acme', '--forge=gitlab']);
        self::assertSame(0, $code, $out);
        self::assertStringContainsString('gitlab could not update the mirror (HTTP 403; pull mirroring needs GitLab Premium or Ultimate), synced with git', $out);

        [$code, $out] = Fixtures::run($http, ['sync', 'expui', '--target=acme', '--forge=gitlab', '--engine=api']);
        self::assertSame(1, $code);
        self::assertStringContainsString('pull mirroring needs GitLab Premium or Ultimate', $out);
    }

    public function testGitLabStatusComparesBranchHeadsWithGitHub(): void
    {
        Fixtures::$env = ['GITLAB_TOKEN' => self::GL_TOKEN];
        $http = (new FakeHttpClient())
            ->on('GET', '/api/v4/projects/acme%2Fexpui', 200, ['default_branch' => 'main', 'import_url' => 'https://github.com/se7enxweb/expui.git'])
            ->on('GET', '/api/v4/projects/acme%2Fexpui/repository/branches/main', 200, ['commit' => ['id' => self::S]])
            ->on('GET', '/repos/se7enxweb/expui/branches/main', 200, ['commit' => ['sha' => self::S]]);

        [$code, $out] = Fixtures::run($http, ['status', 'expui', '--target=acme', '--forge=gitlab', '--json']);

        self::assertSame(0, $code, $out);
        self::assertTrue(json_decode($out, true)['results'][0]['in_sync']);
    }

    // GitLab -> GitHub

    public function testGitLabToGitHubCreatesARepositoryAndPushesEverything(): void
    {
        Fixtures::$git = (new FakeGitRunner())->refs([
            'source/heads/main' => self::S,
            'source/heads/dev' => self::C,
            'source/tags/v1' => self::S,
        ]);
        $http = (new FakeHttpClient())
            ->on('GET', '/user', 200, ['login' => 'me'])
            ->on('GET', '/users/acme', 200, ['login' => 'acme', 'type' => 'Organization'])
            ->on('POST', '/orgs/acme/repos', 201, ['full_name' => 'acme/expui']);

        [$code, $out] = Fixtures::run($http, array_merge(['fork', 'expui', '--target=acme'], self::GITLAB_SOURCE), 'ghp_abcdefghijklmnopqrstuvwxyz0123456789');

        self::assertSame(0, $code, $out);
        self::assertStringContainsString('PASS se7enxweb/expui - copied to acme/expui (2 branches, 1 tags)', $out);
        self::assertSame(['name' => 'expui', 'description' => 'UI.', 'private' => false], json_decode((string) $http->requestsFor('POST')[0]['body'], true));
        $fetches = array_values(array_filter(Fixtures::$git->calls, static fn (array $c) => in_array('fetch', $c['args'], true)));
        self::assertContains('https://gitlab.example.com/se7enxweb/expui.git', $fetches[0]['args']);
        self::assertContains('https://github.com/acme/expui.git', $fetches[1]['args']);
        self::assertCount(3, Fixtures::$git->pushes());
        foreach (Fixtures::$git->calls as $call) {
            self::assertStringNotContainsString('ghp_abcdefghijklmnopqrstuvwxyz0123456789', implode(' ', $call['args']));
        }
    }

    public function testGitLabToGitHubSyncRefusesDivergedHistory(): void
    {
        Fixtures::$git = (new FakeGitRunner())
            ->refs(['source/heads/main' => self::S, 'copy/heads/main' => self::C])
            ->count(self::C, self::S, 3)
            ->count(self::S, self::C, 2);

        [$code, $out] = Fixtures::run(new FakeHttpClient(), array_merge(['sync', 'expui', '--target=acme'], self::GITLAB_SOURCE));

        self::assertSame(1, $code);
        self::assertStringContainsString('main diverged: 3 commits only in the source, 2 only in the copy', $out);
        self::assertSame([], Fixtures::$git->pushes());
    }

    // GitLab -> GitLab

    public function testGitLabToGitLabOnOneHostIsAGitLabFork(): void
    {
        Fixtures::$env = ['GITLAB_TOKEN' => self::GL_TOKEN];
        $http = (new FakeHttpClient())
            ->on('GET', '/api/v4/namespaces/acme', 200, ['id' => 42])
            ->on('POST', '/api/v4/projects/se7enxweb%2Fexpui/fork', 201, ['id' => 9]);

        [$code, $out] = Fixtures::run($http, ['fork', 'expui', '--target=acme', '--forge=gitlab', '--source-forge=gitlab']);

        self::assertSame(0, $code, $out);
        self::assertStringContainsString('forked to https://gitlab.com/acme/expui', $out);
        self::assertSame(['namespace_path' => 'acme', 'name' => 'expui', 'path' => 'expui'], json_decode((string) $http->requestsFor('POST')[0]['body'], true));
    }

    public function testGitLabToGitLabAcrossHostsKeepsEachTokenOnItsHost(): void
    {
        Fixtures::$env = ['GITLAB_TOKEN' => self::GL_TOKEN, 'GITLAB_SOURCE_TOKEN' => 'glpat-sourcesourcesourcesource'];
        $http = (new FakeHttpClient())
            ->on('GET', '/api/v4/projects/acme%2Fexpui', 200, ['default_branch' => 'main', 'import_url' => 'https://gitlab.example.com/se7enxweb/expui.git'])
            ->on('GET', '/api/v4/projects/acme%2Fexpui/repository/branches/main', 200, ['commit' => ['id' => self::C]])
            ->on('GET', '/api/v4/projects/se7enxweb%2Fexpui/repository/branches/main', 200, ['commit' => ['id' => self::S]]);

        [$code, $out] = Fixtures::run($http, array_merge(['status', 'expui', '--target=acme', '--forge=gitlab'], self::GITLAB_SOURCE));

        self::assertSame(0, $code, $out);
        self::assertStringContainsString('main differs', $out);
        foreach ($http->requests as $request) {
            $host = parse_url($request['url'], PHP_URL_HOST);
            $token = $request['headers']['PRIVATE-TOKEN'] ?? null;
            self::assertSame($host === 'gitlab.com' ? self::GL_TOKEN : 'glpat-sourcesourcesourcesource', $token, (string) $host);
        }
    }

    // GitHub -> GitHub

    public function testGitHubForkSyncRefusesDivergedHistoryUnlessMerge(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/repos/acme/expui', 200, Fixtures::fork('acme', 'expui', 'se7enxweb/expui'))
            ->on('GET', '/repos/se7enxweb/expui/compare/main...acme:main', 200, ['ahead_by' => 2, 'behind_by' => 3])
            ->on('POST', '/repos/acme/expui/merge-upstream', 200, ['merge_type' => 'merge']);

        [$code, $out] = Fixtures::run($http, ['sync', 'expui', '--target=acme']);
        self::assertSame(1, $code);
        self::assertStringContainsString('main diverged: 3 commits only upstream, 2 only in the fork; nothing was changed', $out);
        self::assertSame([], $http->requestsFor('POST'));

        [$code, $out] = Fixtures::run($http, ['sync', 'expui', '--target=acme', '--merge']);
        self::assertSame(0, $code, $out);
        self::assertStringContainsString('main synced (merge) (+3)', $out);
    }

    public function testGitHubForkAlreadyCurrentNeedsNoWrite(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/repos/acme/expui', 200, Fixtures::fork('acme', 'expui', 'se7enxweb/expui'))
            ->on('GET', '/repos/se7enxweb/expui/compare/main...acme:main', 200, ['ahead_by' => 1, 'behind_by' => 0]);

        [$code, $out] = Fixtures::run($http, ['sync', 'expui', '--target=acme']);

        self::assertSame(0, $code);
        self::assertStringContainsString('main is up to date (the fork is 1 commits ahead)', $out);
        self::assertSame([], $http->requestsFor('POST'));
    }

    public function testTwoWayAndForceWithLeaseUseGitOnGitHubToo(): void
    {
        Fixtures::$git = (new FakeGitRunner())
            ->refs(['source/heads/main' => self::S, 'copy/heads/main' => self::C])
            ->count(self::C, self::S, 0)
            ->count(self::S, self::C, 4);

        [$code, $out] = Fixtures::run(new FakeHttpClient(), ['sync', 'expui', '--target=acme', '--two-way', '--source-owner=acme-upstream']);

        self::assertSame(0, $code, $out);
        self::assertStringContainsString('main pushed back to the source', $out);
        self::assertContains('https://github.com/acme-upstream/expui.git', Fixtures::$git->pushes()[0]);
    }

    public function testOptionsAreValidated(): void
    {
        $cases = [
            [['fork', 'expui', '--target=acme', '--forge=gitea'], 'needs --forge-url'],
            [['fork', 'expui', '--target=acme', '--forge=gitea', '--forge-url=http://git.example.com'], 'must be an https://'],
            [['fork', 'expui', '--target=acme', '--forge=gitea', '--forge-url=https://u:p@git.example.com'], 'without credentials'],
            [['fork', 'expui', '--target=acme', '--forge-url=https://git.example.com'], '--forge-url is for GitLab'],
            [['fork', 'expui', '--target=acme', '--source-url=https://git.example.com'], '--source-url is for GitLab'],
            [['fork', 'expui', '--target=acme', '--source-forge=gitea'], '--source-forge takes github or gitlab'],
            [['fork', 'expui', '--target=acme', '--forge=bitbucket'], 'Unknown forge "bitbucket"'],
            [['fork', 'expui', '--target=acme', '--forge=gitea', '--forge-url=https://git.example.com', '--default-branch-only', '--dry-run'], 'only applies to copies on GitHub'],
            [['sync', 'expui', '--target=acme', '--engine=api', '--two-way'], 'need --engine=git'],
            [['sync', 'expui', '--target=acme', '--merge', '--force-with-lease'], 'not both'],
            [['sync', 'expui', '--target=acme', '--engine=svn'], '--engine takes auto, api, git'],
        ];
        foreach ($cases as [$args, $message]) {
            [$code, , $err] = Fixtures::run(new FakeHttpClient(), $args, null);
            self::assertSame(2, $code, implode(' ', $args));
            self::assertStringContainsString($message, $err);
        }
    }

    public function testMissingForgeTokenIsAnAuthenticationError(): void
    {
        [$code, , $err] = Fixtures::run(new FakeHttpClient(), ['fork', 'expui', '--target=acme', '--forge=gitlab']);

        self::assertSame(3, $code);
        self::assertStringContainsString('GITLAB_TOKEN', $err);
    }

    public function testLocalHttpIsAllowedForTestInstances(): void
    {
        [$code, $out] = Fixtures::run(new FakeHttpClient(), ['fork', 'expui', '--target=acme', '--forge=gitea', '--forge-url=http://localhost:3000', '--dry-run'], null);

        self::assertSame(0, $code);
        self::assertStringContainsString('would mirror to http://localhost:3000/acme/expui', $out);
    }

    private function fastForward(): FakeGitRunner
    {
        return (new FakeGitRunner())
            ->refs(['source/heads/main' => self::S, 'copy/heads/main' => self::C])
            ->count(self::C, self::S, 3)
            ->count(self::S, self::C, 0);
    }
}
