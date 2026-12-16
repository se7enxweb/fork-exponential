<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Http;

/**
 * Plain ext-curl transport. No third-party HTTP library: the tool makes a few
 * JSON calls to one API, and staying dependency-free keeps the PHAR small and
 * the install conflict-free inside any project's Composer tree.
 */
final class CurlHttpClient implements HttpClient
{
    public function __construct(private int $timeout = 30)
    {
    }

    public function request(string $method, string $url, array $headers = [], ?string $body = null): Response
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new HttpException('Could not initialize curl.');
        }

        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        $responseHeaders = [];
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTP_VERSION => defined('CURL_HTTP_VERSION_2TLS') ? CURL_HTTP_VERSION_2TLS : CURL_HTTP_VERSION_1_1,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }

        $result = curl_exec($handle);
        if ($result === false) {
            $error = curl_error($handle);
            throw new HttpException(sprintf('%s %s failed: %s', $method, $url, $error));
        }
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        return new Response($status, $responseHeaders, is_string($result) ? $result : '');
    }
}
