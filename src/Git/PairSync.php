<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Git;

/**
 * Re-syncs a source repository and its copy on any two forges with git itself:
 * both are fetched into one bare repository in the cache directory, every
 * branch is classified (up to date, fast-forward, copy ahead, diverged), and
 * only safe moves are pushed. Diverged history is never overwritten unless
 * forceWithLease is set, and then only with --force-with-lease against the
 * commit that was seen, so a push that raced in between is not lost.
 */
final class PairSync
{
    public function __construct(private GitRunner $git, private Credentials $credentials, private string $workRoot)
    {
    }

    public function available(): bool
    {
        return $this->git->version() !== null;
    }

    public function sync(string $sourceUrl, string $copyUrl, PairOptions $options): PairReport
    {
        $dir = $this->workdir($sourceUrl, $copyUrl);
        $this->fetch($dir, $sourceUrl, 'source');
        $this->fetch($dir, $copyUrl, 'copy');
        $refs = $this->refs($dir);

        $branches = $options->branches ?? array_keys($refs['source/heads']);
        $moves = [];
        foreach ($branches as $branch) {
            $move = $this->classify($dir, $branch, $refs['source/heads'][$branch] ?? null, $refs['copy/heads'][$branch] ?? null, $options);
            if (!$options->dryRun && $move->changes()) {
                $this->apply($dir, $move, $sourceUrl, $copyUrl);
                $move->applied = true;
            }
            $moves[] = $move;
        }

        $tags = 0;
        if ($options->tags) {
            $missing = array_values(array_diff(array_keys($refs['source/tags']), array_keys($refs['copy/tags'])));
            $tags = count($missing);
            if (!$options->dryRun && $missing !== []) {
                foreach (array_chunk($missing, 200) as $chunk) {
                    $specs = array_map(static fn (string $t) => 'refs/fetched/source/tags/' . $t . ':refs/tags/' . $t, $chunk);
                    $this->must(array_merge(['-C', $dir, 'push', '--quiet', $copyUrl], $specs), 'copy tags to ' . $copyUrl);
                }
            }
        }

        return new PairReport($moves, $tags, $options->dryRun);
    }

    private function classify(string $dir, string $branch, ?string $source, ?string $copy, PairOptions $options): BranchMove
    {
        if ($source === null) {
            return new BranchMove($branch, BranchMove::MISSING, null, $copy);
        }
        if ($copy === null) {
            return new BranchMove($branch, BranchMove::CREATE, $source, null);
        }
        if ($source === $copy) {
            return new BranchMove($branch, BranchMove::UP_TO_DATE, $source, $copy);
        }
        $onlySource = $this->count($dir, $copy, $source);
        $onlyCopy = $this->count($dir, $source, $copy);
        if ($onlyCopy === 0) {
            return new BranchMove($branch, BranchMove::FAST_FORWARD, $source, $copy, $onlySource, 0);
        }
        if ($onlySource === 0) {
            return new BranchMove($branch, $options->twoWay ? BranchMove::PUSH_BACK : BranchMove::COPY_AHEAD, $source, $copy, 0, $onlyCopy);
        }

        return new BranchMove($branch, $options->forceWithLease ? BranchMove::OVERWRITE : BranchMove::DIVERGED, $source, $copy, $onlySource, $onlyCopy);
    }

    private function apply(string $dir, BranchMove $move, string $sourceUrl, string $copyUrl): void
    {
        $ref = 'refs/heads/' . $move->branch;
        switch ($move->action) {
            case BranchMove::PUSH_BACK:
                $this->push($dir, $sourceUrl, (string) $move->copy, $ref, (string) $move->source, false);
                break;
            case BranchMove::OVERWRITE:
                $this->push($dir, $copyUrl, (string) $move->source, $ref, (string) $move->copy, true);
                break;
            default:
                $this->push($dir, $copyUrl, (string) $move->source, $ref, $move->copy ?? '', false);
        }
    }

    /**
     * Pushes $sha to $ref, but only if the remote ref is still $expected ("" = must not exist).
     */
    private function push(string $dir, string $url, string $sha, string $ref, string $expected, bool $force): void
    {
        $this->must([
            '-C', $dir, 'push', '--quiet', '--porcelain',
            '--force-with-lease=' . $ref . ':' . $expected,
            $url,
            ($force ? '+' : '') . $sha . ':' . $ref,
        ], 'push ' . $ref . ' to ' . $url);
    }

    private function count(string $dir, string $from, string $to): int
    {
        $result = $this->must(['-C', $dir, 'rev-list', '--count', $from . '..' . $to], 'count commits');

        return (int) trim($result->stdout());
    }

    private function fetch(string $dir, string $url, string $as): void
    {
        $this->must([
            '-C', $dir, 'fetch', '--quiet', '--prune', '--no-tags', $url,
            '+refs/heads/*:refs/fetched/' . $as . '/heads/*',
            '+refs/tags/*:refs/fetched/' . $as . '/tags/*',
        ], 'fetch ' . $url);
    }

    /**
     * @return array{'source/heads': array<string, string>, 'source/tags': array<string, string>, 'copy/heads': array<string, string>, 'copy/tags': array<string, string>}
     */
    private function refs(string $dir): array
    {
        $refs = ['source/heads' => [], 'source/tags' => [], 'copy/heads' => [], 'copy/tags' => []];
        $result = $this->must(['-C', $dir, 'for-each-ref', '--format=%(objectname) %(refname)', 'refs/fetched/'], 'read refs');
        foreach (explode("\n", trim($result->stdout())) as $line) {
            if (!preg_match('#^([0-9a-f]{40,64}) refs/fetched/(source|copy)/(heads|tags)/(.+)$#', trim($line), $m)) {
                continue;
            }
            $refs[$m[2] . '/' . $m[3]][$m[4]] = $m[1];
        }

        return $refs;
    }

    private function workdir(string $sourceUrl, string $copyUrl): string
    {
        $dir = rtrim($this->workRoot, '/') . '/' . sha1($sourceUrl . "\n" . $copyUrl) . '.git';
        if (!is_dir($dir)) {
            if (!is_dir($this->workRoot) && !@mkdir($this->workRoot, 0700, true) && !is_dir($this->workRoot)) {
                throw new GitException('Cannot create ' . $this->workRoot);
            }
            $this->must(['init', '--quiet', '--bare', $dir], 'create a work repository');
        }

        return $dir;
    }

    /**
     * @param list<string> $args
     */
    private function must(array $args, string $action): GitResult
    {
        $result = $this->git->run($args, $this->credentials->environment());
        if (!$result->isSuccess()) {
            $error = trim($result->stderr()) !== '' ? trim($result->stderr()) : trim($result->stdout());
            throw new GitException(sprintf('git could not %s: %s', $action, substr($error, 0, 300)));
        }

        return $result;
    }
}
