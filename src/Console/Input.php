<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Console;

/**
 * Minimal argv parser: `command [--flag] [--option=value|--option value] [arguments]`.
 */
final class Input
{
    private const SHORT = ['-h' => 'help', '-v' => 'verbose', '-vv' => 'debug', '-q' => 'quiet', '-i' => 'interactive', '-y' => 'yes'];

    /**
     * @param array<string, string|bool> $options
     * @param list<string> $arguments
     */
    public function __construct(private ?string $command, private array $options, private array $arguments)
    {
    }

    /**
     * @param list<string> $argv including the script name
     * @param list<string> $valueOptions options that take a value
     */
    public static function parse(array $argv, array $valueOptions): self
    {
        array_shift($argv);
        $command = null;
        $options = [];
        $arguments = [];
        $onlyArguments = false;
        while ($argv !== []) {
            $token = array_shift($argv);
            if (!$onlyArguments && $token === '--') {
                $onlyArguments = true;
                continue;
            }
            if (!$onlyArguments && str_starts_with($token, '--')) {
                $name = substr($token, 2);
                $value = true;
                if (str_contains($name, '=')) {
                    [$name, $value] = explode('=', $name, 2);
                } elseif (in_array($name, $valueOptions, true)) {
                    if ($argv === []) {
                        throw new UsageException(sprintf('Option --%s needs a value.', $name));
                    }
                    $value = array_shift($argv);
                }
                $options[$name] = $value;
                continue;
            }
            if (!$onlyArguments && isset(self::SHORT[$token])) {
                $options[self::SHORT[$token]] = true;
                continue;
            }
            if (!$onlyArguments && strlen($token) > 1 && $token[0] === '-') {
                throw new UsageException(sprintf('Unknown option %s.', $token));
            }
            if ($command === null) {
                $command = $token;
                continue;
            }
            $arguments[] = $token;
        }

        return new self($command, $options, $arguments);
    }

    public function command(): ?string
    {
        return $this->command;
    }

    /**
     * @return list<string>
     */
    public function arguments(): array
    {
        return $this->arguments;
    }

    public function flag(string $name): bool
    {
        return ($this->options[$name] ?? false) !== false;
    }

    public function option(string $name): ?string
    {
        $value = $this->options[$name] ?? null;
        if ($value === null) {
            return null;
        }
        if ($value === true) {
            throw new UsageException(sprintf('Option --%s needs a value.', $name));
        }

        return (string) $value;
    }

    /**
     * Comma-separated option as a list (`--group=kernel,themes`).
     *
     * @return list<string>
     */
    public function listOption(string $name): array
    {
        $value = $this->option($name);
        if ($value === null) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $v) => $v !== ''));
    }

    /**
     * @return list<string>
     */
    public function optionNames(): array
    {
        return array_map('strval', array_keys($this->options));
    }

    /**
     * Rejects options nobody declared, with a suggestion for typos (--targt -> --target).
     *
     * @param list<string> $known
     */
    public function assertKnownOptions(array $known): void
    {
        foreach ($this->optionNames() as $name) {
            if (in_array($name, $known, true)) {
                continue;
            }
            $best = null;
            $bestDistance = 3;
            foreach ($known as $candidate) {
                $distance = levenshtein($name, $candidate);
                if ($distance < $bestDistance) {
                    $best = $candidate;
                    $bestDistance = $distance;
                }
            }
            throw new UsageException(sprintf(
                'Unknown option --%s%s.',
                $name,
                $best !== null ? ' (did you mean --' . $best . '?)' : ''
            ));
        }
    }
}
