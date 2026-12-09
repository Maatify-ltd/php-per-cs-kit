<?php

declare(strict_types=1);

use Maatify\PerCsKit\Cli\ComposedVerification;
use Maatify\PerCsKit\Source\SourceInventory;

// Own-source completeness guard: lists every tracked file outside the verified roots that is PHP source by the same
// predicates the composed command uses to identify PHP by itself (a selected `.php` name in any letter case, a PHP-associated
// suffix, bytes that start as PHP: a `#!` line naming a PHP interpreter or a PHP opening tag, or an `html`, `htm` or `xhtml`
// template with a real PHP block), so that PHP kept outside the roots can never be left out of the verdict. It knows nothing
// of the files a consumer would declare with `--php-source` (this repository declares none). The deliberately unmaintained
// inputs (the Phase 3 specimens, the one excluded prefix the caller names) are the only exception.
// The check fails closed: a tracked entry it cannot read exactly, a submodule, an entry reached through a directory that is
// a symbolic link in the working tree, a tracked PHP source that is missing beneath a verified root or whose working entry is
// no longer a file (a directory in its place), or a failing `git` is an error, never a smaller universe. The index mode and
// the actual entry kind are reconciled: a regular file that replaces an indexed link is read like any tracked file, and a
// submodule is an error wherever it stands outside the excluded prefixes. Entries present beneath a verified root are the
// command's to read; a deletion that is staged is no longer tracked and is not a finding. Nothing is written.
// Exit 0: no unverified PHP. Exit 1: unverified PHP exists. Exit 2: the universe could not be established.
// Usage: php scripts/find-unverified-php.php <repository root> <excluded prefix, comma separated> <verified root>...
$arguments = array_slice((array) ($_SERVER['argv'] ?? []), 1);
$repository = is_string($arguments[0] ?? null) ? $arguments[0] : '';
$excluded = is_string($arguments[1] ?? null) && $arguments[1] !== '' ? explode(',', $arguments[1]) : [];
$verified = array_values(array_filter(array_slice($arguments, 2), is_string(...)));
if ($repository === '' || !is_dir($repository) || $verified === []) {
    fwrite(STDERR, "usage: find-unverified-php.php <repository root> <excluded prefixes> <verified root>...\n");
    exit(2);
}
foreach (['Source/SourceInventory', 'Source/InventoryResult', 'Source/SourceFile', 'Report/Diagnostic', 'Report/Outcome', 'Report/OneLine', 'Cli/ComposedVerification'] as $class) {
    if (!class_exists('Maatify\\PerCsKit\\' . str_replace('/', '\\', $class), false)) {
        require_once dirname(__DIR__) . '/src/' . $class . '.php';
    }
}

// Git's standard output exactly as written (NUL delimiters, trailing white space and line feeds inside names and contents kept)
// and its exit status. PHP's exec() returns lines with their trailing white space trimmed, so it is not a byte-preserving
// transport; the standard error is discarded and never mixed into the bytes.
$git = static function (array $arguments) use ($repository): array {
    $process = proc_open(['git', '-C', $repository, ...$arguments], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    if (!is_resource($process)) {
        return [-1, ''];
    }
    $bytes = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $exit = proc_close($process);

    return [$bytes === false ? -1 : $exit, $bytes === false ? '' : $bytes];
};
[$status, $listing] = $git(['ls-files', '-z', '--stage']);
if ($status !== 0) {
    fwrite(STDERR, "ERROR: the tracked files cannot be listed (git exited with status $status)\n");
    exit(2);
}

$underPrefix = static function (string $path, array $prefixes): bool {
    foreach ($prefixes as $prefix) {
        if (str_starts_with($path, rtrim($prefix, '/') . '/')) {
            return true;
        }
    }

    return false;
};
$linkedAncestor = static function (string $repository, string $path): ?string {
    $walked = '';
    $directories = explode('/', dirname($path));
    foreach ($directories as $segment) {
        if ($segment === '.' || $segment === '') {
            continue;
        }
        $walked = $walked === '' ? $segment : $walked . '/' . $segment;
        if (is_link($repository . '/' . $walked)) {
            return $walked;
        }
    }

    return null;
};
$suffixes = ComposedVerification::PHP_ASSOCIATED_SUFFIXES;
$unverified = [];
$problems = [];
foreach (explode("\0", $listing) as $entry) {
    if ($entry === '') {
        continue;
    }
    $tab = strpos($entry, "\t");
    if ($tab === false) {
        $problems[] = 'an entry of the tracked listing cannot be parsed';
        continue;
    }
    $fields = explode(' ', substr($entry, 0, $tab));
    $mode = $fields[0];
    $object = $fields[1] ?? '';
    $path = substr($entry, $tab + 1);
    if ($underPrefix($path, $excluded)) {
        continue;
    }
    $byName = SourceInventory::isSelectedName($path) || in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $suffixes, true);
    if ($mode === '160000') {
        // A submodule is not inspectable wherever it stands, beneath a verified root included.
        $problems[] = "$path is a submodule: its content cannot be inspected";
        continue;
    }
    $linked = $linkedAncestor($repository, $path);
    if ($linked !== null) {
        $problems[] = "$path is reached through the symbolic link $linked, a directory that the index does not track as one";
        continue;
    }
    $actual = @lstat($repository . '/' . $path);
    if ($underPrefix($path, $verified)) {
        // A regular file present beneath a root is the command's to read. An entry that is indexed but gone, or whose working
        // entry is no longer a file or a link (a directory in its place), must not shrink the universe unseen.
        $absent = $actual === false;
        if ($absent || !(is_file($repository . '/' . $path) || is_link($repository . '/' . $path))) {
            [$blobStatus, $indexed] = $git(['cat-file', 'blob', $object]);
            $state = $absent ? 'is missing from the working tree' : 'has a working tree entry that is not a regular file';
            if ($blobStatus !== 0) {
                $problems[] = "$path $state and its indexed content cannot be read";
            } elseif ($byName || SourceInventory::isUnselectedPhp($path, $indexed)) {
                $problems[] = $absent
                    ? "$path is a tracked PHP source under a verified root but is missing from the working tree"
                    : "$path is a tracked PHP source under a verified root but its working tree entry is not a regular file";
            }
        }
        continue;
    }
    if ($mode === '120000' && ($actual === false || is_link($repository . '/' . $path))) {
        // An indexed link that is still a link (or gone) is judged by its name; a regular entry in its place is read below.
        if ($byName) {
            $unverified[] = $path;
        }
        continue;
    }
    $full = $repository . '/' . $path;
    if (is_link($full)) {
        $problems[] = "$path is tracked as a regular file but the working tree entry is a symbolic link";
        continue;
    }
    $size = is_file($full) ? filesize($full) : false;
    if ($size === false || $size > SourceInventory::DEFAULT_MAX_FILE_BYTES) {
        $problems[] = "$path cannot be read within the size bound";
        continue;
    }
    $contents = file_get_contents($full);
    if (!is_string($contents) || strlen($contents) !== $size) {
        $problems[] = "$path cannot be read completely";
        continue;
    }
    if ($byName || SourceInventory::isUnselectedPhp($path, $contents)) {
        $unverified[] = $path;
    }
}
foreach ($problems as $problem) {
    fwrite(STDERR, 'ERROR: ' . \Maatify\PerCsKit\Report\OneLine::escape($problem) . "\n");
}
foreach ($unverified as $path) {
    fwrite(STDOUT, 'UNVERIFIED ' . \Maatify\PerCsKit\Report\OneLine::escape($path) . "\n");
}
exit($problems !== [] ? 2 : ($unverified !== [] ? 1 : 0));
