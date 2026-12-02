<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests;

/**
 * Tracks temporary directories created by tests and removes them, symbolic links included, without following links.
 */
final class TemporaryDirectories
{
    /** @var list<string> */
    private static array $paths = [];

    /**
     * Records a directory for removal at the end of the run.
     */
    public static function register(string $path): void
    {
        self::$paths[] = $path;
    }

    /**
     * Removes every recorded directory tree.
     */
    public static function cleanUp(): void
    {
        foreach (self::$paths as $path) {
            self::remove($path);
        }
        self::$paths = [];
    }

    private static function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) ?: [] as $name) {
                if ($name !== '.' && $name !== '..') {
                    self::remove($path . '/' . $name);
                }
            }
            rmdir($path);

            return;
        }
        if (file_exists($path) || is_link($path)) {
            unlink($path);
        }
    }
}
