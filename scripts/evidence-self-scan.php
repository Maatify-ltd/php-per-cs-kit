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
// Exit status: 0 no finding; 1 at least one finding (the list is printed); 2 the scan could not be completed (no file list, a
// file that cannot be read or does not parse): a scan that did not cover every file in scope is never a pass.
//
// Usage: php scripts/evidence-self-scan.php
require dirname(__DIR__) . '/tests/bootstrap.php';

use Maatify\PerCsKit\Supplemental\SupplementalChecker;
use Maatify\PerCsKit\Token\SourceTokenizer;

$root = dirname(__DIR__);
$listing = shell_exec('git -C ' . escapeshellarg($root) . ' ls-files -z -- "*.php"');
if (!is_string($listing) || $listing === '') {
    fwrite(STDERR, "FAIL: the list of tracked PHP files is not available\n");
    exit(2);
}
$scanned = 0;
$findings = 0;
$incomplete = 0;
foreach (explode("\0", $listing) as $path) {
    if ($path === '' || str_starts_with($path, 'docs/evidence/phase-3/')) {
        continue;
    }
    $contents = @file_get_contents($root . '/' . $path);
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
exit($incomplete > 0 ? 2 : ($findings > 0 ? 1 : 0));
