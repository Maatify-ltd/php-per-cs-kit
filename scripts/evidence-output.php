<?php

declare(strict_types=1);

// Lifecycle of the result files of the evidence utilities. A result file is the report of ONE attempt: a stale report of an
// earlier successful attempt must never survive a later attempt that fails, and a report that was only partly written must never
// look complete.
//
// Two steps, in this order, so that an unsafe path is never touched:
//   1. checkEvidenceOutput validates the path WITHOUT changing anything: it must not be empty, a symbolic link, a directory or a
//      special file, its directory must exist, and it must not be the same file as any input or any other output (compared by
//      resolved path and by device and inode, so `/a/./r.tsv`, a link to an input and a hard link are all the same file).
//   2. removePreviousEvidence removes the report of an earlier attempt. After a successful removal every refusal of the run leaves
//      no report. If the removal fails (the directory or the file is not writable for this user) the run is refused with exit 2, the
//      old file stays on disk with its bytes unchanged, and it is not evidence of this attempt; nothing changes permissions.
// The report itself is written to a NEW temporary file of the same directory (exclusive creation: an existing entry of that
// name, a link included, is never opened or followed), compared byte for byte, and only then renamed into place.
// Nothing here is an approval mechanism.

/**
 * Returns the canonical identity of a path that may not exist yet: the resolved path of an existing entry, or the resolved
 * directory plus the file name.
 */
function evidenceCanonicalPath(string $path): ?string
{
    if (file_exists($path)) {
        $real = realpath($path);

        return $real === false ? null : $real;
    }
    $directory = realpath(dirname($path));

    return $directory === false ? null : rtrim($directory, '/') . '/' . basename($path);
}

/**
 * Tells whether two paths are the same file: the same resolved path, or the same device and inode.
 */
function evidenceSameFile(string $first, string $second): bool
{
    $one = evidenceCanonicalPath($first);
    $two = evidenceCanonicalPath($second);
    if ($one !== null && $one === $two) {
        return true;
    }
    $a = @stat($first);
    $b = @stat($second);

    return $a !== false && $b !== false && $a['dev'] === $b['dev'] && $a['ino'] === $b['ino'];
}

/**
 * Validates a result path against the inputs and the other outputs, changing nothing, or returns the reason it is refused.
 *
 * @param list<string> $protected Paths that must never be a result file: every input and every other output.
 */
function checkEvidenceOutput(string $path, array $protected = []): ?string
{
    if ($path === '' || str_contains($path, "\0")) {
        return 'the result path is empty or contains a NUL byte';
    }
    if (is_link($path)) {
        return "the result path $path is a symbolic link";
    }
    if (!is_dir(dirname($path))) {
        return "the directory of the result path $path does not exist";
    }
    if (file_exists($path) && !is_file($path)) {
        return "the result path $path exists and is not a regular file";
    }
    foreach ($protected as $other) {
        if (evidenceSameFile($path, $other)) {
            return "the result path $path is the same file as $other, which is an input or another result";
        }
    }

    return null;
}

/**
 * Removes the report of an earlier attempt, or returns the reason it cannot be removed. The path was validated first.
 */
function removePreviousEvidence(string $path): ?string
{
    if (file_exists($path) && !@unlink($path)) {
        return "the previous result file $path cannot be removed";
    }

    return null;
}

/**
 * Validates a result path and removes the previous report, or returns the reason the path is refused.
 *
 * @param list<string> $protected Paths that must never be a result file.
 */
function prepareEvidenceOutput(string $path, array $protected = []): ?string
{
    return checkEvidenceOutput($path, $protected) ?? removePreviousEvidence($path);
}

/**
 * Writes a report completely (new temporary file, byte comparison, rename) or returns the reason it could not.
 *
 * @param string|null $temporary The temporary path; chosen at random when null. A given path exists for the controls that
 *                               plant an entry there: it is never opened when it already exists, and never removed.
 */
function writeEvidenceOutput(string $path, string $contents, ?string $temporary = null): ?string
{
    $temporary ??= $path . '.partial-' . getmypid() . '-' . bin2hex(random_bytes(8));
    $handle = @fopen($temporary, 'xb');
    if ($handle === false) {
        return "cannot create the temporary file $temporary (it may already exist; it was left untouched)";
    }
    $remaining = $contents;
    while ($remaining !== '') {
        $count = @fwrite($handle, $remaining);
        if ($count === false || $count === 0) {
            fclose($handle);
            @unlink($temporary);

            return "cannot write $path completely";
        }
        $remaining = substr($remaining, $count);
    }
    if (!@fflush($handle) || !fclose($handle)) {
        @unlink($temporary);

        return "cannot write $path completely";
    }
    if (@file_get_contents($temporary) !== $contents) {
        @unlink($temporary);

        return "the report written for $path does not read back identically";
    }
    if (!@rename($temporary, $path)) {
        @unlink($temporary);

        return "cannot move the finished report into $path";
    }

    return null;
}
