<?php

declare(strict_types=1);

/*
 * Fallback PSR-4 autoloader, used by the PHAR and by a plain git clone without
 * `composer install`. Composer's own autoloader is preferred when it exists.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'Se7enxweb\\ForkExponential\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
