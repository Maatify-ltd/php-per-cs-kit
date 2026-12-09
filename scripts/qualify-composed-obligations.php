<?php

declare(strict_types=1);

// P5-01: runs the obligation cases of scripts/qualify-obligations-cases.php through the ACTUAL composed command (the installed
// `per-cs-kit`), one disposable tree per case, and judges the complete result, never the exit status alone.
//
// What makes a run a proof (every item fails the run, and a run that fails any item writes no success):
//   - the inputs are accounted for by identity: every Phase 3 specimen (`<name>.php` with `<name>.expect`) found under `probes` and
//     `mixed` is a case of the cases file and every specimen case of that file exists, unreadable, empty or missing inputs and an
//     expectation that disagrees with the case file are refused; an empty corpus is never a success;
//   - for every case: the one case file was captured and examined exactly once (no other file) with all eight checks executed; the
//     exit status, the RESULT kind and the diagnostics count agree with the finding lines; every finding is about that file (or is
//     run-level); standard error is empty; and the whole tree (case file, records) is byte-identical after the call;
//   - a rejected or unresolved case must carry every EXPECTED finding about the case file (kind, code and, where the code is shared by
//     several rules, the rule the message names), and its outcome needs its own cause: a Violation outcome an expected Violation (an
//     Unresolved finding beside it never makes it one), an Unresolved outcome an expected Unresolved. Additional legitimate findings
//     are kept in the record and never replace an expected one;
//   - source that the running PHP cannot parse (newer than it, or grammar-rejected on every PHP) must be a coherent Error: it must be a coherent Error (the file captured and examined as the report
//     counts it, fewer than eight checks executed and the missing ones named by one INCOMPLETE_VERIFICATION, the PARSE_FAILURE about
//     the case file), never Accepted, and the preservation and standard error checks apply to it too;
//   - the report is written and read back; a write failure is a failure.
// Usage: php qualify-composed-obligations.php <per-cs-kit launcher> <phase 3 evidence directory> <cases file> <output file>
// Exit: 0 every case and the accounting hold; 1 a case or the accounting failed; 2 the inputs are unusable.

/**
 * Fails closed on unusable input: nothing is written and nothing counts.
 *
 * @return never
 */
function refuse(string $message): void
{
    fwrite(STDERR, "REFUSED: $message\n");
    exit(2);
}

/** @return string A fingerprint of every file below the tree: relative path and exact bytes. */
function fingerprint(string $tree): string
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tree, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $entry) {
        if ($entry->isFile()) {
            $files[substr($entry->getPathname(), strlen($tree) + 1)] = hash_file('sha256', $entry->getPathname());
        }
    }
    ksort($files);

    return hash('sha256', serialize($files));
}

/**
 * The summary lines of one report, as numbers; a missing or malformed line is null (never zero).
 *
 * @return array{captured: ?int, examined: ?int, other: ?int, executed: ?int, required: ?int}
 */
function parseSummary(string $output): array
{
    $number = static fn(string $label): ?int => preg_match('/^' . $label . ': (\d+)$/m', $output, $found) === 1 ? (int) $found[1] : null;
    $checks = preg_match('/^required checks executed: (\d+) of (\d+)$/m', $output, $found) === 1 ? [(int) $found[1], (int) $found[2]] : [null, null];

    return [
        'captured' => $number('php files captured'),
        'examined' => $number('php files examined'),
        'other' => $number('other files not examined'),
        'executed' => $checks[0],
        'required' => $checks[1],
    ];
}

/** A finding is about the case when it names the case file, or is a run-level finding (`-`) or about the records file. */
function aboutCase(array $finding, string $path): bool
{
    return str_starts_with($finding[2], $path . ':') || $finding[2] === '-' || str_starts_with($finding[2], 'records.txt');
}

/**
 * The problems common to every case: standard error, preservation, the RESULT line against the exit status and the findings, and
 * that every finding is about the one case file.
 *
 * @param list<array{0: string, 1: string, 2: string, 3: string}> $findings
 * @return list<string>
 */
function judgeCommon(string $resultName, int $status, string $output, string $errors, bool $preserved, array $findings, string $path): array
{
    $problems = [];
    if ($errors !== '') {
        $problems[] = 'standard error is not empty';
    }
    if (!$preserved) {
        $problems[] = 'the tree was modified by the command';
    }
    if (preg_match('/^RESULT (\S+) exit=(\d+) diagnostics=(\d+)$/m', $output, $result) !== 1) {
        $problems[] = 'no RESULT line';
    } else {
        if ((int) $result[2] !== $status) {
            $problems[] = 'the RESULT line and the exit status disagree';
        }
        if ((int) $result[3] !== count($findings)) {
            $problems[] = 'the diagnostics count and the finding lines disagree';
        }
        if ($result[1] !== $resultName) {
            $problems[] = "the result is {$result[1]}, not the expected $resultName";
        }
    }
    foreach ($findings as $finding) {
        if (!aboutCase($finding, $path)) {
            $problems[] = "a finding is about another target ({$finding[1]} at {$finding[2]}), not $path";
        }
    }

    return $problems;
}

