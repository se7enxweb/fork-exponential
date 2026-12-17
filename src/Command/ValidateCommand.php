<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Command;

use Se7enxweb\ForkExponential\Catalog\Validator;
use Se7enxweb\ForkExponential\Console\Input;
use Se7enxweb\ForkExponential\Console\Output;
use Se7enxweb\ForkExponential\ExitCode;

/**
 * Checks a repository list (the bundled one or --data=<file>) without loading it.
 */
final class ValidateCommand implements Command
{
    public function __construct(private string $path, private Output $output)
    {
    }

    public function name(): string
    {
        return 'validate';
    }

    public function summary(): string
    {
        return 'Check a repository list against the schema';
    }

    public function usage(): string
    {
        return 'validate [--data=<file>] [--json]';
    }

    public function options(): array
    {
        return ['json'];
    }

    public function execute(Input $input): int
    {
        $json = @file_get_contents($this->path);
        if ($json === false) {
            $errors = ['/: cannot read ' . $this->path];
        } else {
            $data = json_decode($json, true);
            $errors = json_last_error() === JSON_ERROR_NONE
                ? (new Validator())->validate($data)
                : ['/: not valid JSON (' . json_last_error_msg() . ')'];
        }

        if ($input->flag('json')) {
            $this->output->json(['file' => $this->path, 'ok' => $errors === [], 'errors' => $errors]);
        } else {
            foreach ($errors as $error) {
                $this->output->line('FAIL ' . $error);
            }
            $this->output->line(($errors === [] ? 'PASS: ' : 'FAIL: ') . $this->path . ' (' . count($errors) . ' errors)');
        }

        return $errors === [] ? ExitCode::SUCCESS : ExitCode::FAILURE;
    }
}
