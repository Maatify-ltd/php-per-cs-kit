<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Source;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;

/**
 * Deterministic, read-only traversal that captures every PHP source file below one root directory.
 *
 * Files are captured when their name ends with the lower-case `.php` suffix; every other regular file is out of
 * scope and ignored. Anything that cannot be read exactly is refused with an Error diagnostic instead of being
 * skipped: a symbolic link, a special file, an entry name with a control character that breaks line-oriented
 * reports, a directory that cannot be listed, a file that cannot be read, a file over the size bound, a file with a
 * NUL byte, and a tree deeper than the depth bound. The traversal never writes, never follows a symbolic link and
 * orders entries bytewise, so the same tree always yields the same files and diagnostics in the same order.
 */
final class SourceInventory
{
    /**
     * Default upper bound for the size of one captured file, in bytes.
     */
    public const int DEFAULT_MAX_FILE_BYTES = 2097152;

    /**
     * Upper bound for directory nesting below the root.
     */
    public const int MAX_DEPTH = 64;

    /**
     * Captures the PHP files below a root directory.
     *
     * @param string $root Directory to traverse; it must be a real directory and not a symbolic link.
     * @param int $maxFileBytes Largest accepted file size in bytes; a larger file is refused.
     *
     * @return InventoryResult Files in bytewise relative-path order plus every refusal, also in traversal order.
     */
    public static function collect(string $root, int $maxFileBytes = self::DEFAULT_MAX_FILE_BYTES): InventoryResult
    {
        $files = [];
        $diagnostics = [];

        if (is_link($root)) {
            $diagnostics[] = self::refusal('ROOT_SYMLINK', '', 'The source root is a symbolic link.');
        } elseif (!is_dir($root)) {
            $diagnostics[] = self::refusal('ROOT_NOT_DIRECTORY', '', 'The source root is not a directory.');
        } else {
            self::walk(rtrim($root, '/'), '', 0, $maxFileBytes, $files, $diagnostics);
        }

        return new InventoryResult($files, $diagnostics);
    }

    /**
     * Visits one directory, recursing in bytewise entry order and appending to the shared result lists.
     *
     * @param list<SourceFile> $files Captured files, appended to.
     * @param list<Diagnostic> $diagnostics Refusals, appended to.
     */
    private static function walk(string $directory, string $relative, int $depth, int $maxFileBytes, array &$files, array &$diagnostics): void
    {
        if ($depth > self::MAX_DEPTH) {
            $diagnostics[] = self::refusal('DEPTH_EXCEEDED', $relative, 'The directory nesting exceeds the supported depth.');

            return;
        }

        $entries = self::list($directory);
        if ($entries === null) {
            $diagnostics[] = self::refusal('UNREADABLE_DIRECTORY', $relative, 'The directory cannot be listed.');

            return;
        }

        foreach ($entries as $name) {
            $path = $relative === '' ? $name : $relative . '/' . $name;
            if (preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
                $diagnostics[] = self::refusal('ENTRY_NAME_REFUSED', self::printable($path), 'The entry name contains a control character.');
                continue;
            }

            $full = $directory . '/' . $name;
            if (is_link($full)) {
                $diagnostics[] = self::refusal('SYMLINK_REFUSED', $path, 'A symbolic link is never followed.');
            } elseif (is_dir($full)) {
                self::walk($full, $path, $depth + 1, $maxFileBytes, $files, $diagnostics);
            } elseif (!is_file($full)) {
                $diagnostics[] = self::refusal('SPECIAL_FILE_REFUSED', $path, 'The entry is neither a regular file nor a directory.');
            } elseif (str_ends_with($name, '.php')) {
                self::capture($full, $path, $maxFileBytes, $files, $diagnostics);
            }
        }
    }

    /**
     * Reads one PHP file exactly or records why it was refused.
     *
     * @param list<SourceFile> $files Captured files, appended to.
     * @param list<Diagnostic> $diagnostics Refusals, appended to.
     */
    private static function capture(string $full, string $path, int $maxFileBytes, array &$files, array &$diagnostics): void
    {
        $size = self::quietly(static fn(): int|false => filesize($full));
        if (!is_int($size)) {
            $diagnostics[] = self::refusal('UNREADABLE_FILE', $path, 'The file size cannot be read.');

            return;
        }
        if ($size > $maxFileBytes) {
            $diagnostics[] = self::refusal('FILE_TOO_LARGE', $path, sprintf('The file exceeds the %d byte bound.', $maxFileBytes));

            return;
        }

        $contents = self::quietly(static fn(): string|false => file_get_contents($full));
        if (!is_string($contents) || strlen($contents) !== $size) {
            $diagnostics[] = self::refusal('UNREADABLE_FILE', $path, 'The file cannot be read completely.');

            return;
        }
        if (str_contains($contents, "\0")) {
            $diagnostics[] = self::refusal('NUL_BYTE_REFUSED', $path, 'The file contains a NUL byte.');

            return;
        }

        $files[] = new SourceFile($path, $contents);
    }

    /**
     * Lists a directory's entries without dot entries, sorted bytewise, or null when it cannot be listed.
     *
     * @return list<string>|null
     */
    private static function list(string $directory): ?array
    {
        $entries = self::quietly(static fn(): array|false => scandir($directory, SCANDIR_SORT_NONE));
        if (!is_array($entries)) {
            return null;
        }
        $entries = array_values(array_filter($entries, static fn(string $name): bool => $name !== '.' && $name !== '..'));
        sort($entries, SORT_STRING);

        return $entries;
    }

    /**
     * Runs a filesystem call and returns its result while turning PHP warnings into the call's own failure value.
     *
     * @template T
     * @param \Closure(): T $call
     *
     * @return T
     */
    private static function quietly(\Closure $call): mixed
    {
        set_error_handler(static fn(): bool => true);
        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Replaces control characters in a path so that a report line stays on one line.
     */
    private static function printable(string $path): string
    {
        return (string) preg_replace_callback(
            '/[\x00-\x1F\x7F]/',
            static fn(array $match): string => sprintf('\\x%02X', ord($match[0])),
            $path,
        );
    }

    /**
     * Builds an Error diagnostic for a refused input.
     */
    private static function refusal(string $code, string $path, string $message): Diagnostic
    {
        return new Diagnostic(Outcome::Error, $code, $path, 0, $message);
    }
}
