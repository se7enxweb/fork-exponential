<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Console;

use Se7enxweb\ForkExponential\ExitCode;
use Se7enxweb\ForkExponential\ForkExponentialException;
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
     * Ends a run that had to stop early: prints what was done and the reason.
     */
    public function abort(string $command, bool $dryRun, ForkExponentialException $error): int
    {
        $this->finish($command, $dryRun, $error);

        return $error->exitCode();
    }

    /**
     * Prints the summary and returns the exit code.
     */
    public function finish(string $command, bool $dryRun, ?ForkExponentialException $error = null): int
    {
        $counts = [];
        $failed = 0;
        foreach ($this->results as $result) {
            $counts[$result->outcome()] = ($counts[$result->outcome()] ?? 0) + 1;
            $failed += $result->isFailure() ? 1 : 0;
        }
        ksort($counts);
        $ok = $failed === 0 && $error === null;
        if ($this->json) {
            $document = [
                'command' => $command,
                'dry_run' => $dryRun,
                'ok' => $ok,
                'counts' => $counts,
                'results' => array_map(static fn (Result $r) => $r->toArray(), $this->results),
            ];
            if ($error !== null) {
                $document['error'] = [
                    'type' => ExitCode::name($error->exitCode()),
                    'message' => $error->getMessage(),
                    'exit_code' => $error->exitCode(),
                ];
            }
            $this->output->json($document);
        } else {
            if ($error !== null) {
                $this->output->line('FAIL: stopped after ' . count($this->results) . ' repositories: ' . $error->getMessage());
            }
            $parts = [];
            foreach ($counts as $name => $count) {
                $parts[] = $count . ' ' . $name;
            }
            $this->output->line(sprintf('%s: %s %s', $ok ? 'PASS' : 'FAIL', $command, implode(', ', $parts)));
        }

        return $failed === 0 ? ExitCode::SUCCESS : ExitCode::FAILURE;
    }
}
