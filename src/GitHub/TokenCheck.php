<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\GitHub;

/**
 * What can be told about a token without printing it: its kind (from GitHub's
 * documented prefixes) and whether its scopes allow forking public repositories.
 */
final class TokenCheck
{
    private const KINDS = [
        'ghp_' => 'classic personal access token',
        'github_pat_' => 'fine-grained personal access token',
        'gho_' => 'OAuth token (for example from the gh CLI)',
        'ghu_' => 'GitHub App user token',
        'ghs_' => 'GitHub App installation token',
    ];

    /** Scopes that allow forking and syncing public repositories. */
    private const ENOUGH = ['public_repo', 'repo'];

    private function __construct()
    {
    }

    public static function kind(?string $token): string
    {
        if ($token === null) {
            return 'none';
        }
        foreach (self::KINDS as $prefix => $kind) {
            if (str_starts_with($token, $prefix)) {
                return $kind;
            }
        }

        return 'token of unknown kind';
    }

    /**
     * @param list<string>|null $scopes from X-OAuth-Scopes; null when GitHub sends none (fine-grained and app tokens)
     *
     * @return array{0: string, 1: string, 2: string} [check, pass|warn|fail, message]
     */
    public static function scopes(?array $scopes): array
    {
        if ($scopes === null) {
            return ['scopes', 'warn', 'GitHub reports no scopes for this kind of token; make sure it has Administration and Contents write on the target'];
        }
        if (array_intersect(self::ENOUGH, $scopes) === []) {
            return ['scopes', 'fail', sprintf('scopes %s do not include public_repo or repo, which fork and sync need', $scopes === [] ? '(none)' : implode(', ', $scopes))];
        }
        $broad = array_values(array_intersect(['repo', 'admin:org', 'delete_repo', 'workflow'], $scopes));

        return $broad === []
            ? ['scopes', 'pass', 'scopes: ' . implode(', ', $scopes)]
            : ['scopes', 'warn', sprintf('scopes: %s; %s is more than this tool needs (public_repo is enough)', implode(', ', $scopes), implode(', ', $broad))];
    }

    /**
     * @return list<string>|null
     */
    public static function parseScopes(?string $header): ?array
    {
        if ($header === null) {
            return null;
        }

        return array_values(array_filter(array_map('trim', explode(',', $header)), static fn (string $s) => $s !== ''));
    }
}