/**
 * Decides whether one case holds. Pure over the observed values so that the controls can exercise it without a command.
 *
 * What a case must establish: the one case file was captured and examined (1, 1, no other file) with all eight checks executed;
 * the exit status, the RESULT kind, the diagnostics count and the findings agree; EVERY expected finding is present, about the case
 * file (never another file), with its rule where a code is shared; and the cause of the outcome is declared and found: a Violation
 * outcome needs an expected Violation (an Unresolved finding beside it does not make it one), an Unresolved outcome an expected
 * Unresolved, an Error outcome an expected Error. Legitimate additional findings are kept.
 *
 * @param list<string> $expected
 * @param list<array{0: string, 1: string, 2: string, 3: string}> $findings kind letter, code, path:line, message
 * @return list<string> The problems; empty when the case holds.
 */
function judgeCase(string $outcome, array $expected, int $status, string $output, string $errors, bool $preserved, array $findings, string $path): array
{
    $statusOf = ['accept' => 0, 'violation' => 8, 'unresolved' => 3, 'error' => 2];
    $resultOf = ['accept' => 'ACCEPTED', 'violation' => 'VIOLATION', 'unresolved' => 'UNRESOLVED', 'error' => 'ERROR'];
    $problems = judgeCommon($resultOf[$outcome] ?? '?', $status, $output, $errors, $preserved, $findings, $path);
    $summary = parseSummary($output);
    if ($summary['captured'] !== 1 || $summary['examined'] !== 1 || $summary['other'] !== 0) {
        $problems[] = 'the one case file was not captured and examined exactly once (captured ' . ($summary['captured'] ?? '?') . ', examined ' . ($summary['examined'] ?? '?') . ', other ' . ($summary['other'] ?? '?') . ')';
    }
    if ($summary['executed'] !== 8 || $summary['required'] !== 8) {
        $problems[] = 'not all eight checks executed';
    }
    if ($status !== ($statusOf[$outcome] ?? -1)) {
        $problems[] = "exit status $status, not the expected " . ($statusOf[$outcome] ?? '?');
    }
    if ($outcome === 'accept' && $findings !== []) {
        $problems[] = 'an accepted case has a finding';
    }
    if ($outcome === 'unresolved' && array_filter($findings, static fn(array $finding): bool => $finding[0] !== 'U') !== []) {
        $problems[] = 'an unresolved case has a Violation or an Error';
    }
    $cause = ['violation' => 'V', 'unresolved' => 'U', 'error' => 'E'][$outcome] ?? '';
    if ($cause !== '' && array_filter($expected, static fn(string $entry): bool => str_starts_with($entry, $cause . ':')) === []) {
        $problems[] = "the case declares no $cause cause for its $outcome outcome";
    }
    foreach ($expected as $entry) {
        [$kind, $rest] = explode(':', $entry, 2);
        [$code, $needle] = array_pad(explode('~', $rest, 2), 2, '');
        $found = false;
        foreach ($findings as $finding) {
            if ($finding[0] === $kind && $finding[1] === $code && aboutCase($finding, $path) && ($needle === '' || str_contains($finding[3], $needle))) {
                $found = true;
            }
        }
        if (!$found) {
            $problems[] = "the expected finding $entry is missing";
        }
    }
    if ($outcome === 'violation' && array_filter($findings, static fn(array $finding): bool => $finding[0] === 'E') !== []) {
        $problems[] = 'a rejected case carries an Error: an operational failure is not the proof of a rejection';
    }

    return $problems;
}

/**
 * The unsupported-host branch: source newer than the running PHP. The command must stop with a coherent Error: the one file captured
 * and examined as the actual report counts them, fewer than the eight required checks executed, the missing checks named by an
 * Unresolved INCOMPLETE_VERIFICATION (so the run is incomplete), the PARSE_FAILURE about the case file, and never Accepted.
 *
 * @param list<array{0: string, 1: string, 2: string, 3: string}> $findings
 * @return list<string>
 */
