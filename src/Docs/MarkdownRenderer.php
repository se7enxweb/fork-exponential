<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Docs;

use Se7enxweb\ForkExponential\Catalog\Catalog;

/**
 * Renders docs/official-repositories.md from the repository list.
 */
final class MarkdownRenderer
{
    private const GROUP_TITLES = [
        'kernel' => 'Kernel and kernel libraries',
        'extensions' => 'Extensions',
        'themes' => 'Themes and site packages',
        'clients' => 'Clients and connectors',
        'apps' => 'Apps',
        'tools' => 'Tools',
        'docs' => 'Documentation',
        'infrastructure' => 'Infrastructure',
        'distributions' => 'Distributions',
    ];

    public function render(Catalog $catalog): string
    {
        $lines = [];
        $lines[] = '# Official Exponential repositories';
        $lines[] = '';
        $lines[] = '<!-- Generated from data/official-repos.json by `composer docs`. Do not edit by hand. -->';
        $lines[] = '';
        $lines[] = sprintf(
            'The %d public repositories of [%s](https://github.com/%s) that `fork-exponential` knows about.',
            count($catalog->all()),
            $catalog->owner(),
            $catalog->owner()
        );
        $lines[] = '"Required" marks the repositories a working Exponential installation needs:';
        $lines[] = 'the kernel and the packages its `composer.json` requires. "License" is what GitHub detects';
        $lines[] = '(`other` when it cannot tell, `none` without a license file); check the `LICENSE` file of';
        $lines[] = 'each repository before you redistribute it.';
        $lines[] = '';
        $lines[] = '| Group | Repositories | Required |';
        $lines[] = '|---|---:|---:|';
        foreach ($catalog->groups() as $group) {
            $in = array_filter($catalog->all(), static fn ($r) => $r->group() === $group);
            $required = array_filter($in, static fn ($r) => $r->isRequired());
            $lines[] = sprintf('| [%s](#%s) | %d | %d |', self::GROUP_TITLES[$group] ?? $group, $group, count($in), count($required));
        }

        foreach ($catalog->groups() as $group) {
            $lines[] = '';
            $lines[] = sprintf('## <a id="%s"></a>%s (`%s`)', $group, self::GROUP_TITLES[$group] ?? $group, $group);
            $lines[] = '';
            $lines[] = '| Repository | Default branch | Required | License | Forked from | Description |';
            $lines[] = '|---|---|---|---|---|---|';
            foreach ($catalog->all() as $repository) {
                if ($repository->group() !== $group) {
                    continue;
                }
                $upstream = $repository->upstream();
                $lines[] = sprintf(
                    '| [%s](https://github.com/%s) | `%s` | %s | %s | %s | %s |',
                    $repository->name(),
                    $repository->fullName(),
                    $repository->defaultBranch(),
                    $repository->isRequired() ? 'yes' : '',
                    $repository->license() ?? 'none',
                    $upstream === null ? '' : sprintf('[%s](https://github.com/%s)', $upstream, $upstream),
                    self::cell($repository->description())
                );
            }
        }

        return implode("\n", $lines) . "\n";
    }

    private static function cell(string $text): string
    {
        return str_replace(['|', "\r", "\n"], ['\\|', ' ', ' '], $text);
    }
}
