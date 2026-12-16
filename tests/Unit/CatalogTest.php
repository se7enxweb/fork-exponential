<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Se7enxweb\ForkExponential\Catalog\Catalog;
use Se7enxweb\ForkExponential\Catalog\CatalogException;
use Se7enxweb\ForkExponential\Tests\Support\Fixtures;

final class CatalogTest extends TestCase
{
    public function testSelectsByGroupNameAndRequired(): void
    {
        $catalog = Fixtures::catalog();

        self::assertSame(['ezfind', 'expui'], $this->names($catalog->select([], ['extensions'], false)));
        self::assertSame(['expui'], $this->names($catalog->select(['EXPUI'], [], false)));
        self::assertSame(['exponential', 'ezfind', 'ezwebin'], $this->names($catalog->select([], [], false, true)));
        self::assertSame(['ezfind'], $this->names($catalog->select([], ['extensions'], false, true)));
        self::assertSame(['exponential', 'ezfind', 'ezwebin'], $this->names($catalog->select([], [], true, false, ['expui'])));
        self::assertSame([], $catalog->select([], [], false));
    }

    public function testUnknownNameIsAnError(): void
    {
        $this->expectException(CatalogException::class);
        Fixtures::catalog()->select(['not-a-repo'], [], false);
    }

    public function testUnknownGroupIsAnError(): void
    {
        $this->expectException(CatalogException::class);
        Fixtures::catalog()->select([], ['nope'], false);
    }

    public function testDuplicateEntriesAreRejected(): void
    {
        $data = Fixtures::catalogData();
        $data['repositories'][] = $data['repositories'][0];
        $this->expectException(CatalogException::class);
        Catalog::fromArray($data);
    }

    public function testBundledListLoadsAndHasTheKernel(): void
    {
        $catalog = Catalog::fromFile(Catalog::defaultPath());
        $names = $this->names($catalog->all());

        self::assertContains('exponential', $names);
        self::assertGreaterThan(50, count($names));
        foreach ($catalog->all() as $repository) {
            self::assertNotSame('', $repository->description(), $repository->name());
        }
    }

    /**
     * @param list<\Se7enxweb\ForkExponential\Catalog\Repository> $repositories
     *
     * @return list<string>
     */
    private function names(array $repositories): array
    {
        return array_map(static fn ($r) => $r->name(), $repositories);
    }
}
