<?php
declare(strict_types=1);

spl_autoload_register(static function (string $className): void {
    $prefix = 'App\\';
    if (!str_starts_with($className, $prefix)) {
        return;
    }

    $relativePath = substr($className, strlen($prefix));
    if ($relativePath === false) {
        return;
    }

    $filePath = __DIR__ . '/' . str_replace('\\', '/', $relativePath) . '.php';
    if (is_file($filePath)) {
        require_once $filePath;
    }
});

