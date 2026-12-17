<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential;

/**
 * Process exit codes. Scripts depend on them; never renumber.
 */
final class ExitCode
{
    /** Everything succeeded or was skipped. */
    public const SUCCESS = 0;
    /** At least one repository failed; the others were processed. */
    public const FAILURE = 1;
    /** Wrong command, option, group, repository name or repository list. */
    public const USAGE = 2;
    /** No token, or GitHub refused it. */
    public const AUTH = 3;
    /** The rate limit is used up for longer than --max-wait. */
    public const RATE_LIMIT = 4;
    /** GitHub could not be reached, or kept failing after the retries. */
    public const UNAVAILABLE = 5;
    /** A bug: please report it. */
    public const INTERNAL = 70;

    private const NAMES = [
        self::SUCCESS => 'success',
        self::FAILURE => 'failure',
        self::USAGE => 'usage',
        self::AUTH => 'auth',
        self::RATE_LIMIT => 'rate-limit',
        self::UNAVAILABLE => 'unavailable',
        self::INTERNAL => 'internal',
    ];

    private function __construct()
    {
    }

    public static function name(int $code): string
    {
        return self::NAMES[$code] ?? 'unknown';
    }
}
