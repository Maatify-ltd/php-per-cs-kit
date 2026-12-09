<?php

declare(strict_types=1);

// Judges the complete result of every fixture that the suite runner exercised through the real composed command: the saved output,
// standard error, exit status and preservation marker of each invocation (see scripts/qualify-composed-suite.sh), not the exit
// status alone, and for a rejected fixture the OBLIGATION it was rejected for, not any Violation about the file.
// Usage: php qualify-composed-suite-analyze.php <fixtures.php> <log directory> <full|partial> [<runner output>]
// With the runner output, every fixture must appear in it exactly once, as `PASS <id> (exit <saved status>)` when exercised and as
// `SKIP <id> (requires PHP x; running y)` when the runner skipped it, and the final line must be the FULL or PARTIAL line: a report
// that lost lines is not a record of the run.
// Exit: 0 every exercised fixture has its complete expected result; 1 a result is wrong; 2 unusable input.

/**
 * The obligation each rejected fixture of suite 2.0.0 must be rejected for, as `V:CODE` entries (all must be present), with an
 * optional `~text` the message must contain (where one code is shared by several rules). Additional legitimate findings (the
 * retained base rule, a second obligation of the source) are kept and recorded and never replace an expected one. The expected
 * codes follow the obligation each fixture names in the suite README (§5.2 fall-through, §5.2 final case, §5.2 case condition, §6
 * pipe, §8 anonymous class, §11 yield from, §12.2 parameter attribute); the central fixtures themselves are not changed.
 *
 * @return array<string, list<string>>
 */
function expectedObligations(): array
{
    return [
        'fall-through-missing' => ['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'],
        'fall-through-quoted-question' => ['V:SWITCH_CLAIM_NOT_CLEAR'],
        'fall-through-arabic-question' => ['V:SWITCH_CLAIM_NOT_CLEAR'],
        'fall-through-final-case' => ['V:SWITCH_CLAIM_ON_FINAL_CASE', 'V:SWITCH_FINAL_CASE_UNTERMINATED'],
        'array-yield-from-invalid' => ['V:YIELD_FROM_ARRAY_OPENER_OWN_LINE'],
        'final-case-missing-break' => ['V:SWITCH_FINAL_CASE_UNTERMINATED'],
        'final-case-fall-through-comment' => ['V:SWITCH_CLAIM_ON_FINAL_CASE', 'V:SWITCH_FINAL_CASE_UNTERMINATED'],
        'case-condition-multiline-bare' => ['V:SWITCH_CASE_CONDITION_MULTILINE'],
        'pipe-missing-spaces' => ['V:PIPE_SPACING'],
        'pipe-trailing-placement' => ['V:PIPE_TRAILING_PLACEMENT'],
        'pipe-comment-line-break-trailing' => ['V:PIPE_LEADING_PLACEMENT'],
        'pipe-multiline-operand-overindent' => ['V:PIPE_CONTINUATION_INDENT'],
        'anonymous-class-attribute-same-line' => ['V:ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE', 'V:ANONYMOUS_CLASS_DECLARATION_SAME_LINE'],
        'parameter-attribute-inline-multiline' => ['V:ATTRIBUTE_PARAMETER_NOT_OWN_LINE', 'V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule'],
    ];
}

/**
 * The summary of a report as numbers; a missing or malformed line is null, never zero.
 *
 * @return array<string, ?int>
 */
function summaryOf(string $output): array
{
    $number = static fn(string $label): ?int => preg_match('/^' . $label . ': (\d+)$/m', $output, $found) === 1 ? (int) $found[1] : null;
    $checks = preg_match('/^required checks executed: (\d+) of (\d+)$/m', $output, $found) === 1 ? [(int) $found[1], (int) $found[2]] : [null, null];

    return ['captured' => $number('php files captured'), 'examined' => $number('php files examined'), 'other' => $number('other files not examined'), 'executed' => $checks[0], 'required' => $checks[1]];
}

