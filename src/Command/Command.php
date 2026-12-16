<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Console\Input;

/**
 * A command: parses nothing itself beyond its Input and delegates the work to services.
 */
interface Command
{
    public function name(): string;

    public function summary(): string;

    public function usage(): string;

    /**
     * The long options this command accepts, besides the global ones.
     *
     * @return list<string>
     */
    public function options(): array;

    /**
     * @return int an ExitCode constant
     */
    public function execute(Input $input): int;
}
