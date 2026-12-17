<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Support;

use Se7enxweb\ForkExponential\Application;
use Se7enxweb\ForkExponential\Catalog\Catalog;
use Se7enxweb\ForkExponential\Console\Output;

final class Fixtures
{
    /** @var array<string, string> environment seen by the application in run() (forge tokens) */
    public static array $env = [];

    /** git used by the application in run(); a fresh fake when null */
    public static ?FakeGitRunner $git = null;

    /**
     * @return array<mixed>
     */
    public static function catalogData(): array
    {
        return [
            'version' => 1,
            'owner' => 'se7enxweb',
            'groups' => ['kernel', 'extensions', 'themes'],
            'repositories' => [
                ['name' => 'exponential', 'group' => 'kernel', 'description' => 'The kernel.', 'default_branch' => 'main', 'required' => true],
                ['name' => 'ezfind', 'group' => 'extensions', 'description' => 'Search.', 'default_branch' => 'master', 'required' => true],
                ['name' => 'expui', 'group' => 'extensions', 'description' => 'UI.', 'default_branch' => 'main', 'required' => false],
                ['name' => 'ezwebin', 'group' => 'themes', 'description' => 'Website interface.', 'default_branch' => 'master', 'required' => true],
            ],
        ];
    }

    public static function catalogFile(): string
    {
        $file = sys_get_temp_dir() . '/fork-exponential-test-' . getmypid() . '.json';
        file_put_contents($file, (string) json_encode(self::catalogData()));

        return $file;
    }

    public static function catalog(): Catalog
    {
        return Catalog::fromArray(self::catalogData());
    }

    /**
     * Runs the application against the fake HTTP layer; returns [exit code, stdout, stderr].
     *
     * @param list<string> $args
     *
     * @return array{0: int, 1: string, 2: string}
     */
    public static function run(FakeHttpClient $http, array $args, ?string $token = 'test-token-value', ?string $stdin = null): array
    {
        return self::runRaw($http, array_merge($args, ['--data=' . self::catalogFile()]), $token, $stdin);
    }

    /**
     * Like run(), without adding the fixture catalog.
     *
     * @param list<string> $args
     *
     * @return array{0: int, 1: string, 2: string}
     */
    public static function runRaw(FakeHttpClient $http, array $args, ?string $token = 'test-token-value', ?string $stdin = null): array
    {
        $in = null;
        if ($stdin !== null) {
            $in = fopen('php://memory', 'w+');
            assert(is_resource($in));
            fwrite($in, $stdin);
            rewind($in);
        }
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        assert(is_resource($out) && is_resource($err));
        $app = new Application($http, static fn () => $token, new Output($out, $err), static function (): void {
        }, null, $in, static fn (string $name) => self::$env[$name] ?? false);
        $app = $app->withGit(self::$git ?? new FakeGitRunner())->withGlab(static fn (string $host): ?string => null);
        $code = $app->run(array_merge(['fork-exponential'], $args));
        rewind($out);
        rewind($err);

        return [$code, (string) stream_get_contents($out), (string) stream_get_contents($err)];
    }

    /**
     * @return array<mixed>
     */
    public static function fork(string $owner, string $name, string $parent, string $branch = 'main'): array
    {
        return [
            'full_name' => $owner . '/' . $name,
            'fork' => true,
            'default_branch' => $branch,
            'parent' => ['full_name' => $parent, 'default_branch' => $branch],
        ];
    }
}
