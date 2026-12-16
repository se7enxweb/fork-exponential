<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Model;

/**
 * What happened to one repository. String constants rather than an enum: the
 * tool supports PHP 8.0.
 */
final class Outcome
{
    public const CREATED = 'created';
    public const EXISTS = 'exists';
    public const PLANNED = 'planned';
    public const SYNCED = 'synced';
    public const UP_TO_DATE = 'up-to-date';
    public const MISSING = 'missing';
    public const OK = 'ok';
    public const FAILED = 'failed';

    private const LABELS = [
        self::CREATED => 'PASS',
        self::SYNCED => 'PASS',
        self::UP_TO_DATE => 'PASS',
        self::OK => 'PASS',
        self::EXISTS => 'SKIP',
        self::MISSING => 'SKIP',
        self::PLANNED => 'DRY ',
        self::FAILED => 'FAIL',
    ];

    private function __construct()
    {
    }

    public static function label(string $outcome): string
    {
        return self::LABELS[$outcome] ?? 'INFO';
    }

    public static function isKnown(string $outcome): bool
    {
        return isset(self::LABELS[$outcome]);
    }
}