/**
 * The findings of a report: kind, code, location and message.
 *
 * @return list<array{0: string, 1: string, 2: string, 3: string}>
 */
function findingsOf(string $output): array
{
    $findings = [];
    foreach (explode("\n", rtrim($output, "\n")) as $line) {
        if (preg_match('/^(ERROR|VIOLATION|UNRESOLVED) (\S+) (\S+) ?(.*)$/', $line, $found) === 1) {
            $findings[] = [$found[1], $found[2], $found[3], $found[4]];
        }
    }

    return $findings;
}

/**
 * The saved files of one invocation: every one must be present and readable (an unreadable file is not an empty one), the status
 * must be a plain integer, and the preservation marker one of its two values.
 *
 * @param array<string, ?string> $logs suffix (out, err, status, preserved) => contents, null when the file could not be read
 * @return list<string>
 */
function judgeLogFiles(array $logs): array
{
    $problems = [];
    foreach (['out', 'err', 'status', 'preserved'] as $suffix) {
        if (!array_key_exists($suffix, $logs) || $logs[$suffix] === null) {
            $problems[] = "the saved $suffix of the invocation is missing or unreadable";
        }
    }
    if (isset($logs['status']) && preg_match('/^\d+$/', trim($logs['status'])) !== 1) {
        $problems[] = 'the saved status is not an integer';
    }
    if (isset($logs['preserved']) && !in_array(trim($logs['preserved']), ['ok', 'changed'], true)) {
        $problems[] = 'the preservation marker is neither ok nor changed';
    }

    return $problems;
}

/**
 * Judges one exercised fixture from its saved invocation. Pure, so that the controls can exercise it without a command.
 *
 * What it must establish: both sources captured and examined (the baseline and the fixture, nothing else), all eight checks, the
 * exit status, the RESULT kind and the diagnostics count agreeing with the findings, an empty standard error, a preserved tree;
 * an accepted fixture is exactly an ACCEPTED result without a finding; a rejected fixture is exit 8 with a VIOLATION result that
 * carries every expected obligation finding about the fixture. Legitimate additional findings (the retained base rule, a
 * run-level Unresolved) are kept; an Error is never a rejection.
 *
 * @param list<string> $expected `V:CODE[~text]` entries of a rejected fixture
 * @return list<string> The problems; empty when the result is the complete expected one.
 */
function judgeFixture(bool $passes, array $expected, string $target, int $status, string $output, string $errors, string $preserved): array
{
    $problems = [];
    if ($errors !== '') {
        $problems[] = 'standard error is not empty';
    }
    if ($preserved !== 'ok') {
        $problems[] = 'the tree was not preserved by this invocation';
    }
    $summary = summaryOf($output);
    $findings = findingsOf($output);
    if ($summary['executed'] !== 8 || $summary['required'] !== 8) {
        $problems[] = 'not all eight required checks executed';
    }
    if ($summary['captured'] !== 2 || $summary['examined'] !== 2 || $summary['other'] !== 0) {
        $problems[] = 'the baseline and the fixture were not both captured and examined';
    }
    if (preg_match('/^RESULT (\S+) exit=(\d+) diagnostics=(\d+)$/m', $output, $result) !== 1) {
        $problems[] = 'no RESULT line';
        $result = ['', '', '', ''];
    } else {
        if ((int) $result[2] !== $status) {
            $problems[] = 'the RESULT line and the exit status disagree';
        }
        if ((int) $result[3] !== count($findings)) {
            $problems[] = 'the diagnostics count and the finding lines disagree';
        }
    }
    foreach ($findings as $finding) {
        if (!str_starts_with($finding[2], $target . ':') && !($finding[2] === '-' && in_array($finding[1], ['RECORD_MALFORMED', 'RECORD_DUPLICATE', 'INCOMPLETE_VERIFICATION'], true))) {
            $problems[] = "a finding is about another target ({$finding[1]} at {$finding[2]}), not $target";
        }
    }
    if ($passes) {
        if ($status !== 0 || $findings !== [] || $result[1] !== 'ACCEPTED' || !str_contains($output, "RESULT ACCEPTED exit=0 diagnostics=0\n")) {
            $problems[] = 'an accepted fixture is not an ACCEPTED result without a finding';
        }

        return $problems;
    }
    if ($status !== 8 || $result[1] !== 'VIOLATION' || array_filter($findings, static fn(array $finding): bool => $finding[0] === 'ERROR') !== []) {
        $problems[] = 'a rejected fixture is not exit 8 with a VIOLATION result and no Error (an Error or an Unresolved result alone is not a proof of rejection)';
    }
    foreach ($expected as $entry) {
        [, $rest] = explode(':', $entry, 2);
        [$code, $needle] = array_pad(explode('~', $rest, 2), 2, '');
        $present = false;
        foreach ($findings as $finding) {
            if ($finding[0] === 'VIOLATION' && $finding[1] === $code && str_starts_with($finding[2], $target . ':') && ($needle === '' || str_contains($finding[3], $needle))) {
                $present = true;
            }
        }
        if (!$present) {
            $problems[] = "the expected obligation finding $entry about the fixture is missing";
        }
    }
    if ($expected === []) {
        $problems[] = 'no expected obligation is declared for this rejected fixture';
    }

    return $problems;
}