function judgeUnparsable(int $status, string $output, string $errors, bool $preserved, array $findings, string $path): array
{
    $problems = judgeCommon('ERROR', $status, $output, $errors, $preserved, $findings, $path);
    if ($status !== 2) {
        $problems[] = "exit status $status, not the Error status 2";
    }
    $summary = parseSummary($output);
    if ($summary['captured'] !== 1 || $summary['examined'] !== 1 || $summary['other'] !== 0) {
        $problems[] = 'the case file was not captured and examined as the report counts it (captured ' . ($summary['captured'] ?? '?') . ', examined ' . ($summary['examined'] ?? '?') . ', other ' . ($summary['other'] ?? '?') . ')';
    }
    if ($summary['required'] !== 8 || $summary['executed'] === null || $summary['executed'] >= 8) {
        $problems[] = 'the run is not marked incomplete by the checks executed';
    }
    $parse = array_filter($findings, static fn(array $finding): bool => $finding[0] === 'E' && $finding[1] === 'PARSE_FAILURE' && str_starts_with($finding[2], $path . ':'));
    if ($parse === []) {
        $problems[] = 'no PARSE_FAILURE about the case file';
    }
    $incomplete = array_values(array_filter($findings, static fn(array $finding): bool => $finding[0] === 'U' && $finding[1] === 'INCOMPLETE_VERIFICATION'));
    if (count($incomplete) !== 1) {
        $problems[] = 'the incomplete verification is not reported exactly once';
    } elseif ($summary['executed'] !== null && preg_match('/did not run: (.+)$/', $incomplete[0][3], $names) === 1) {
        if (count(explode(', ', trim($names[1], ". \t"))) !== 8 - $summary['executed']) {
            $problems[] = 'the checks named as not run do not equal the checks not executed';
        }
    } else {
        $problems[] = 'the incomplete verification names no check that did not run';
    }
    if (array_filter($findings, static fn(array $finding): bool => $finding[0] === 'V') !== [] || str_contains($output, 'RESULT ACCEPTED')) {
        $problems[] = 'an unsupported source is neither Accepted nor a proven Violation';
    }

    return $problems;
}

/** @return list<array{0: string, 1: string, 2: string, 3: string}> */
function parseFindings(string $output): array
{
    $findings = [];
    foreach (explode("\n", $output) as $line) {
        if (preg_match('/^(ERROR|VIOLATION|UNRESOLVED) (\S+) (\S+)(?: (.*))?$/', $line, $found) === 1) {
            $findings[] = [$found[1][0], $found[2], $found[3], $found[4] ?? ''];
        }
    }

    return $findings;
}

if (($_SERVER['argv'][1] ?? '') === '--library') {
    return;
}
$arguments = array_slice((array) ($_SERVER['argv'] ?? []), 1);
if (count($arguments) !== 4) {
    refuse('usage: qualify-composed-obligations.php <launcher> <phase 3 directory> <cases file> <output file>');
}
[$launcher, $phase3, $casesFile, $outputFile] = $arguments;
$launcher = (string) realpath($launcher);
if ($launcher === '' || !is_file($launcher) || !is_executable($launcher)) {
    refuse('the launcher is not an executable file');
}
if (!is_file($casesFile) || !is_readable($casesFile)) {
    refuse("the cases file is unreadable: $casesFile");
}
$catalogue = require $casesFile;
if (!is_array($catalogue) || !isset($catalogue['specimens'], $catalogue['gaps']) || !is_array($catalogue['specimens']) || !is_array($catalogue['gaps'])) {
    refuse('the cases file does not hold the specimens and the gaps');
}

