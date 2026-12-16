<?php

declare(strict_types=1);

/*
 * Renders docs/official-repositories.md from data/official-repos.json.
 *   php tools/render-docs.php          write the file
 *   php tools/render-docs.php --check  exit 1 if the checked-in file is out of date (CI)
 */

use Se7enxweb\ForkExponential\Catalog\Catalog;
use Se7enxweb\ForkExponential\Docs\MarkdownRenderer;

require __DIR__ . '/../src/autoload.php';

$target = __DIR__ . '/../docs/official-repositories.md';
$rendered = (new MarkdownRenderer())->render(Catalog::fromFile(Catalog::defaultPath()));

if (in_array('--check', $argv, true)) {
    $current = is_file($target) ? file_get_contents($target) : '';
    if ($current !== $rendered) {
        fwrite(STDERR, "FAIL: docs/official-repositories.md is out of date; run `composer docs` and commit it.\n");
        exit(1);
    }
    echo "PASS: docs/official-repositories.md matches data/official-repos.json\n";
    exit(0);
}

file_put_contents($target, $rendered);
echo "PASS: wrote docs/official-repositories.md\n";
