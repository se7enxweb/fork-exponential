<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential;

use Se7enxweb\ForkExponential\Catalog\Catalog;
use Se7enxweb\ForkExponential\Catalog\CatalogException;
use Se7enxweb\ForkExponential\Command\AuthenticationRequired;
use Se7enxweb\ForkExponential\Command\Command;
use Se7enxweb\ForkExponential\Command\ForkCommand;
use Se7enxweb\ForkExponential\Command\ListCommand;
use Se7enxweb\ForkExponential\Command\StatusCommand;
use Se7enxweb\ForkExponential\Command\SyncCommand;
use Se7enxweb\ForkExponential\Command\ValidateCommand;
use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Console\Output;
use Se7enxweb\ForkExponential\Console\UsageException;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;
use Se7enxweb\ForkExponential\GitHub\GitHubException;
use Se7enxweb\ForkExponential\GitHub\RetryPolicy;
use Se7enxweb\ForkExponential\GitHub\TokenProvider;
use Se7enxweb\ForkExponential\Http\CurlHttpClient;
use Se7enxweb\ForkExponential\Http\HttpClient;
use Se7enxweb\ForkExponential\Http\HttpException;
use Se7enxweb\ForkExponential\Service\ForkInspector;
use Se7enxweb\ForkExponential\Service\ForkService;
use Se7enxweb\ForkExponential\Service\StatusService;
use Se7enxweb\ForkExponential\Service\SyncService;
use Se7enxweb\ForkExponential\Service\TargetResolver;

final class Application
{
    public const VERSION = '0.1.0';

    private const VALUE_OPTIONS = ['target', 'group', 'exclude', 'prefix', 'suffix', 'data', 'max-wait'];

    /** @var callable(): ?string */
    private $tokenProvider;

    /** @var callable(int): void|null */
    private $sleeper;

    /**
     * @param callable(): ?string $tokenProvider
     * @param callable(int): void|null $sleeper waits between retries; tests pass a no-op
     */
    public function __construct(private HttpClient $http, callable $tokenProvider, private Output $output, ?callable $sleeper = null)
    {
        $this->tokenProvider = $tokenProvider;
        $this->sleeper = $sleeper;
    }

    public static function create(): self
    {
        $resolver = new TokenProvider();

        return new self(new CurlHttpClient(), [$resolver, 'resolve'], new Output());
    }

    /**
     * @param list<string> $argv
     */
    public function run(array $argv): int
    {
        try {
            $input = Input::parse($argv, self::VALUE_OPTIONS);
            if ($input->flag('version')) {
                $this->output->line('fork-exponential ' . self::VERSION);

                return ExitCode::SUCCESS;
            }
            $dataFile = $input->option('data') ?? Catalog::defaultPath();
            if ($input->command() === 'validate' && !$input->flag('help')) {
                return (new ValidateCommand($dataFile, $this->output))->execute($input);
            }
            $catalog = Catalog::fromFile($dataFile);
            $needsToken = !in_array($input->command(), [null, 'list', 'help', 'validate'], true) && !$input->flag('help');
            $maxWait = $input->option('max-wait') ?? '300';
            if (!ctype_digit($maxWait)) {
                throw new UsageException('--max-wait takes a number of seconds.');
            }
            $api = new GitHubApi(
                $this->http,
                $needsToken ? ($this->tokenProvider)() : null,
                new RetryPolicy(3, (int) $maxWait),
                null,
                $this->sleeper
            );
            $commands = $this->commands($catalog, $api);

            $name = $input->command();
            if ($name === null || $name === 'help') {
                $this->help($commands, $input->arguments()[0] ?? null);

                return ExitCode::SUCCESS;
            }
            if (!isset($commands[$name])) {
                throw new UsageException(sprintf('Unknown command "%s".', $name));
            }
            if ($input->flag('help')) {
                $this->help($commands, $name);

                return ExitCode::SUCCESS;
            }

            return $commands[$name]->execute($input);
        } catch (UsageException | CatalogException $e) {
            $this->output->error('FAIL: ' . $e->getMessage());
            $this->output->error('Run `fork-exponential help` for usage.');

            return ExitCode::USAGE;
        } catch (AuthenticationRequired $e) {
            $this->output->error('FAIL: ' . $e->getMessage());

            return ExitCode::AUTH;
        } catch (GitHubException $e) {
            $this->output->error('FAIL: ' . $e->getMessage());

            return $e->status() === 401 ? ExitCode::AUTH : ExitCode::FAILURE;
        } catch (HttpException $e) {
            $this->output->error('FAIL: ' . $e->getMessage());

            return ExitCode::FAILURE;
        }
    }

    /**
     * @return array<string, Command>
     */
    /**
     * Wires the object graph by hand: no container, every collaborator is a constructor argument.
     *
     * @return array<string, Command>
     */
    private function commands(Catalog $catalog, GitHubApi $api): array
    {
        $inspector = new ForkInspector($api);
        $targets = new TargetResolver($api);
        $commands = [
            new ListCommand($catalog, $this->output),
            new ForkCommand($catalog, $api, $targets, $this->output, new ForkService($api, $inspector)),
            new SyncCommand($catalog, $api, $targets, $this->output, new SyncService($api, $inspector)),
            new StatusCommand($catalog, $api, $targets, $this->output, new StatusService($api, $inspector)),
            new ValidateCommand(Catalog::defaultPath(), $this->output),
        ];
        $byName = [];
        foreach ($commands as $command) {
            $byName[$command->name()] = $command;
        }

        return $byName;
    }

    /**
     * @param array<string, Command> $commands
     */
    private function help(array $commands, ?string $name): void
    {
        if ($name !== null && isset($commands[$name])) {
            $this->output->line('Usage: fork-exponential ' . $commands[$name]->usage());
            $this->output->line();
            $this->output->line($commands[$name]->summary() . '.');

            return;
        }
        $this->output->line('fork-exponential ' . self::VERSION . ' - fork the official Exponential repositories');
        $this->output->line();
        $this->output->line('Usage: fork-exponential <command> [options]');
        $this->output->line();
        $this->output->line('Commands:');
        foreach ($commands as $command) {
            $this->output->line(sprintf('  %-8s %s', $command->name(), $command->summary()));
        }
        $this->output->line();
        $this->output->line('Options for every command:');
        $this->output->line('  --dry-run      show what would happen, change nothing');
        $this->output->line('  --json         machine-readable output');
        $this->output->line('  --data=<file>  another repository list (default: the bundled data/official-repos.json)');
        $this->output->line('  --max-wait=<s> longest wait for a GitHub rate limit reset (default 300 seconds)');
        $this->output->line('  --help         help for a command; --version');
        $this->output->line();
        $this->output->line('Authentication: GITHUB_TOKEN, GH_TOKEN or the gh CLI (`gh auth token`).');
        $this->output->line('Exit codes: 0 success, 1 a repository failed, 2 usage error, 3 authentication.');
    }
}
