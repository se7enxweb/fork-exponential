<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Http;

/**
 * Plain ext-curl transport. No third-party HTTP library: the tool makes a few
 * JSON calls to one API, and staying dependency-free keeps the PHAR small and
 * the install conflict-free inside any project's Composer tree. curl_multi
 * gives concurrency for the read-heavy phases without an event loop.
 */
final class CurlHttpClient implements ConcurrentHttpClient
{
    /** @var array<int, array<string, string>> response headers per handle id */
    private array $headers = [];

    public function __construct(private int $timeout = 30)
    {
    }

    public function request(string $method, string $url, array $headers = [], ?string $body = null): Response
    {
        $handle = $this->handle(new Request($method, $url, $headers, $body));
        $result = curl_exec($handle);
        if ($result === false) {
            throw new HttpException(sprintf('%s %s failed: %s', $method, $url, curl_error($handle)));
        }

        return $this->response($handle, is_string($result) ? $result : '');
    }

    public function requestMany(array $requests, int $concurrency): array
    {
        $results = [];
        $multi = curl_multi_init();
        $queue = $requests;
        $active = [];
        $next = 0;
        $concurrency = max(1, $concurrency);

        while ($queue !== [] || $active !== []) {
            while ($queue !== [] && count($active) < $concurrency) {
                $request = array_shift($queue);
                $handle = $this->handle($request);
                curl_multi_add_handle($multi, $handle);
                $active[spl_object_id($handle)] = [$next++, $request, $handle];
            }
            do {
                $status = curl_multi_exec($multi, $running);
            } while ($status === CURLM_CALL_MULTI_PERFORM);
            if ($running > 0) {
                curl_multi_select($multi, 1.0);
            }
            while (($info = curl_multi_info_read($multi)) !== false) {
                $handle = $info['handle'];
                [$index, $request, ] = $active[spl_object_id($handle)];
                unset($active[spl_object_id($handle)]);
                if ($info['result'] !== CURLE_OK) {
                    $results[$index] = new HttpException(sprintf(
                        '%s %s failed: %s',
                        $request->method(),
                        $request->url(),
                        curl_error($handle) !== '' ? curl_error($handle) : curl_strerror($info['result'])
                    ));
                } else {
                    $results[$index] = $this->response($handle, (string) curl_multi_getcontent($handle));
                }
                curl_multi_remove_handle($multi, $handle);
            }
        }
        ksort($results);

        return array_values($results);
    }

    /**
     * @return \CurlHandle
     */
    private function handle(Request $request)
    {
        $handle = curl_init($request->url());
        if ($handle === false) {
            throw new HttpException('Could not initialize curl.');
        }
        $lines = [];
        foreach ($request->headers() as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $id = spl_object_id($handle);
        $this->headers[$id] = [];
        // The stub's per-option shape is stricter than curl itself (an empty CURLOPT_ENCODING means "any").
        // @phpstan-ignore argument.type
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $request->method(),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTP_VERSION => defined('CURL_HTTP_VERSION_2TLS') ? CURL_HTTP_VERSION_2TLS : CURL_HTTP_VERSION_1_1,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => function ($ch, string $line) use ($id): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $this->headers[$id][strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return strlen($line);
            },
        ]);
        if ($request->body() !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $request->body());
        }

        return $handle;
    }

    /**
     * @param \CurlHandle $handle
     */
    private function response($handle, string $body): Response
    {
        $id = spl_object_id($handle);
        $headers = $this->headers[$id] ?? [];
        unset($this->headers[$id]);

        return new Response((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $headers, $body);
    }
}
