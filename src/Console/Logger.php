<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Console;

/**
 * Diagnostics on standard error (never mixed into the results on standard output),
 * filtered by verbosity: -q errors only, default warnings, -v info, -vv debug.
 * With --log-file every message is also written as one JSON line. Every message
 * passes through the Redactor first.
 */
final class Logger
{
    public const ERROR = 0;
    public const WARNING = 1;
    public const INFO = 2;
    public const DEBUG = 3;

    private const LABELS = ['error', 'warning', 'info', 'debug'];

    /** @var resource|null */
    private $file;

    /**
     * @param resource|null $file
     */
    public function __construct(
        private Output $output,
        private Redactor $redactor,
        private int $verbosity = self::WARNING,
        $file = null
    ) {
        $this->file = $file;
    }

    public static function null(): self
    {
        $sink = fopen('php://memory', 'w');

        return new self(new Output($sink ?: null, $sink ?: null), new Redactor(), -1);
    }

    public function error(string $message): void
    {
        $this->log(self::ERROR, $message);
    }

    public function warning(string $message): void
    {
        $this->log(self::WARNING, $message);
    }

    public function info(string $message): void
    {
        $this->log(self::INFO, $message);
    }

    public function debug(string $message): void
    {
        $this->log(self::DEBUG, $message);
    }

    public function isDebug(): bool
    {
        return $this->verbosity >= self::DEBUG;
    }

    private function log(int $level, string $message): void
    {
        $message = $this->redactor->redact($message);
        if ($level <= $this->verbosity) {
            $this->output->error(self::LABELS[$level] . ': ' . $message);
        }
        if ($this->file !== null) {
            fwrite($this->file, json_encode([
                'time' => gmdate('Y-m-d\TH:i:s\Z'),
                'level' => self::LABELS[$level],
                'message' => $message,
            ], JSON_UNESCAPED_SLASHES) . "\n");
        }
    }
}
