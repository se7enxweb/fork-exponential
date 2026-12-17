<?php

declare(strict_types=1);

namespace Se7enxweb\ForkExponential\Catalog;

use Se7enxweb\ForkExponential\ExitCode;
use Se7enxweb\ForkExponential\ForkExponentialException;

final class CatalogException extends \RuntimeException implements ForkExponentialException
{
    public function exitCode(): int
    {
        return ExitCode::USAGE;
    }
}
