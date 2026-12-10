<?php

declare(strict_types=1);

// Command-line form of the established result lifecycle of scripts/evidence-output.php for shell wrappers: validates the result
// path WITHOUT touching it, and only then removes the report of an earlier attempt.
//
// Usage: <NUL-separated list of input paths, relative to the base directory, on standard input> | php evidence-output-prepare.php <result file> <base directory> [<more input paths>...]
// Exit: 0 the path is a safe result path and any earlier report is removed; 2 the path is refused (an input, an alias or a hard link of
// an input, a link, a directory, a special file, no directory) or the earlier report cannot be removed. A refused path is left untouched.
require __DIR__ . '/evidence-output.php';

if ($argc < 3 || !is_dir($argv[2])) {
    fwrite(STDERR, "usage: evidence-output-prepare.php <result file> <base directory> [<input path>...] (NUL-separated relative inputs on standard input)\n");
    exit(2);
}
$output = $argv[1];
$base = rtrim($argv[2], '/');
$inputs = array_slice($argv, 3);
$list = stream_get_contents(STDIN);
if ($list === false) {
    fwrite(STDERR, "FAIL: the list of inputs cannot be read; $output was not changed\n");
    exit(2);
}
foreach (explode("\0", $list) as $path) {
    // The recorded runs of the qualification are results of this tool, not inputs (scripts/candidate-digest.sh excludes them as well).
    if ($path !== '' && !fnmatch('docs/evidence/phase-5/p5-01/run-*.txt', $path)) {
        $inputs[] = $base . '/' . $path;
    }
}
$refused = prepareEvidenceOutput($output, $inputs);
if ($refused !== null) {
    fwrite(STDERR, "FAIL: $refused (the file at that path was not changed by this tool)\n");
    exit(2);
}
