<?php

declare(strict_types=1);

// Lifecycle of the result files of the evidence utilities. A result file is the report of ONE attempt: a stale report of an
// earlier successful attempt must never survive a later attempt that fails, and a report that was only partly written must never
// look complete. The path is validated, any previous regular file is removed before the attempt starts (so every refusal leaves
// no report at all), and a report is written to a temporary file of the same directory, compared byte for byte, and only then
// renamed into place. Nothing here is an approval mechanism.

/**
 * Validates a result path and removes the previous report, or returns the reason the path is refused.
 *
 * A symbolic link, a directory, a special file and a path whose parent is not a directory are refused untouched.
 */
function prepareEvidenceOutput(string $path): ?string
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
    if (file_exists($path)) {
        if (!is_file($path)) {
            return "the result path $path exists and is not a regular file";
        }
        if (!@unlink($path)) {
            return "the previous result file $path cannot be removed";
        }
    }

    return null;
}

/**
 * Writes a report completely (temporary file, byte comparison, rename) or returns the reason it could not.
 */
function writeEvidenceOutput(string $path, string $contents): ?string
{
    $temporary = $path . '.partial-' . getmypid();
    $written = @file_put_contents($temporary, $contents, LOCK_EX);
    if ($written !== strlen($contents)) {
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