/**
 * The conforming checkout without any fixture: the one baseline source captured and examined, all eight checks, an ACCEPTED result
 * with no finding line, an empty standard error and a preserved tree.
 *
 * @return list<string>
 */
function judgeBaseline(int $status, string $output, string $errors, string $preserved): array
{
    $problems = [];
    $summary = summaryOf($output);
    if ($status !== 0 || preg_match('/^RESULT ACCEPTED exit=0 diagnostics=0$/m', $output) !== 1 || findingsOf($output) !== []) {
        $problems[] = 'the conforming checkout is not an ACCEPTED result with no finding';
    }
    if ($summary['captured'] !== 1 || $summary['examined'] !== 1 || $summary['other'] !== 0) {
        $problems[] = 'the baseline was not the one source captured and examined';
    }
    if ($summary['executed'] !== 8 || $summary['required'] !== 8) {
        $problems[] = 'not all eight required checks executed on the baseline';
    }
    if ($errors !== '') {
        $problems[] = 'standard error is not empty on the baseline';
    }
    if ($preserved !== 'ok') {
        $problems[] = 'the baseline invocation did not preserve the tree';
    }

    return $problems;
}

/**
 * Accounts for every fixture in the output of the unmodified runner, by identity.
 *
 * @param array<string, array<string, mixed>> $fixtures
 * @param array<string, int> $statuses The saved exit status of every exercised fixture, by id.
 * @return list<string> The problems; empty when every fixture is accounted for exactly once.
 */
function judgeRunnerOutput(array $fixtures, array $statuses, string $runnerOutput, string $expect, string $running): array
{
    $problems = [];
    $lines = explode("\n", rtrim($runnerOutput, "\n"));
    foreach ($fixtures as $id => $fixture) {
        $skipped = isset($fixture['requires']) && version_compare($running, $fixture['requires'], '<');
        $wanted = $skipped ? "SKIP $id (requires PHP {$fixture['requires']}; running " : 'PASS ' . $id . ' (exit ' . ($statuses[$id] ?? '?') . ')';
        $count = count(array_filter($lines, static fn(string $line): bool => $skipped ? str_starts_with($line, $wanted) : $line === $wanted));
        if ($count !== 1) {
            $problems[] = "the runner output holds $count line(s) for fixture $id, not one";
        }
    }
    $last = end($lines);
    $final = $expect === 'full' ? 'FULL: 28 of 28 fixtures exercised' : 'PARTIAL: 20 of 28 fixtures exercised';
    if (!is_string($last) || !str_starts_with($last, $final)) {
        $problems[] = 'the runner output does not end with the expected ' . ($expect === 'full' ? 'FULL' : 'PARTIAL') . ' line';
    }

    return $problems;
}

