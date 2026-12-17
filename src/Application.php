<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential;

use Se7enxweb\ForkExponential\Catalog\Catalog;
use Se7enxweb\ForkExponential\Command\Command;
use Se7enxweb\ForkExponential\Command\CompletionCommand;
use Se7enxweb\ForkExponential\Command\DoctorCommand;
use Se7enxweb\ForkExponential\Command\ForkCommand;
use Se7enxweb\ForkExponential\Command\ListCommand;
use Se7enxweb\ForkExponential\Command\StatusCommand;
use Se7enxweb\ForkExponential\Command\SyncCommand;
use Se7enxweb\ForkExponential\Command\ValidateCommand;
use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Console\Logger;
use Se7enxweb\ForkExponential\Console\Output;
use Se7enxweb\ForkExponential\Console\Prompt;
use Se7enxweb\ForkExponential\Console\Redactor;
use Se7enxweb\ForkExponential\Console\UsageException;
use Se7enxweb\ForkExponential\Forge\Forge;
use Se7enxweb\ForkExponential\Forge\ForgeClient;
use Se7enxweb\ForkExponential\Forge\ForgeSelector;
use Se7enxweb\ForkExponential\Forge\GiteaForge;
use Se7enxweb\ForkExponential\Forge\GitHubForge;
use Se7enxweb\ForkExponential\Forge\GitHubSourceReader;
use Se7enxweb\ForkExponential\Forge\GitLabForge;
use Se7enxweb\ForkExponential\Forge\GitLabSourceReader;
use Se7enxweb\ForkExponential\Forge\GlabToken;
use Se7enxweb\ForkExponential\Forge\Source;
use Se7enxweb\ForkExponential\Git\Credentials;
use Se7enxweb\ForkExponential\Git\GitRunner;
use Se7enxweb\ForkExponential\Git\PairSync;
use Se7enxweb\ForkExponential\Git\ProcessGitRunner;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;
use Se7enxweb\ForkExponential\GitHub\RetryPolicy;
use Se7enxweb\ForkExponential\GitHub\TokenProvider;
use Se7enxweb\ForkExponential\Http\CurlHttpClient;
use Se7enxweb\ForkExponential\Http\FileEtagCache;
use Se7enxweb\ForkExponential\Http\HttpClient;
use Se7enxweb\ForkExponential\Http\LoggingHttpClient;
use Se7enxweb\ForkExponential\Http\MemoryEtagCache;
use Se7enxweb\ForkExponential\Service\ForkInspector;
use Se7enxweb\ForkExponential\Service\ForkService;
use Se7enxweb\ForkExponential\Service\StatusService;
use Se7enxweb\ForkExponential\Service\SyncService;
use Se7enxweb\ForkExponential\Service\TargetResolver;

final class Application
{
    public const VERSION = '0.5.0';

    private const VALUE_OPTIONS = ['target', 'group', 'exclude', 'prefix', 'suffix', 'data', 'max-wait', 'log-file', 'concurrency', 'forge', 'forge-url', 'source-forge', 'source-url', 'source-owner', 'engine'];

    private const GLOBAL_OPTIONS = ['data', 'max-wait', 'help', 'version', 'json', 'verbose', 'debug', 'quiet', 'log-file', 'no-cache', 'color', 'no-color'];

    /** @var callable(): ?string */
    private $tokenProvider;

    /** @var callable(int): void|null */
    private $sleeper;

    private Redactor $redactor;

    /** @var callable(string): (string|false) */
    private $env;

    private GitRunner $git;

    /** @var callable(string): ?string reads a GitLab token from the glab CLI for a host */
    private $glab;

    /**
     * Another git runner (tests use a scripted one).
     */
    public function withGit(GitRunner $git): self
    {
        $copy = clone $this;
        $copy->git = $git;

        return $copy;
    }

    /**
     * Another way to ask glab for a GitLab token (tests pass a closure).
     *
     * @param callable(string): ?string $glab
     */
    public function withGlab(callable $glab): self
    {
        $copy = clone $this;
        $copy->glab = $glab;

        return $copy;
    }

