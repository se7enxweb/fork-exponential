<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Se7enxweb\ForkExponential\Git\BranchMove;
use Se7enxweb\ForkExponential\Git\Credentials;
use Se7enxweb\ForkExponential\Git\PairOptions;
use Se7enxweb\ForkExponential\Git\PairSync;
use Se7enxweb\ForkExponential\Model\Outcome;
use Se7enxweb\ForkExponential\Tests\Support\FakeGitRunner;

final class PairSyncTest extends TestCase
{
    private const S = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const C = 'cccccccccccccccccccccccccccccccccccccccc';
    private const SOURCE = 'https://gitlab.example.com/se7enxweb/expui.git';
    private const COPY = 'https://github.com/acme/expui.git';
    private const TOKEN = 'ghp_abcdefghijklmnopqrstuvwxyz0123456789';

    public function testFastForwardIsPushedWithALease(): void
    {
        $git = $this->pair()->count(self::C, self::S, 3)->count(self::S, self::C, 0);

        $report = $this->engine($git)->sync(self::SOURCE, self::COPY, new PairOptions(['main']));

        self::assertSame(BranchMove::FAST_FORWARD, $report->moves()[0]->action);
        self::assertSame([['-C', $this->dirOf($git), 'push', '--quiet', '--porcelain', '--force-with-lease=refs/heads/main:' . self::C, self::COPY, self::S . ':refs/heads/main']], $git->pushes());
        $result = $report->toResult('se7enxweb/expui', 'acme/expui');
        self::assertSame(Outcome::SYNCED, $result->outcome());
        self::assertStringContainsString('main ccccccc..aaaaaaa (+3)', $result->message());
    }

    public function testDivergedHistoryIsNeverOverwrittenByDefault(): void
    {
        $git = $this->pair()->count(self::C, self::S, 3)->count(self::S, self::C, 2);

        $report = $this->engine($git)->sync(self::SOURCE, self::COPY, new PairOptions(['main']));

        self::assertSame([], $git->pushes());
        $result = $report->toResult('se7enxweb/expui', 'acme/expui');
        self::assertSame(Outcome::FAILED, $result->outcome());
        self::assertStringContainsString('main diverged: 3 commits only in the source, 2 only in the copy', $result->message());
        self::assertStringContainsString('nothing was overwritten', $result->message());
    }

    public function testForceWithLeaseReplacesOnlyTheSeenCommit(): void
    {
        $git = $this->pair()->count(self::C, self::S, 3)->count(self::S, self::C, 2);

        $report = $this->engine($git)->sync(self::SOURCE, self::COPY, new PairOptions(['main'], false, true));

        $push = $git->pushes()[0];
        self::assertContains('--force-with-lease=refs/heads/main:' . self::C, $push);
        self::assertContains('+' . self::S . ':refs/heads/main', $push);
        self::assertStringContainsString('overwritten ccccccc -> aaaaaaa (dropped 2 commits of the copy)', $report->toResult('a', 'b')->message());
    }

    public function testCopyAheadIsLeftAloneUnlessTwoWay(): void
    {
        $git = $this->pair()->count(self::C, self::S, 0)->count(self::S, self::C, 4);

        $oneWay = $this->engine($git)->sync(self::SOURCE, self::COPY, new PairOptions(['main']));
        self::assertSame(BranchMove::COPY_AHEAD, $oneWay->moves()[0]->action);
        self::assertSame([], $git->pushes());
        self::assertSame(Outcome::UP_TO_DATE, $oneWay->toResult('a', 'b')->outcome());

        $twoWay = $this->engine($git)->sync(self::SOURCE, self::COPY, new PairOptions(['main'], true));
        self::assertSame(BranchMove::PUSH_BACK, $twoWay->moves()[0]->action);
        $push = $git->pushes()[0];
        self::assertContains(self::SOURCE, $push);
        self::assertContains('--force-with-lease=refs/heads/main:' . self::S, $push);
        self::assertContains(self::C . ':refs/heads/main', $push);
    }

    public function testMissingBranchesAndTagsAreCreated(): void
    {
        $git = (new FakeGitRunner())->refs([
            'source/heads/main' => self::S,
            'source/heads/dev' => self::C,
            'source/tags/v1' => self::S,
            'source/tags/v2' => self::C,
            'copy/tags/v1' => self::S,
        ]);

        $report = $this->engine($git)->sync(self::SOURCE, self::COPY, new PairOptions(null));

        self::assertCount(2, $report->moves());
        self::assertSame(1, $report->tags());
        $pushes = $git->pushes();
        self::assertContains('--force-with-lease=refs/heads/main:', $pushes[0]);
        self::assertContains('refs/fetched/source/tags/v2:refs/tags/v2', $pushes[2]);
    }

    public function testDryRunAndUpToDateChangeNothing(): void
    {
        $git = $this->pair()->count(self::C, self::S, 3)->count(self::S, self::C, 0);
        $report = $this->engine($git)->sync(self::SOURCE, self::COPY, new PairOptions(['main'], false, false, true));
        self::assertSame([], $git->pushes());
        self::assertSame(Outcome::PLANNED, $report->toResult('a', 'b')->outcome());

        $same = (new FakeGitRunner())->refs(['source/heads/main' => self::S, 'copy/heads/main' => self::S]);
        $report = $this->engine($same)->sync(self::SOURCE, self::COPY, new PairOptions(['main']));
        self::assertSame(Outcome::UP_TO_DATE, $report->toResult('a', 'b')->outcome());
    }

    public function testCredentialsTravelInTheEnvironmentOnly(): void
    {
        $git = $this->pair()->count(self::C, self::S, 1)->count(self::S, self::C, 0);
        $credentials = new Credentials();
        $credentials->add('https://github.com', 'x-access-token', self::TOKEN);

        (new PairSync($git, $credentials, $this->workRoot()))->sync(self::SOURCE, self::COPY, new PairOptions(['main']));

        foreach ($git->calls as $call) {
            self::assertStringNotContainsString(self::TOKEN, implode(' ', $call['args']));
            self::assertSame('http.https://github.com/.extraHeader', $call['env']['GIT_CONFIG_KEY_0']);
            self::assertSame('Authorization: Basic ' . base64_encode('x-access-token:' . self::TOKEN), $call['env']['GIT_CONFIG_VALUE_0']);
        }
    }

    public function testGitErrorsBecomeFailedResults(): void
    {
        $git = (new FakeGitRunner())->on('/ fetch /', 128, '', 'fatal: repository not found');

        $this->expectException(\Se7enxweb\ForkExponential\Git\GitException::class);
        $this->expectExceptionMessage('repository not found');
        $this->engine($git)->sync(self::SOURCE, self::COPY, new PairOptions(['main']));
    }

    private function pair(): FakeGitRunner
    {
        return (new FakeGitRunner())->refs(['source/heads/main' => self::S, 'copy/heads/main' => self::C]);
    }

    private function engine(FakeGitRunner $git): PairSync
    {
        return new PairSync($git, new Credentials(), $this->workRoot());
    }

    private function workRoot(): string
    {
        return sys_get_temp_dir() . '/fork-exponential-pairs-' . getmypid();
    }

    private function dirOf(FakeGitRunner $git): string
    {
        foreach ($git->calls as $call) {
            if (($call['args'][0] ?? '') === '-C') {
                return $call['args'][1];
            }
        }

        return '';
    }
}
