<?php

declare(strict_types=1);

/*
 * Builds a single-file PHAR: php -d phar.readonly=0 tools/build-phar.php [output]
 * Contains src/, data/ and LICENSE; no vendor directory (there are no runtime dependencies).
 */

$root = dirname(__DIR__);
$output = $argv[1] ?? $root . '/build/fork-exponential.phar';
if (!is_dir(dirname($output))) {
    mkdir(dirname($output), 0777, true);
}
if (is_file($output)) {
    unlink($output);
}

$phar = new Phar($output, 0, 'fork-exponential.phar');
$phar->startBuffering();
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    $phar->addFile($file->getPathname(), 'src/' . substr($file->getPathname(), strlen($root . '/src/')));
}
$phar->addFile($root . '/data/official-repos.json', 'data/official-repos.json');
$phar->addFile($root . '/LICENSE', 'LICENSE');
$phar->addFromString('bin/fork-exponential', <<<'PHP'
<?php
declare(strict_types=1);
require __DIR__ . '/../src/autoload.php';
exit(Se7enxweb\ForkExponential\Application::create()->run($argv));
PHP);
$phar->setStub("#!/usr/bin/env php\n<?php\nPhar::mapPhar('fork-exponential.phar');\nrequire 'phar://fork-exponential.phar/bin/fork-exponential';\n__HALT_COMPILER();\n");
$phar->stopBuffering();
chmod($output, 0755);

echo 'PASS: built ' . $output . ' (' . filesize($output) . " bytes)\n";
