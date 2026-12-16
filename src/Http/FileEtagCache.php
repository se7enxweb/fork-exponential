<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Http;

/**
 * Keeps ETag-tagged GET answers between runs, in the user's cache directory
 * ($XDG_CACHE_HOME/fork-exponential, or ~/.cache/fork-exponential). A cached
 * answer is never used without asking GitHub first (If-None-Match), so it
 * cannot go stale; it only saves quota and transfer. Requests, headers other
 * than ETag and Content-Type, and tokens are never written.
 */
final class FileEtagCache implements EtagCache
{
    private const KEEP_HEADERS = ['etag', 'content-type'];

    public function __construct(private string $directory)
    {
    }

    public static function defaultDirectory(): ?string
    {
        $base = getenv('XDG_CACHE_HOME');
        if (!is_string($base) || $base === '') {
            $home = getenv('HOME');
            if (!is_string($home) || $home === '') {
                return null;
            }
            $base = $home . '/.cache';
        }

        return rtrim($base, '/') . '/fork-exponential/http';
    }

    public function get(string $url): ?Response
    {
        $raw = @file_get_contents($this->file($url));
        if ($raw === false) {
            return null;
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || ($data['url'] ?? null) !== $url || !is_array($data['headers'] ?? null)) {
            return null;
        }

        return new Response(200, array_map('strval', $data['headers']), (string) ($data['body'] ?? ''));
    }

    public function put(string $url, Response $response): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            return;
        }
        $headers = [];
        foreach (self::KEEP_HEADERS as $name) {
            $value = $response->header($name);
            if ($value !== null) {
                $headers[$name] = $value;
            }
        }
        $file = $this->file($url);
        $temporary = $file . '.' . getmypid() . '.tmp';
        $json = json_encode(['url' => $url, 'headers' => $headers, 'body' => $response->body()], JSON_UNESCAPED_SLASHES);
        if ($json === false || @file_put_contents($temporary, $json) === false) {
            return;
        }
        @chmod($temporary, 0600);
        @rename($temporary, $file);
    }

    private function file(string $url): string
    {
        return $this->directory . '/' . hash('sha256', $url) . '.json';
    }
}
