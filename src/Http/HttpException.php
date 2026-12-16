<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Http;

use Se7enxweb\ForkExponential\ExitCode;
use Se7enxweb\ForkExponential\ForkExponentialException;

/**
 * The request never got an HTTP answer (DNS, TLS, timeout, connection reset).
 */
final class HttpException extends \RuntimeException implements ForkExponentialException
{
    public function exitCode(): int
    {
        return ExitCode::UNAVAILABLE;
    }
}
