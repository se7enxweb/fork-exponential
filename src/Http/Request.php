<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Http;

final class Request
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private string $method,
        private string $url,
        private array $headers = [],
        private ?string $body = null
    ) {
    }

    public function method(): string
    {
        return $this->method;
    }

    public function url(): string
    {
        return $this->url;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    public function body(): ?string
    {
        return $this->body;
    }

    public function withHeader(string $name, string $value): self
    {
        $copy = clone $this;
        $copy->headers[$name] = $value;

        return $copy;
    }

    public function isRead(): bool
    {
        return $this->method === 'GET' || $this->method === 'HEAD';
    }
}
