<?php

declare(strict_types=1);

// Integrity control for the real test runner (P4-02, F8-04): the qualification invocation `php tests/run.php` is bound
// to its own src/ and to the complete discovered suite. This script runs the real runner twice, once with a clean
// environment and once with every override name that earlier revisions honoured (and plausible others) pointing at
// a hostile target, and fails unless both runs report the same exit status and the same test count. A runner that
// reads an inherited source or test selection could otherwise turn a full-suite invocation green on a subset or on
// another source tree. Exit 0 only when the two runs are identical and the suite passed.
// Usage: php scripts/tests/verify-runner-ignores-overrides.php
$root = dirname(__DIR__, 2);

/**
 * Runs the real runner with exactly the given environment and returns its exit status and summary line.
 *
 * @param array<string, string> $overrides
 *
 * @return array{int, string}
 */
$run = static function (array $overrides) use ($root): array {
    $environment = ['PATH' => (string) getenv('PATH'), 'PER_CS_KIT_REQUIRE_NO_SKIPS' => '1'] + $overrides;
    $process = proc_open([PHP_BINARY, $root . '/tests/run.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root, $environment);
    if (!is_resource($process)) {
        fwrite(STDERR, "FAIL: cannot start php\n");
        exit(1);
    }
    $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $found = preg_match('/^tests: .*$/m', $output, $match) === 1 ? $match[0] : '(no summary)';

    return [$status, $found];
};

[$cleanStatus, $cleanSummary] = $run([]);
$hostile = ['PER_CS_KIT_SRC' => '/nonexistent/src', 'PER_CS_KIT_TEST_FILTER' => 'NoSuchTestAnywhere', 'PER_CS_KIT_TEST_SRC' => '/nonexistent', 'PER_CS_KIT_TESTS' => 'x'];
[$hostileStatus, $hostileSummary] = $run($hostile);

if ($cleanStatus !== 0) {
    fwrite(STDERR, "FAIL: the clean full suite does not pass: $cleanSummary\n");
    exit(1);
}
if ($hostileStatus !== $cleanStatus || $hostileSummary !== $cleanSummary) {
    fwrite(STDERR, "FAIL: an inherited override changed the real runner (clean: $cleanSummary, with overrides: $hostileSummary)\n");
    exit(1);
}
echo "PASS: the real runner ignores inherited source and test selection overrides ($cleanSummary)\n";