    /**
     * @param callable(): ?string $tokenProvider
     * @param callable(int): void|null $sleeper waits between retries; tests pass a no-op
     * @param string|null $cacheDirectory where ETag answers are kept between runs; null keeps them in memory
     * @param resource|null $stdin answers for --interactive; null asks the terminal, if there is one
     * @param callable(string): (string|false)|null $env reads GITLAB_TOKEN, GITEA_TOKEN, FORGEJO_TOKEN; default getenv
     */
    public function __construct(
        private HttpClient $http,
        callable $tokenProvider,
        private Output $output,
        ?callable $sleeper = null,
        private ?string $cacheDirectory = null,
        private $stdin = null,
        ?callable $env = null
    ) {
        $this->env = $env ?? static fn (string $name) => getenv($name);
        $this->git = new ProcessGitRunner();
        $this->glab = [GlabToken::class, 'read'];
        $this->tokenProvider = $tokenProvider;
        $this->sleeper = $sleeper;
        $this->redactor = new Redactor();
    }

    public static function create(): self
    {
        return new self(new CurlHttpClient(), [new TokenProvider(), 'resolve'], new Output(), null, FileEtagCache::defaultDirectory());
    }

    /**
     * @param list<string> $argv
     */
    public function run(array $argv): int
    {
        $json = in_array('--json', $argv, true);
        try {
            return $this->dispatch(Input::parse($argv, self::VALUE_OPTIONS));
        } catch (ForkExponentialException $e) {
            return $this->fail($e->getMessage(), $e->exitCode(), $json);
        } catch (\Throwable $e) {
            return $this->fail(
                sprintf('internal error (%s: %s); please report it at https://github.com/se7enxweb/fork-exponential/issues', get_class($e), $e->getMessage()),
                ExitCode::INTERNAL,
                $json
            );
        }
    }

    private function dispatch(Input $input): int
    {
        $name = $input->command();
        if ($input->flag('version')) {
            if ($input->flag('json')) {
                $this->output->json(['name' => 'fork-exponential', 'version' => self::VERSION, 'php' => PHP_VERSION]);
            } else {
                $this->output->line('fork-exponential ' . self::VERSION);
            }

            return ExitCode::SUCCESS;
        }
        $this->output->detectDecoration(
            $input->flag('no-color') ? false : ($input->flag('color') ? true : null),
            ['NO_COLOR' => getenv('NO_COLOR'), 'TERM' => getenv('TERM')]
        );
        $logger = $this->logger($input);
        $dataFile = $input->option('data') ?? Catalog::defaultPath();
        $needsToken = !in_array($name, [null, 'list', 'help', 'validate', 'completion'], true) && !$input->flag('help');
        $token = $needsToken ? ($this->tokenProvider)() : null;
        $this->redactor->addSecret($token);
        $logger->debug(sprintf('fork-exponential %s on PHP %s, data %s, token %s', self::VERSION, PHP_VERSION, $dataFile, $token === null ? 'none' : 'present'));

        if ($name === 'validate') {
            $command = new ValidateCommand($dataFile, $this->output);
            $input->assertKnownOptions(array_merge(self::GLOBAL_OPTIONS, $command->options()));

            return $input->flag('help') ? $this->help([$command->name() => $command], $command->name()) : $command->execute($input);
        }

        $catalog = Catalog::fromFile($dataFile);
        $maxWait = $input->option('max-wait') ?? '300';
        if (!ctype_digit($maxWait)) {
            throw new UsageException('--max-wait takes a number of seconds.');
        }
        $cache = $this->cacheDirectory !== null && !$input->flag('no-cache')
            ? new FileEtagCache($this->cacheDirectory)
            : new MemoryEtagCache();
        $http = new LoggingHttpClient($this->http, $logger);
        $retry = new RetryPolicy(3, (int) $maxWait);
        $api = new GitHubApi($http, $token, $retry, $cache, $this->sleeper);
        $commands = $this->commands($catalog, $api, $token, $dataFile, $this->forges($api, $http, $retry, $token));

        if ($name === null || $name === 'help') {
            return $this->help($commands, $input->arguments()[0] ?? null);
        }
        if (!isset($commands[$name])) {
            throw new UsageException(sprintf('Unknown command "%s". Commands: %s.', $name, implode(', ', array_keys($commands))));
        }
        $input->assertKnownOptions(array_merge(self::GLOBAL_OPTIONS, $commands[$name]->options()));
        if ($input->flag('help')) {
            return $this->help($commands, $name);
        }

        $code = $commands[$name]->execute($input);
        $limit = $api->rateLimit();
        if ($limit !== null) {
            $logger->info(sprintf('GitHub rate limit: %d of %d requests left', $limit->remaining(), $limit->limit()));
        }

        return $code;
    }

