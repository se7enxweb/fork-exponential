<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Service;

use Se7enxweb\ForkExponential\Console\UsageException;
use Se7enxweb\ForkExponential\GitHub\GitHubApi;
use Se7enxweb\ForkExponential\GitHub\InsufficientScopes;
use Se7enxweb\ForkExponential\GitHub\TokenCheck;
use Se7enxweb\ForkExponential\Model\Target;

/**
 * Works out whether --target is an organization or the authenticated user's own
 * account. GitHub cannot fork into another user's account.
 */
final class TargetResolver
{
    public function __construct(private GitHubApi $api)
    {
    }

    /**
     * For sync and status: any account that holds forks, no type check needed.
     */
    public function resolveForReading(string $login): Target
    {
        self::assertLogin($login);

        return $this->api->hasToken() ? Target::account($login) : Target::unverified($login);
    }

    /**
     * For fork: the account must be the user's own or an organization.
     */
    public function resolve(string $login): Target
    {
        self::assertLogin($login);
        if (!$this->api->hasToken()) {
            return Target::unverified($login);
        }
        [$user, $scopes] = $this->api->getAuthenticatedUserAndScopes();
        $check = TokenCheck::scopes($scopes);
        if ($check[1] === 'fail') {
            throw new InsufficientScopes('The GitHub token cannot fork: ' . $check[2] . '. Run `fork-exponential doctor` for details.');
        }
        $me = (string) ($user['login'] ?? '');
        if (strcasecmp($me, $login) === 0) {
            return Target::user($me);
        }
        $account = $this->api->getAccount($login);
        if ($account === null) {
            throw new UsageException(sprintf('The GitHub account "%s" does not exist.', $login));
        }
        if (($account['type'] ?? '') !== 'Organization') {
            throw new UsageException(sprintf(
                '"%s" is another user. Forks can go to your own account (%s) or to an organization you belong to.',
                $login,
                $me
            ));
        }

        return Target::organization((string) ($account['login'] ?? $login));
    }

    private static function assertLogin(string $login): void
    {
        if (!preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})$/', $login)) {
            throw new UsageException(sprintf('"%s" is not a valid GitHub login.', $login));
        }
    }
}
