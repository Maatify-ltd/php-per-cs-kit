<?php

declare(strict_types=1);

// Judges the complete result of every fixture that the suite runner exercised through the real composed command: the saved output
// and exit status of each invocation (see scripts/qualify-composed-suite.sh), not the exit status alone.
// Usage: php qualify-composed-suite-analyze.php <fixtures.php> <log directory> <full|partial>
$arguments = array_slice((array) ($_SERVER['argv'] ?? []), 1);
$fixturesFile = (string) ($arguments[0] ?? '');
$logs = (string) ($arguments[1] ?? '');
$expect = (string) ($arguments[2] ?? '');
if ($fixturesFile === '' || !is_file($fixturesFile) || !is_dir($logs) || !in_array($expect, ['full', 'partial'], true)) {
    fwrite(STDERR, "usage: qualify-composed-suite-analyze.php <fixtures.php> <log directory> <full|partial>\n");
    exit(2);
}
$fixtures = require $fixturesFile;
$running = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION;
$failures = 0;
$rows = [];
foreach ($fixtures as $id => $fixture) {
    $name = 'per-cs-fixture-' . $id;
    $skipped = isset($fixture['requires']) && version_compare($running, $fixture['requires'], '<');
    $present = is_file("$logs/$name.status");
    if ($skipped) {
        if ($present) {
            fwrite(STDERR, "FAIL $id: a skipped fixture has a result\n");
            $failures++;
        }
        $rows[] = sprintf('%-40s %-8s SKIPPED by the runner (requires PHP %s)', $id, $fixture['passes'] ? 'accepted' : 'rejected', $fixture['requires']);
        continue;
    }
    if (!$present) {
        fwrite(STDERR, "FAIL $id: no saved result\n");
        $failures++;
        continue;
    }
    $status = (int) trim((string) file_get_contents("$logs/$name.status"));
    $output = (string) file_get_contents("$logs/$name.out");
    $lines = explode("\n", rtrim($output, "\n"));
    $summary = [];
    $findings = [];
    foreach ($lines as $line) {
        if (preg_match('/^(php files captured|php files examined|other files not examined|required checks executed): (.+)$/', $line, $found) === 1) {
            $summary[$found[1]] = $found[2];
        } elseif (preg_match('/^(ERROR|VIOLATION|UNRESOLVED) (\S+) (\S+)/', $line, $found) === 1) {
            $findings[] = $found[1] . ' ' . $found[2] . ' ' . $found[3];
        }
    }
    $problems = [];
    if (($summary['required checks executed'] ?? '') !== '8 of 8') {
        $problems[] = 'not all eight required checks executed';
    }
    if (($summary['php files captured'] ?? '') !== '2' || ($summary['php files examined'] ?? '') !== '2') {
        $problems[] = 'the baseline and the fixture were not both captured and examined';
    }
    $target = 'src/' . $name . '.php';
    if ($fixture['passes']) {
        if ($status !== 0 || $findings !== [] || !str_contains($output, "RESULT ACCEPTED exit=0 diagnostics=0\n")) {
            $problems[] = 'an accepted fixture is not an ACCEPTED result without a finding';
        }
    } else {
        $about = array_values(array_filter($findings, static fn(string $finding): bool => str_contains($finding, ' ' . $target . ':')));
        if ($status !== 8 || $about === [] || !str_starts_with($about[0], 'VIOLATION ') || array_filter($findings, static fn(string $finding): bool => !str_starts_with($finding, 'VIOLATION '))) {
            $problems[] = 'a rejected fixture is not exit 8 with a Violation about the fixture and no Error or Unresolved finding';
        }
    }
    $rows[] = sprintf('%-40s %-8s exit %d checks %s findings [%s]%s', $id, $fixture['passes'] ? 'accepted' : 'rejected', $status, $summary['required checks executed'] ?? '?', implode('; ', $findings), $problems === [] ? '' : '  <-- ' . implode('; ', $problems));
    $failures += $problems === [] ? 0 : 1;
}
$exercised = count(array_filter(array_keys($fixtures), static fn(string $id): bool => is_file("$logs/per-cs-fixture-$id.status")));
if (!is_file("$logs/baseline.status") || trim((string) file_get_contents("$logs/baseline.status")) !== '0' || !str_contains((string) file_get_contents("$logs/baseline.out"), "RESULT ACCEPTED exit=0 diagnostics=0\n")) {
    fwrite(STDERR, "FAIL baseline: the conforming checkout is not an ACCEPTED result\n");
    $failures++;
}
if ($exercised !== ($expect === 'full' ? 28 : 20)) {
    fwrite(STDERR, "FAIL: $exercised fixtures were exercised\n");
    $failures++;
}
echo implode("\n", $rows), "\n", sprintf("exercised %d of %d fixtures; failures %d\n", $exercised, count($fixtures), $failures);
exit($failures === 0 ? 0 : 1);
