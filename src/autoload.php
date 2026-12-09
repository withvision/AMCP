<?php
declare(strict_types=1);

// Tiny PSR-4-ish autoloader for AudistoMcp\* – no Composer on the server, on purpose.
spl_autoload_register(static function (string $class): void {
    $prefix = 'AudistoMcp\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
