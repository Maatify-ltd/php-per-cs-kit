<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Source;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;

/**
 * Deterministic, read-only traversal that captures every PHP source file below one root directory.
 *
 * File universe and source selection: every regular file below the root is validated with the same bounded read
 * (readable, within the size bound, no NUL byte), whatever its name. Only a file whose name ends with the suffix
 * `.php`, compared without regard to case, is captured as PHP source and later tokenized. Every other regular file
 * is validated, never examined as PHP, and its path is listed in {@see InventoryResult::$ignored}. A file that is
 * not selected by name but is positively identifiable as PHP from its first bytes (a `#!` line naming a PHP
 * interpreter, or a PHP opening tag at the very start) is additionally listed in {@see InventoryResult::$unselectedPhp},
 * so the caller can never count it as data: PHP kept under another name is reported, not silently omitted. Identification
 * reads only the start of the file, plus the real PHP blocks (opening tokens of the engine's tokenizer) of markup templates named `html`,
 * `htm` or `xhtml`; prose or data that merely contains an example of PHP further in is not PHP. A PHP
 * file with neither a selected name nor such a start is not identifiable, a stated limit. An inventory that captures no
 * PHP file and has no refusal is reported as `EMPTY_INVENTORY` (Unresolved), never as a clean pass.
 *
 * Refusals: anything that cannot be read exactly is refused with an Error diagnostic instead of being skipped: a
 * symbolic link, a special file, an entry name with a control character that breaks line-oriented reports, a
 * directory that cannot be listed, a file that cannot be read, a file over the size bound, a file with a NUL byte,
 * and a tree deeper than the depth bound.
 *
 * Root policy (lexical): the root is normalised by dropping empty and `.` segments, so `link`, `link/`, `link//`
 * and `link/.` name the same entry and are all checked as a symbolic link. A `..` segment, an empty path, a NUL
 * byte and a stream-wrapper form such as `phar://` or `file://` are refused as `ROOT_PATH_REFUSED`. Symbolic links
 * in the directories above the root are the caller's choice and are not refused; only the root entry itself and
 * everything below it are subject to the never-follow rule.
 *
 * Boundary: the tree is assumed stable while it is read. A change that is detectable here (a file whose size
 * differs from the bytes read) is refused; no further race hardening is attempted.
 *
 * The traversal never writes and never follows a symbolic link. Files are ordered by their complete relative path
 * compared bytewise, not by directory traversal order, so the same tree always yields the same files and
 * diagnostics in the same order.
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
     * Suffixes of markup templates. A real PHP block in a file with one of these names is maintained mixed source (PHP inside
     * markup); the same block in any other name (Markdown, JSON, a shell script that prints a tag) is a documentation example or data.
     */
    public const array MARKUP_SUFFIXES = ['html', 'htm', 'xhtml'];

    private const string SHEBANG = '/\A#![ \t]*(?:\S*\/)?(?:env[ \t]+(?:-\S+[ \t]+)*)?php[0-9.]*(?:[ \t][^\r\n]*)?(?:\r?\n|\z)/';

    private const string OPEN_TAG = '/\A(?:\xEF\xBB\xBF)?[ \t\r\n]*<\?(?:php(?=\s|\z)|=)/i';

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
        $ignored = [];
        $unselected = [];
        $diagnostics = [];

        $normalized = self::normalizeRoot($root);
        if ($normalized === null) {
            $diagnostics[] = self::refusal('ROOT_PATH_REFUSED', '', 'The source root is empty, contains a NUL byte or a parent segment, or is a stream-wrapper path.');
        } elseif (is_link($normalized)) {
            $diagnostics[] = self::refusal('ROOT_SYMLINK', '', 'The source root is a symbolic link.');
        } elseif (!is_dir($normalized)) {
            $diagnostics[] = self::refusal('ROOT_NOT_DIRECTORY', '', 'The source root is not a directory.');
        } else {
            self::walk($normalized, '', 0, $maxFileBytes, $files, $ignored, $unselected, $diagnostics);
            if ($files === [] && $diagnostics === []) {
                $diagnostics[] = new Diagnostic(Outcome::Unresolved, 'EMPTY_INVENTORY', '', 0, 'The root contains no PHP source file, so nothing was examined.');
            }
        }

        usort($files, static fn(SourceFile $left, SourceFile $right): int => strcmp($left->path, $right->path));
        sort($ignored, SORT_STRING);
        sort($unselected, SORT_STRING);
        usort($diagnostics, Diagnostic::compare(...));

        return new InventoryResult($files, $ignored, $diagnostics, $unselected);
    }

    /**
     * Tells whether a path is selected as PHP source by its name: the suffix `.php`, compared without regard to case.
     */
    public static function isSelectedName(string $path): bool
    {
        return strcasecmp(substr($path, -4), '.php') === 0;
    }

    /**
     * Tells whether a file that is not selected by name is nevertheless PHP source the lanes would not examine: it starts as
     * PHP ({@see self::identifiesPhp()}) or it is a markup template that holds a real PHP block ({@see self::identifiesMixedPhp()}).
     */
    public static function isUnselectedPhp(string $name, string $contents): bool
    {
        return self::identifiesPhp($contents) || self::identifiesMixedPhp($name, $contents);
    }

    /**
     * Tells whether a markup template (an `html`, `htm` or `xhtml` name, compared without regard to case) holds a real PHP block:
     * an opening tag token of the engine's own tokenizer, so an escaped example (`&lt;?php`) is not one. The same bytes under any other name
     * are not judged: a PHP example in prose, JSON or a script is not maintained source, and no tag counts without its name.
     */
    public static function identifiesMixedPhp(string $name, string $contents): bool
    {
        if (!in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), self::MARKUP_SUFFIXES, true)) {
            return false;
        }
        foreach (\PhpToken::tokenize($contents) as $token) {
            if ($token->is([T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tells whether the bytes identify a PHP source from their start alone: a `#!` line whose interpreter is `php`
     * (directly, versioned such as `php8.4`, or through `env` with options), or a PHP opening tag (`<?php` or `<?=`,
     * in any letter case) as the first token after an optional byte order mark and whitespace.
     */
    public static function identifiesPhp(string $contents): bool
    {
        return preg_match(self::SHEBANG, $contents) === 1 || preg_match(self::OPEN_TAG, $contents) === 1;
    }

    /**
     * Tells whether the root, in the form it was given, is refused by the root policy (empty, a NUL byte, a parent segment or a
     * stream-wrapper path). A caller that normalises roots itself must ask before normalising: the normalised form of a refused
     * root can be a valid, different path.
     */
    public static function refusesRoot(string $root): bool
    {
        return self::normalizeRoot($root) === null;
    }

    /**
     * Normalises the root lexically without resolving any symbolic link, or returns null when the form is refused.
     */
    private static function normalizeRoot(string $root): ?string
    {
        if ($root === '' || str_contains($root, "\0") || preg_match('#\A[A-Za-z][A-Za-z0-9+.\-]*://#', $root) === 1) {
            return null;
        }
        $segments = [];
        foreach (explode('/', $root) as $segment) {
            if ($segment === '..') {
                return null;
            }
            if ($segment !== '' && $segment !== '.') {
                $segments[] = $segment;
            }
        }
        $joined = implode('/', $segments);
        if (str_starts_with($root, '/')) {
            return '/' . $joined;
        }

        return $joined === '' ? '.' : $joined;
    }

    /**
     * Visits one directory, recursing in bytewise entry order and appending to the shared result lists.
     *
     * @param list<SourceFile> $files Captured files, appended to.
     * @param list<string> $ignored Paths of regular files that are not selected as PHP source, appended to.
     * @param list<string> $unselected Paths of the ignored files that are identifiable PHP, appended to.
     * @param list<Diagnostic> $diagnostics Refusals, appended to.
     */
    private static function walk(string $directory, string $relative, int $depth, int $maxFileBytes, array &$files, array &$ignored, array &$unselected, array &$diagnostics): void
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

            $full = ($directory === '/' ? '' : $directory) . '/' . $name;
            if (is_link($full)) {
                $diagnostics[] = self::refusal('SYMLINK_REFUSED', $path, 'A symbolic link is never followed.');
            } elseif (is_dir($full)) {
                self::walk($full, $path, $depth + 1, $maxFileBytes, $files, $ignored, $unselected, $diagnostics);
            } elseif (!is_file($full)) {
                $diagnostics[] = self::refusal('SPECIAL_FILE_REFUSED', $path, 'The entry is neither a regular file nor a directory.');
            } else {
                $contents = self::read($full, $path, $maxFileBytes, $diagnostics);
                if ($contents === null) {
                    continue;
                }
                if (self::isSelectedName($name)) {
                    $files[] = new SourceFile($path, $contents);
                } else {
                    $ignored[] = $path;
                    if (self::isUnselectedPhp($name, $contents)) {
                        $unselected[] = $path;
                    }
                }
            }
        }
    }

    /**
     * Reads one regular file exactly, or records why it was refused and returns null.
     *
     * @param list<Diagnostic> $diagnostics Refusals, appended to.
     */
    private static function read(string $full, string $path, int $maxFileBytes, array &$diagnostics): ?string
    {
        $size = self::quietly(static fn(): int|false => filesize($full));
        if (!is_int($size)) {
            $diagnostics[] = self::refusal('UNREADABLE_FILE', $path, 'The file size cannot be read.');

            return null;
        }
        if ($size > $maxFileBytes) {
            $diagnostics[] = self::refusal('FILE_TOO_LARGE', $path, sprintf('The file exceeds the %d byte bound.', $maxFileBytes));

            return null;
        }

        $contents = self::quietly(static fn(): string|false => file_get_contents($full));
        if (!is_string($contents) || strlen($contents) !== $size) {
            $diagnostics[] = self::refusal('UNREADABLE_FILE', $path, 'The file cannot be read completely.');

            return null;
        }
        if (str_contains($contents, "\0")) {
            $diagnostics[] = self::refusal('NUL_BYTE_REFUSED', $path, 'The file contains a NUL byte.');

            return null;
        }

        return $contents;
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