    private function logger(Input $input): Logger
    {
        $verbosity = Logger::WARNING;
        if ($input->flag('quiet')) {
            $verbosity = Logger::ERROR;
        }
        if ($input->flag('verbose')) {
            $verbosity = Logger::INFO;
        }
        if ($input->flag('debug')) {
            $verbosity = Logger::DEBUG;
        }
        $file = null;
        $path = $input->option('log-file');
        if ($path !== null) {
            $existed = is_file($path);
            $file = @fopen($path, 'a');
            if ($file !== false && !$existed) {
                @chmod($path, 0600);
            }
            if ($file === false) {
                throw new UsageException(sprintf('Cannot write the log file %s.', $path));
            }
        }

        return new Logger($this->output, $this->redactor, $verbosity, $file);
    }

    private function fail(string $message, int $code, bool $json): int
    {
        $message = $this->redactor->redact($message);
        if ($json) {
            $this->output->json([
                'ok' => false,
                'error' => ['type' => ExitCode::name($code), 'message' => $message, 'exit_code' => $code],
            ]);
        } else {
            $this->output->error('FAIL: ' . $message);
            if ($code === ExitCode::USAGE) {
                $this->output->error('Run `fork-exponential help` for usage.');
            }
        }

        return $code;
    }

    /**
     * Wires the object graph by hand: no container, every collaborator is a constructor argument.
     *
     * @return array<string, Command>
     */
    private function commands(Catalog $catalog, GitHubApi $api, ?string $token, string $dataFile, ForgeSelector $forges): array
    {
        $prompt = $this->prompt();
        $commands = [
            new ListCommand($catalog, $this->output),
            new ForkCommand($catalog, $forges, $this->output, $prompt),
            new SyncCommand($catalog, $forges, $this->output, $prompt),
            new StatusCommand($catalog, $forges, $this->output, $prompt),
            new ValidateCommand($dataFile, $this->output),
        ];
        $byName = [];
        $options = [];
        foreach ($commands as $command) {
            $byName[$command->name()] = $command;
            $options[$command->name()] = array_values(array_unique(array_merge($command->options(), self::GLOBAL_OPTIONS)));
        }
        $byName['doctor'] = new DoctorCommand($api, $token, $this->output, $this->git);
        $options['doctor'] = array_values(array_unique(array_merge($byName['doctor']->options(), self::GLOBAL_OPTIONS)));
        $byName['completion'] = new CompletionCommand($options, $this->output);

        return $byName;
    }

    /**
     * Sources (GitHub, GitLab) and target forges (GitHub, GitLab, Gitea, Forgejo),
     * each built only when selected. Every token is tied to its own host: in API
     * headers and in the git credentials alike.
     */
    private function forges(GitHubApi $api, HttpClient $http, RetryPolicy $retry, ?string $githubToken): ForgeSelector
    {
        $credentials = new Credentials();
        $credentials->add('https://github.com', 'x-access-token', $githubToken);
        $workRoot = $this->cacheDirectory !== null
            ? dirname($this->cacheDirectory) . '/git'
            : sys_get_temp_dir() . '/fork-exponential-git-' . (function_exists('posix_getuid') ? posix_getuid() : 'user');
        $pairs = new PairSync($this->git, $credentials, $workRoot);

        $client = function (string $url, ?string $token, string $header, string $prefix, string $gitUser) use ($http, $retry, $credentials): ForgeClient {
            $this->redactor->addSecret($token);
            $credentials->add($url, $gitUser, $token);

            return new ForgeClient($http, $url, $token === null ? [] : [$header => $prefix . $token], $retry, $this->sleeper);
        };
        $gitlab = function (string $url, string $variable) use ($client): ForgeClient {
            $host = (string) parse_url($url, PHP_URL_HOST);

            return $client($url, $this->secret($variable) ?? ($this->glab)($host), 'PRIVATE-TOKEN', '', 'oauth2');
        };
        $inspector = new ForkInspector($api);

        return new ForgeSelector(
            [
                'github' => static fn (?string $url, Source $source): Forge => new GitHubForge(
                    $source,
                    $pairs,
                    $api,
                    new TargetResolver($api),
                    new ForkService($api, $inspector),
                    new SyncService($api, $inspector),
                    new StatusService($api, $inspector)
                ),
                'gitlab' => static fn (?string $url, Source $source): Forge => new GitLabForge($source, $pairs, $gitlab((string) $url, 'GITLAB_TOKEN')),
                'gitea' => fn (?string $url, Source $source): Forge => new GiteaForge(
                    $source,
                    $pairs,
                    $client((string) $url, $this->secret('GITEA_TOKEN'), 'Authorization', 'token ', 'oauth2'),
                    'gitea'
                ),
                'forgejo' => fn (?string $url, Source $source): Forge => new GiteaForge(
                    $source,
                    $pairs,
                    $client((string) $url, $this->secret('FORGEJO_TOKEN') ?? $this->secret('GITEA_TOKEN'), 'Authorization', 'token ', 'oauth2'),
                    'forgejo'
                ),
            ],
            [
                'github' => static fn (?string $url, ?string $owner): Source => new Source('github', 'https://github.com', $owner, new GitHubSourceReader($api)),
                'gitlab' => static fn (?string $url, ?string $owner): Source => new Source(
                    'gitlab',
                    (string) $url,
                    $owner,
                    new GitLabSourceReader($gitlab((string) $url, 'GITLAB_SOURCE_TOKEN'))
                ),
            ]
        );
    }

