<?php

declare(strict_types=1);

use Maatify\PerCsKit\Cli\ComposedVerification;
use Maatify\PerCsKit\Source\SourceInventory;

// Own-source completeness guard: lists every tracked file outside the verified roots that is PHP source by the same
// predicates the composed command uses (a selected `.php` name in any letter case, a PHP-associated suffix, or bytes
// that start as PHP: a `#!` line naming a PHP interpreter or a PHP opening tag), so that PHP kept outside the roots can
// never be left out of the verdict. The deliberately unmaintained inputs (the Phase 3 specimens) are the only exception.
// The check fails closed: a tracked entry it cannot read exactly, a submodule, or a failing `git` is an error, never a
// smaller universe. Nothing is written.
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
foreach (['Source/SourceInventory', 'Source/InventoryResult', 'Source/SourceFile', 'Report/Diagnostic', 'Report/Outcome', 'Cli/ComposedVerification'] as $class) {
    if (!class_exists('Maatify\\PerCsKit\\' . str_replace('/', '\\', $class), false)) {
        require_once dirname(__DIR__) . '/src/' . $class . '.php';
    }
}

$listing = [];
$status = 0;
exec('git -C ' . escapeshellarg($repository) . ' ls-files -z --stage', $listing, $status);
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
$suffixes = ComposedVerification::PHP_ASSOCIATED_SUFFIXES;
$unverified = [];
$problems = [];
foreach (explode("\0", implode("\n", $listing)) as $entry) {
    if ($entry === '') {
        continue;
    }
    $tab = strpos($entry, "\t");
    if ($tab === false) {
        $problems[] = 'an entry of the tracked listing cannot be parsed';
        continue;
    }
    $mode = substr($entry, 0, 6);
    $path = substr($entry, $tab + 1);
    if ($underPrefix($path, $verified) || $underPrefix($path, $excluded)) {
        continue;
    }
    $byName = SourceInventory::isSelectedName($path) || in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $suffixes, true);
    if ($mode === '160000') {
        $problems[] = "$path is a submodule: its content cannot be inspected";
        continue;
    }
    if ($mode === '120000') {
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
    fwrite(STDERR, "ERROR: $problem\n");
}
foreach ($unverified as $path) {
    fwrite(STDOUT, "UNVERIFIED $path\n");
}
exit($problems !== [] ? 2 : ($unverified !== [] ? 1 : 0));
