<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Forge;

use Se7enxweb\ForkExponential\Application;
use Se7enxweb\ForkExponential\GitHub\RetryPolicy;
use Se7enxweb\ForkExponential\Http\HttpClient;
use Se7enxweb\ForkExponential\Http\HttpException;
use Se7enxweb\ForkExponential\Http\Request;
use Se7enxweb\ForkExponential\Http\Response;

/**
 * JSON calls to a GitLab, Gitea or Forgejo API with the same retry rules as GitHub.
 * The token header is only sent to the configured base URL.
 */
final class ForgeClient
{
    /** @var callable(int): void */
    private $sleeper;

    /**
     * @param array<string, string> $authHeaders e.g. ['PRIVATE-TOKEN' => '...']; empty without a token
     * @param callable(int): void|null $sleeper
     */
    public function __construct(
        private HttpClient $http,
        private string $baseUrl,
        private array $authHeaders,
        private RetryPolicy $retry,
        ?callable $sleeper = null
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->sleeper = $sleeper ?? static function (int $seconds): void {
            sleep($seconds);
        };
    }

    public function hasToken(): bool
    {
        return $this->authHeaders !== [];
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    /**
     * @param array<mixed>|null $payload
     */
    public function send(string $method, string $path, ?array $payload = null): Response
    {
        $headers = ['Accept' => 'application/json', 'User-Agent' => 'fork-exponential/' . Application::VERSION] + $this->authHeaders;
        $body = null;
        if ($payload !== null) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode($payload, JSON_THROW_ON_ERROR);
        }
        $request = new Request($method, $this->baseUrl . $path, $headers, $body);
        $attempt = 0;
        while (true) {
            try {
                $response = $this->http->request($method, $request->url(), $headers, $body);
            } catch (HttpException $e) {
                $wait = $this->retry->delayAfterNetworkError($request, $attempt);
                if ($wait === null) {
                    throw $e;
                }
                ($this->sleeper)($wait);
                $attempt++;
                continue;
            }
            $wait = $this->retry->delayAfterResponse($response, $attempt);
            if ($wait === null) {
                return $response;
            }
            ($this->sleeper)($wait);
            $attempt++;
        }
    }

    /**
     * @param array<mixed>|null $payload
     *
     * @return array<mixed>|null null on 404
     */
    public function json(string $method, string $path, string $action, ?array $payload = null): ?array
    {
        $response = $this->send($method, $path, $payload);
        if ($response->status() === 404) {
            return null;
        }
        if (!$response->isSuccess()) {
            $data = $response->json();
            $message = $data['message'] ?? ($data['error'] ?? '');
            if (is_array($message)) {
                $message = (string) json_encode($message);
            }
            throw new ForgeException(sprintf(
                'Could not %s: HTTP %d%s',
                $action,
                $response->status(),
                is_string($message) && $message !== '' ? ' (' . $message . ')' : ''
            ), $response->status());
        }

        return $response->json();
    }
}