// The Phase 3 specimens, accounted for by identity, both ways.
$cases = [];
$discovered = [];
foreach (['probes', 'mixed'] as $set) {
    $files = glob($phase3 . '/' . $set . '/*.php');
    if ($files === false || $files === []) {
        refuse("no specimen found under $phase3/$set");
    }
    sort($files);
    foreach ($files as $path) {
        $discovered[] = $set . '/' . basename($path, '.php');
    }
}
$declared = array_keys($catalogue['specimens']);
sort($declared);
$found = $discovered;
sort($found);
if ($declared !== $found) {
    refuse('the specimens found do not equal the specimens of the cases file: missing ' . implode(', ', array_diff($declared, $found)) . '; unexpected ' . implode(', ', array_diff($found, $declared)));
}
foreach ($catalogue['specimens'] as $id => $specimen) {
    $path = $phase3 . '/' . $id . '.php';
    $source = file_get_contents($path);
    $expect = is_file(substr($path, 0, -4) . '.expect') ? trim((string) file_get_contents(substr($path, 0, -4) . '.expect')) : '';
    if ($source === false || $source === '') {
        refuse("the specimen is unreadable or empty: $id");
    }
    if (!in_array($expect, ['accept', 'reject'], true) || ($expect === 'accept') !== ($specimen[0] === 'accept')) {
        refuse("the recorded expectation of $id ('$expect') disagrees with the cases file");
    }
    $cases[] = ['id' => $id, 'outcome' => $specimen[0], 'expected' => $specimen[1] ?? [], 'source' => $source, 'requires' => '', 'records' => ''];
}
$specimenCount = count($cases);
foreach ($catalogue['gaps'] as $id => $gap) {
    if (!in_array($gap[0], ['accept', 'violation', 'unresolved', 'error', 'parse-error'], true) || !is_string($gap[3]) || $gap[3] === '') {
        refuse("the supplemental case $id is invalid");
    }
    $cases[] = ['id' => 'gap/' . $id, 'outcome' => $gap[0], 'expected' => $gap[2], 'source' => $gap[3], 'requires' => (string) ($gap[4] ?? ''), 'records' => (string) ($gap[5] ?? '')];
}
if ($specimenCount < 1 || count($cases) === $specimenCount) {
    refuse('the corpus is empty or incomplete');
}
if (array_filter($cases, static fn(array $case): bool => $case['outcome'] === 'accept') === [] || array_filter($cases, static fn(array $case): bool => $case['outcome'] !== 'accept') === []) {
    refuse('the corpus must hold accepted and rejected cases');
}

$work = sys_get_temp_dir() . '/per-cs-kit-obligations.' . bin2hex(random_bytes(4));
if (!mkdir($work, 0700)) {
    refuse('cannot create the working directory');
}
$failures = 0;
$notApplicable = 0;
$rows = [];
foreach ($cases as $case) {
    $tree = $work . '/' . md5($case['id']);
    mkdir($tree . '/src', 0777, true);
    file_put_contents($tree . '/src/case.php', $case['source']);
    $command = [$launcher, 'check'];
    if ($case['records'] !== '') {
        file_put_contents($tree . '/records.txt', $case['records']);
        $command[] = '--records=records.txt';
    }
    $command[] = 'src';
    $before = fingerprint($tree);
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $tree);
    if (!is_resource($process)) {
        refuse('cannot start the command');
    }
    $output = (string) stream_get_contents($pipes[1]);
    $errors = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    $preserved = fingerprint($tree) === $before;
    $findings = parseFindings($output);
    $unparsable = $case['requires'] !== '' && version_compare(PHP_VERSION, $case['requires'], '<');
    if ($unparsable || $case['outcome'] === 'parse-error') {
        $problems = judgeUnparsable($status, $output, $errors, $preserved, $findings, 'src/case.php');
        if ($unparsable) {
            $notApplicable++;
            $label = sprintf('NOT APPLICABLE on PHP %s (requires %s): Error, never Accepted', PHP_VERSION, $case['requires']);
        } else {
            $label = 'grammar-rejected: Error PARSE_FAILURE, never Accepted';
        }
    } else {
        $problems = judgeCase($case['outcome'], $case['expected'], $status, $output, $errors, $preserved, $findings, 'src/case.php');
        $label = $case['outcome'];
    }
    preg_match('/^php files captured: (\d+)$/m', $output, $captured);
    preg_match('/^php files examined: (\d+)$/m', $output, $examined);
    $failures += $problems === [] ? 0 : 1;
    $rows[] = sprintf(
        '%-64s %-34s exit %d captured %s examined %s [%s]%s',
        $case['id'],
        $label,
        $status,
        $captured[1] ?? '?',
        $examined[1] ?? '?',
        implode('; ', array_map(static fn(array $finding): string => $finding[0] . ':' . $finding[1], $findings)),
        $problems === [] ? '' : '  <-- ' . implode('; ', $problems),
    );
}
exec('rm -rf ' . escapeshellarg($work));
$summary = sprintf(
    'obligation cases through the composed command: %d (phase 3 specimens %d, supplemental cases %d; not applicable on this PHP %d); failures %d',
    count($cases),
    $specimenCount,
    count($cases) - $specimenCount,
    $notApplicable,
    $failures,
);
$report = implode("\n", $rows) . "\n" . $summary . "\n";
echo $report;
$written = @file_put_contents($outputFile, $report);
if ($written !== strlen($report) || @file_get_contents($outputFile) !== $report) {
    fwrite(STDERR, "FAIL: the report could not be written and read back: $outputFile\n");
    exit(1);
}
exit($failures === 0 ? 0 : 1);