if (($_SERVER['argv'][1] ?? '') === '--library') {
    return;
}
$arguments = array_slice((array) ($_SERVER['argv'] ?? []), 1);
$fixturesFile = (string) ($arguments[0] ?? '');
$logs = (string) ($arguments[1] ?? '');
$expect = (string) ($arguments[2] ?? '');
$runnerFile = (string) ($arguments[3] ?? '');
if ($fixturesFile === '' || !is_file($fixturesFile) || !is_dir($logs) || !in_array($expect, ['full', 'partial'], true)) {
    fwrite(STDERR, "usage: qualify-composed-suite-analyze.php <fixtures.php> <log directory> <full|partial>\n");
    exit(2);
}
$fixtures = require $fixturesFile;
if (!is_array($fixtures) || count($fixtures) !== 28) {
    fwrite(STDERR, "REFUSED: the suite does not hold the 28 fixtures of 2.0.0\n");
    exit(2);
}
$obligations = expectedObligations();
$running = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION;
$failures = 0;
$rows = [];
$exercised = 0;
$statuses = [];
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
    $exercised++;
    $contents = [];
    foreach (['out', 'err', 'status', 'preserved'] as $suffix) {
        $text = @file_get_contents("$logs/$name.$suffix");
        $contents[$suffix] = $text === false ? null : $text;
    }
    $problems = judgeLogFiles($contents);
    if ($problems === []) {
        $statuses[$id] = (int) trim((string) $contents['status']);
        $problems = judgeFixture($fixture['passes'], $obligations[$id] ?? [], 'src/' . $name . '.php', $statuses[$id], (string) $contents['out'], (string) $contents['err'], trim((string) $contents['preserved']));
    }
    $codes = array_map(static fn(array $finding): string => $finding[0][0] . ':' . $finding[1], findingsOf((string) $contents['out']));
    $rows[] = sprintf('%-40s %-8s exit %s checks 8 of 8 findings [%s]%s', $id, $fixture['passes'] ? 'accepted' : 'rejected', isset($statuses[$id]) ? (string) $statuses[$id] : '?', implode('; ', $codes), $problems === [] ? '' : '  <-- ' . implode('; ', $problems));
    $failures += $problems === [] ? 0 : 1;
}
$baseline = [];
foreach (['out', 'err', 'status', 'preserved'] as $suffix) {
    $text = @file_get_contents("$logs/baseline.$suffix");
    $baseline[$suffix] = $text === false ? null : $text;
}
$baselineProblems = judgeLogFiles($baseline);
if ($baselineProblems === []) {
    $baselineProblems = judgeBaseline((int) trim((string) $baseline['status']), (string) $baseline['out'], (string) $baseline['err'], trim((string) $baseline['preserved']));
}
if ($baselineProblems !== []) {
    fwrite(STDERR, 'FAIL baseline: ' . implode('; ', $baselineProblems) . "\n");
    $failures++;
}
if ($runnerFile !== '') {
    $runnerOutput = @file_get_contents($runnerFile);
    foreach ($runnerOutput === false ? ['the runner output is unreadable'] : judgeRunnerOutput($fixtures, $statuses, $runnerOutput, $expect, $running) as $problem) {
        fwrite(STDERR, "FAIL runner output: $problem\n");
        $failures++;
    }
}
if ($exercised !== ($expect === 'full' ? 28 : 20)) {
    fwrite(STDERR, "FAIL: $exercised fixtures were exercised\n");
    $failures++;
}
echo implode("\n", $rows), "\n", sprintf("exercised %d of %d fixtures; failures %d\n", $exercised, count($fixtures), $failures);
exit($failures === 0 ? 0 : 1);
