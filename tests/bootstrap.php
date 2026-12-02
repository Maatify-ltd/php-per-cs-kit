<?php

declare(strict_types=1);

// Dependency-free class loader for the repository's own tests. The checkout must never need composer.lock or vendor/
// (the local gate refuses to run when either exists), so the tests do not use Composer's autoloader.
spl_autoload_register(static function (string $class): void {
    $maps = ['Maatify\\PerCsKit\\Tests\\' => __DIR__ . '/', 'Maatify\\PerCsKit\\' => dirname(__DIR__) . '/src/'];
    foreach ($maps as $prefix => $directory) {
        if (str_starts_with($class, $prefix)) {
            $file = $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});
