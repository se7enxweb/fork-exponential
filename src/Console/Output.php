<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Console;

final class Output
{
    private const COLORS = [
        'green' => '32',
        'red' => '31',
        'yellow' => '33',
        'cyan' => '36',
        'bold' => '1',
        'dim' => '2',
    ];

    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    private bool $decorated = false;

    /**
     * @param resource|null $out
     * @param resource|null $err
     */
    public function __construct($out = null, $err = null)
    {
        $this->out = $out ?? STDOUT;
        $this->err = $err ?? STDERR;
    }

    /**
     * Colors are on when standard output is a terminal, NO_COLOR is not set
     * (https://no-color.org) and TERM is not "dumb"; --color and --no-color override.
     *
     * @param array<string, string|false> $env
     */
    public function detectDecoration(?bool $forced, array $env): void
    {
        if ($forced !== null) {
            $this->decorated = $forced;

            return;
        }
        $noColor = $env['NO_COLOR'] ?? false;
        $term = $env['TERM'] ?? false;
        $this->decorated = ($noColor === false || $noColor === '')
            && $term !== 'dumb'
            && $this->isTerminal();
    }

    public function isDecorated(): bool
    {
        return $this->decorated;
    }

    public function isTerminal(): bool
    {
        return function_exists('stream_isatty') && @stream_isatty($this->out);
    }

    public function isErrorTerminal(): bool
    {
        return function_exists('stream_isatty') && @stream_isatty($this->err);
    }

    public function color(string $text, string $color): string
    {
        if (!$this->decorated || !isset(self::COLORS[$color])) {
            return $text;
        }

        return "\033[" . self::COLORS[$color] . 'm' . $text . "\033[0m";
    }

    public function line(string $text = ''): void
    {
        fwrite($this->out, $text . PHP_EOL);
    }

    public function write(string $text): void
    {
        fwrite($this->out, $text);
    }

    public function error(string $text): void
    {
        fwrite($this->err, $text . PHP_EOL);
    }

    /**
     * Rewritable status line on standard error (progress); nothing when it is not a terminal.
     */
    public function status(string $text): void
    {
        if ($this->isErrorTerminal()) {
            fwrite($this->err, "\r\033[2K" . $text);
        }
    }

    public function clearStatus(): void
    {
        if ($this->isErrorTerminal()) {
            fwrite($this->err, "\r\033[2K");
        }
    }

    /**
     * @param array<mixed> $data
     */
    public function json(array $data): void
    {
        fwrite($this->out, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL);
    }
}
