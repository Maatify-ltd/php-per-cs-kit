<?php

declare(strict_types=1);

use Maatify\PerCsKit\Cli\Application;

// Entry point of `per-cs-kit`. The Composer autoloader serves an installed package; a checkout without `vendor/` (this
// repository's own gate never needs one) loads the package classes from src/ with the same PSR-4 map.
foreach ([dirname(__DIR__) . '/vendor/autoload.php', dirname(__DIR__, 3) . '/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;
        break;
    }
}
if (!class_exists(Application::class)) {
    spl_autoload_register(static function (string $class): void {
        $prefix = 'Maatify\\PerCsKit\\';
        if (str_starts_with($class, $prefix)) {
            $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
        }
    });
}

$arguments = [];
foreach (array_slice(array_values((array) ($_SERVER['argv'] ?? [])), 1) as $argument) {
    $arguments[] = is_string($argument) ? $argument : '';
}
exit(Application::native(
    static function (string $text): void {
        fwrite(STDOUT, $text);
    },
    static function (string $text): void {
        fwrite(STDERR, $text);
    },
)->run($arguments));
