<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Se7enxweb\ForkExponential\Console\Output;
use Se7enxweb\ForkExponential\Tests\Support\FakeHttpClient;
use Se7enxweb\ForkExponential\Tests\Support\Fixtures;

final class UxTest extends TestCase
{
    public function testNoColorsUnlessAskedOnANonTerminal(): void
    {
        [, $plain] = Fixtures::run(new FakeHttpClient(), ['list'], null);
        [, $colored] = Fixtures::run(new FakeHttpClient(), ['list', '--color'], null);

        self::assertStringNotContainsString("\033[", $plain);
        self::assertStringContainsString("\033[1m[kernel]\033[0m", $colored);
    }

    public function testNoColorEnvironmentVariableWins(): void
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $output = new Output($stream, $stream);

        $output->detectDecoration(null, ['NO_COLOR' => '1', 'TERM' => 'xterm']);
        self::assertFalse($output->isDecorated());
        $output->detectDecoration(true, ['NO_COLOR' => '1']);
        self::assertTrue($output->isDecorated());
        self::assertSame("\033[31mFAIL\033[0m", $output->color('FAIL', 'red'));
    }

    public function testColoredResultLines(): void
    {
        [, $out] = Fixtures::run(new FakeHttpClient(), ['fork', 'expui', '--target=acme', '--dry-run', '--color'], null);

        self::assertStringContainsString("\033[36mDRY \033[0m se7enxweb/expui", $out);
    }

    public function testInteractiveSelectionAndConfirmation(): void
    {
        $http = $this->org()->on('POST', '/repos/se7enxweb/ezfind/forks', 202, ['full_name' => 'acme/ezfind']);

        [$code, $out] = Fixtures::run($http, ['fork', '-i', '--target=acme'], 't', "9\nextensions, r\ny\n");

        self::assertSame(0, $code, $out);
        self::assertStringContainsString('"9" is not a group number or name.', $out);
        self::assertStringContainsString('Fork 1 repositories into acme? [y/N]', $out);
        self::assertCount(1, $http->requestsFor('POST'));
    }

    public function testDecliningChangesNothing(): void
    {
        $http = $this->org();

        [$code, $out] = Fixtures::run($http, ['fork', '--all', '--interactive', '--target=acme'], 't', "n\n");

        self::assertSame(0, $code);
        self::assertStringContainsString('Nothing done.', $out);
        self::assertSame([], $http->requestsFor('POST'));
    }

    public function testYesSkipsTheQuestion(): void
    {
        $http = $this->org()->on('POST', '/repos/se7enxweb/expui/forks', 202, ['full_name' => 'acme/expui']);

        [$code, $out] = Fixtures::run($http, ['fork', 'expui', '-i', '-y', '--target=acme'], 't', '');

        self::assertSame(0, $code, $out);
        self::assertStringNotContainsString('[y/N]', $out);
    }

    public function testCompletionScripts(): void
    {
        [$code, $bash] = Fixtures::run(new FakeHttpClient(), ['completion', 'bash'], null);
        self::assertSame(0, $code);
        self::assertStringContainsString('complete -o default -F _fork_exponential fork-exponential', $bash);
        self::assertStringContainsString('fork) opts="--target', $bash);
        self::assertStringContainsString('--default-branch-only', $bash);

        [, $fish] = Fixtures::run(new FakeHttpClient(), ['completion', 'fish'], null);
        self::assertStringContainsString("complete -c fork-exponential -n '__fish_seen_subcommand_from fork' -l target", $fish);

        [, $zsh] = Fixtures::run(new FakeHttpClient(), ['completion', 'zsh'], null);
        self::assertStringStartsWith('autoload -U +X bashcompinit', $zsh);

        [$code] = Fixtures::run(new FakeHttpClient(), ['completion', 'tcsh'], null);
        self::assertSame(2, $code);
    }

    public function testListNamesAndGroupsForCompletion(): void
    {
        [, $names] = Fixtures::run(new FakeHttpClient(), ['list', '--names', '--group=extensions'], null);
        [, $groups] = Fixtures::run(new FakeHttpClient(), ['list', '--groups'], null);

        self::assertSame("ezfind\nexpui\n", $names);
        self::assertSame("kernel\nextensions\nthemes\n", $groups);
    }

    private function org(): FakeHttpClient
    {
        return (new FakeHttpClient())
            ->on('GET', '/user', 200, ['login' => 'me'])
            ->on('GET', '/users/acme', 200, ['login' => 'acme', 'type' => 'Organization']);
    }
}