    private function secret(string $variable): ?string
    {
        $value = ($this->env)($variable);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function prompt(): ?Prompt
    {
        if ($this->stdin !== null) {
            return new Prompt($this->output, $this->stdin);
        }
        if (function_exists('stream_isatty') && @stream_isatty(STDIN)) {
            return new Prompt($this->output);
        }

        return null;
    }

    /**
     * @param array<string, Command> $commands
     */
    private function help(array $commands, ?string $name): int
    {
        if ($name !== null && isset($commands[$name])) {
            $this->output->line('Usage: fork-exponential ' . $commands[$name]->usage());
            $this->output->line();
            $this->output->line($commands[$name]->summary() . '.');

            return ExitCode::SUCCESS;
        }
        $this->output->line('fork-exponential ' . self::VERSION . ' - fork the official Exponential repositories');
        $this->output->line();
        $this->output->line('Usage: fork-exponential <command> [options]');
        $this->output->line();
        $this->output->line('Commands:');
        foreach ($commands as $command) {
            $this->output->line(sprintf('  %-9s %s', $command->name(), $command->summary()));
        }
        $this->output->line();
        $this->output->line('Options for every command:');
        $this->output->line('  --dry-run         show what would happen, change nothing');
        $this->output->line('  --json            machine-readable output, errors included');
        $this->output->line('  --data=<file>     another repository list (default: the bundled data/official-repos.json)');
        $this->output->line('  --max-wait=<s>    longest wait for a GitHub rate limit reset (default 300 seconds)');
        $this->output->line('  -q, --quiet       errors only; -v, --verbose: progress; -vv, --debug: every request');
        $this->output->line('  --log-file=<file> append every message as a JSON line');
        $this->output->line('  --concurrency=<n> parallel reads for fork, sync and status (1-32, default 8)');
        $this->output->line('  --no-cache        do not keep GitHub answers between runs');
        $this->output->line('  -i, --interactive pick groups and confirm before changing anything; -y, --yes skips the question');
        $this->output->line('  --no-color        plain output (also NO_COLOR=1); --color forces colors');
        $this->output->line('  -h, --help        help for a command; --version');
        $this->output->line();
        $this->output->line('  --forge=<forge>   github (forks, default), gitlab, gitea or forgejo (pull mirrors)');
        $this->output->line('  --forge-url=<url> the GitLab, Gitea or Forgejo address (GitLab default: https://gitlab.com)');
        $this->output->line('  --source-forge=<forge>, --source-url=<url>, --source-owner=<owner>');
        $this->output->line('                    read the originals from GitLab or another account (default: GitHub, the list owner)');
        $this->output->line('  sync: --engine=auto|api|git, --all-branches, --two-way, --force-with-lease, --merge');
        $this->output->line();
        $this->output->line('Authentication: GITHUB_TOKEN, GH_TOKEN or the gh CLI (`gh auth token`);');
        $this->output->line('GITLAB_TOKEN (target) and GITLAB_SOURCE_TOKEN (source), else `glab`; GITEA_TOKEN, FORGEJO_TOKEN.');
        $this->output->line('Exit codes: 0 success, 1 a repository failed, 2 usage, 3 authentication,');
        $this->output->line('4 rate limit, 5 GitHub unavailable, 70 internal error.');

        return ExitCode::SUCCESS;
    }
}
