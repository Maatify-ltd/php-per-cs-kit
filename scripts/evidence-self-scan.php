<?php

declare(strict_types=1);

// P4-03 evidence: runs the supplemental checks over the PHP files that this repository maintains and prints every finding. It is
// evidence, not a command and not a gate of the composed verification (that is a later unit): it shows that the repository's own
// sources do not breach the obligations that the supplemental checks verify, within the stated scope.
//
// Scope: every tracked `*.php` file except the Phase 3 specimen and suite directories (`docs/evidence/phase-3/`), whose files are
// deliberate inputs of the studies, some of them non-conforming by design. Nothing else is excluded. Only the supplemental checks
// run here: the raw preset runs over the same sources in the own-source lane of the repository's CI.
//
// Exit status: 0 no finding; 1 at least one finding (the list is printed); 2 the scan could not be completed (the file list could
// not be produced or git did not exit 0, no file is in scope after the exclusion, a tracked entry that is not a regular file (a directory, a symbolic link, a special file), a file that cannot be read or does not parse): a
// scan that did not cover every file in scope, or covered none, is never a pass.
//
// Usage: php scripts/evidence-self-scan.php [repository root]   (the root defaults to this repository; the argument exists so that
// the controls in scripts/tests/test-evidence-self-scan.sh can run the scan on a scratch repository)
require dirname(__DIR__) . '/tests/bootstrap.php';

use Maatify\PerCsKit\Supplemental\SupplementalChecker;
use Maatify\PerCsKit\Token\SourceTokenizer;

$root = $argv[1] ?? dirname(__DIR__);
$process = proc_open(['git', '-C', $root, 'ls-files', '-z', '--', '*.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($process)) {
    fwrite(STDERR, "FAIL: git could not be started\n");
    exit(2);
}
$listing = (string) stream_get_contents($pipes[1]);
$gitError = trim((string) stream_get_contents($pipes[2]));
fclose($pipes[1]);
fclose($pipes[2]);
$gitStatus = proc_close($process);
if ($gitStatus !== 0) {
    fwrite(STDERR, "FAIL: git ls-files exited with status $gitStatus: $gitError\n");
    exit(2);
}
if ($listing === '') {
    fwrite(STDERR, "FAIL: the list of tracked PHP files is empty\n");
    exit(2);
}
$scanned = 0;
$findings = 0;
$incomplete = 0;
foreach (explode("\0", $listing) as $path) {
    if ($path === '' || str_starts_with($path, 'docs/evidence/phase-3/')) {
        continue;
    }
    // Before reading: the entry must still be a regular file (the source inventory's policy: a symbolic link or any other entry is
    // refused, never followed or read). A directory reads as an empty string, which would parse as an empty source.
    $full = $root . '/' . $path;
    if (is_link($full) || !is_file($full)) {
        fwrite(STDERR, "FAIL: $path is not a regular file\n");
        $incomplete++;
        continue;
    }
    $contents = @file_get_contents($full);
    if ($contents === false) {
        fwrite(STDERR, "FAIL: cannot read $path\n");
        $incomplete++;
        continue;
    }
    $parsed = SourceTokenizer::parseContents($path, $contents);
    if ($parsed->source === null) {
        fwrite(STDERR, "FAIL: $path does not parse\n");
        $incomplete++;
        continue;
    }
    $scanned++;
    foreach (SupplementalChecker::check($parsed->source) as $diagnostic) {
        $findings++;
        echo $diagnostic->outcome->name, ' ', $diagnostic->code, ' ', $path, ':', $diagnostic->line, "\n";
    }
}
echo "files scanned: $scanned\nfindings: $findings\nfiles not scanned: $incomplete\n";
if ($scanned === 0) {
    fwrite(STDERR, "FAIL: no tracked PHP file is in scope, so nothing was scanned\n");
    exit(2);
}
exit($incomplete > 0 ? 2 : ($findings > 0 ? 1 : 0));
