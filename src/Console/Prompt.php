<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Console;

/**
 * Questions for --interactive. Reads from standard input (tests pass a stream).
 */
final class Prompt
{
    /** @var resource */
    private $in;

    /**
     * @param resource|null $in
     */
    public function __construct(private Output $output, $in = null)
    {
        $this->in = $in ?? STDIN;
    }

    public function ask(string $question): string
    {
        $this->output->write($question . ' ');
        $answer = fgets($this->in);
        if ($answer === false) {
            throw new UsageException('No answer on standard input; run without --interactive.');
        }

        return trim($answer);
    }

    public function confirm(string $question): bool
    {
        return in_array(strtolower($this->ask($question . ' [y/N]')), ['y', 'yes'], true);
    }
}
