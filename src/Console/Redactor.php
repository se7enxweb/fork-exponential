<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Console;

/**
 * Removes secrets from text before it is printed or logged: the token in use,
 * and anything shaped like a GitHub, GitLab or Gitea token, as a second line of defense.
 */
final class Redactor
{
    private const PATTERNS = [
        '/\bgh[pousr]_[A-Za-z0-9]{20,}\b/',
        '/\bgithub_pat_[A-Za-z0-9_]{20,}\b/',
        '/\bglpat-[A-Za-z0-9_-]{20,}\b/',
        '/\b(?:Bearer|token)\s+[A-Za-z0-9._~+\/=-]{16,}/i',
    ];

    /** @var list<string> */
    private array $secrets = [];

    public function addSecret(?string $secret): void
    {
        if ($secret !== null && strlen($secret) >= 4) {
            $this->secrets[] = $secret;
        }
    }

    public function redact(string $text): string
    {
        foreach ($this->secrets as $secret) {
            $text = str_replace($secret, '[redacted]', $text);
        }

        return (string) preg_replace(self::PATTERNS, '[redacted]', $text);
    }
}
