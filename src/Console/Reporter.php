<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Console;

use Se7enxweb\ForkExponential\ExitCode;
use Se7enxweb\ForkExponential\Model\Outcome;
use Se7enxweb\ForkExponential\Model\Result;

/**
 * Prints results as PASS/SKIP/DRY/FAIL lines, or collects them into one JSON document.
 */
final class Reporter
{
    /** @var list<Result> */
    private array $results = [];

    public function __construct(private Output $output, private bool $json)
    {
    }

    public function add(Result $result): void
    {
        $this->results[] = $result;
        if (!$this->json) {
            $this->output->line(sprintf('%s %s - %s', Outcome::label($result->outcome()), $result->repository(), $result->message()));
        }
    }

    /**
     * Prints the summary and returns the exit code.
     */
    public function finish(string $command, bool $dryRun): int
    {
        $counts = [];
        $failed = 0;
        foreach ($this->results as $result) {
            $counts[$result->outcome()] = ($counts[$result->outcome()] ?? 0) + 1;
            $failed += $result->isFailure() ? 1 : 0;
        }
        ksort($counts);
        if ($this->json) {
            $this->output->json([
                'command' => $command,
                'dry_run' => $dryRun,
                'ok' => $failed === 0,
                'counts' => $counts,
                'results' => array_map(static fn (Result $r) => $r->toArray(), $this->results),
            ]);
        } else {
            $parts = [];
            foreach ($counts as $name => $count) {
                $parts[] = $count . ' ' . $name;
            }
            $this->output->line(sprintf('%s: %s %s', $failed === 0 ? 'PASS' : 'FAIL', $command, implode(', ', $parts)));
        }

        return $failed === 0 ? ExitCode::SUCCESS : ExitCode::FAILURE;
    }
}
