<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Se7enxweb\ForkExponential\Catalog\Catalog;
use Se7enxweb\ForkExponential\Docs\MarkdownRenderer;

final class DocsTest extends TestCase
{
    public function testCheckedInDocsMatchTheData(): void
    {
        $rendered = (new MarkdownRenderer())->render(Catalog::fromFile(Catalog::defaultPath()));

        self::assertSame(
            $rendered,
            file_get_contents(dirname(__DIR__, 2) . '/docs/official-repositories.md'),
            'docs/official-repositories.md is out of date: run `composer docs`.'
        );
    }
}
