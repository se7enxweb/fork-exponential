<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Se7enxweb\ForkExponential\Tests\Support\FakeHttpClient;
use Se7enxweb\ForkExponential\Tests\Support\Fixtures;

final class SyncAndStatusCommandTest extends TestCase
{
    public function testSyncMergesUpstreamAndReportsEachResult(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/repos/acme/ezfind', 200, Fixtures::fork('acme', 'ezfind', 'se7enxweb/ezfind', 'master'))
            ->on('POST', '/repos/acme/ezfind/merge-upstream', 200, ['merge_type' => 'fast-forward'])
            ->on('GET', '/repos/acme/expui', 200, Fixtures::fork('acme', 'expui', 'se7enxweb/expui'))
            ->on('POST', '/repos/acme/expui/merge-upstream', 409, ['message' => 'There are merge conflicts']);

        [$code, $out] = Fixtures::run($http, ['sync', '--group=extensions', '--target=acme']);

        self::assertSame(1, $code);
        self::assertStringContainsString('PASS se7enxweb/ezfind - master synced (fast-forward)', $out);
        self::assertStringContainsString('FAIL se7enxweb/expui - merge conflict', $out);
        self::assertSame(['branch' => 'master'], json_decode((string) $http->requestsFor('POST')[0]['body'], true));
    }

    public function testSyncSkipsMissingForksAndDryRunDoesNotPost(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/repos/acme/ezfind', 200, Fixtures::fork('acme', 'ezfind', 'se7enxweb/ezfind', 'master'));

        [$code, $out] = Fixtures::run($http, ['sync', '--group=extensions', '--target=acme', '--dry-run']);

        self::assertSame(0, $code);
        self::assertStringContainsString('DRY  se7enxweb/ezfind - would sync master', $out);
        self::assertStringContainsString('SKIP se7enxweb/expui - no fork at acme/expui', $out);
        self::assertSame([], $http->requestsFor('POST'));
    }

    public function testStatusReportsAheadAndBehind(): void
    {
        $http = (new FakeHttpClient())
            ->on('GET', '/repos/acme/expui', 200, Fixtures::fork('acme', 'expui', 'se7enxweb/expui'))
            ->on('GET', '/repos/se7enxweb/expui/compare/main...acme:main', 200, ['ahead_by' => 2, 'behind_by' => 5]);

        [$code, $out] = Fixtures::run($http, ['status', 'expui', '--target=acme', '--json']);

        self::assertSame(0, $code, $out);
        $data = json_decode($out, true);
        self::assertSame(2, $data['results'][0]['ahead_by']);
        self::assertSame(5, $data['results'][0]['behind_by']);
    }

    public function testListFiltersAndPrintsJson(): void
    {
        [$code, $out] = Fixtures::run(new FakeHttpClient(), ['list', '--group=themes', '--json'], null);

        self::assertSame(0, $code);
        $data = json_decode($out, true);
        self::assertSame(['se7enxweb/ezwebin'], array_column($data, 'full_name'));
    }

    public function testUnknownCommandIsAUsageError(): void
    {
        [$code] = Fixtures::run(new FakeHttpClient(), ['frobnicate']);

        self::assertSame(2, $code);
    }
}
