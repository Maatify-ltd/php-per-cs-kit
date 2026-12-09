<?php

declare(strict_types=1);

// Narrow positive and negative controls of the evidence predicates of the P5-01 qualification tools (finding F11-03 and F11-05):
// scripts/qualify-composed-suite-analyze.php and scripts/qualify-composed-obligations.php. They use synthetic reports and a fake
// launcher; they do not run the real command and prove only that the tools refuse what they must refuse.
// Usage: php scripts/tests/qualification-evidence-controls.php

$root = dirname(__DIR__, 2);
$failures = 0;
$passed = 0;
$check = static function (string $name, bool $condition) use (&$failures, &$passed): void {
    if ($condition) {
        ++$passed;
        echo "PASS: $name\n";
    } else {
        ++$failures;
        fwrite(STDERR, "FAIL: $name\n");
    }
};
$library = static function (string $file) use ($root): void {
    $_SERVER['argv'] = [$file, '--library'];
    require $root . '/scripts/' . $file;
};
$library('qualify-composed-suite-analyze.php');
$library('qualify-composed-obligations.php');

// ---- the suite analyzer: the obligation, not any Violation ----
$summary = "per-cs-kit check\nroots: src\nphp files captured: 2\nphp files examined: 2\nother files not examined: 0\nrequired checks executed: 8 of 8\n";
$report = static fn(string $findings, string $result = 'VIOLATION exit=8'): string => $summary . $findings . 'RESULT ' . $result . ' diagnostics=' . substr_count($findings, "\n") . "\n";
$target = 'src/per-cs-fixture-x.php';
$right = $report("VIOLATION SWITCH_FALLTHROUGH_UNDOCUMENTED $target:6 A non-empty case falls through.\n");
$wrong = $report("VIOLATION SWITCH_CLAIM_NOT_CLEAR $target:6 Another rule.\n");
$check('a rejection for the declared obligation holds', judgeFixture(false, ['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $target, 8, $right, '', 'ok') === []);
$check('a rejection for a DIFFERENT rule is not the proof of the declared obligation', judgeFixture(false, ['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $target, 8, $wrong, '', 'ok') !== []);
$other = $report("VIOLATION SWITCH_FALLTHROUGH_UNDOCUMENTED src/per-cs-fixture-y.php:6 A non-empty case falls through.\n");
$check('a Violation about another file is not a rejection of this fixture', judgeFixture(false, ['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $target, 8, $other, '', 'ok') !== []);
$both = $report("VIOLATION STRATEGY_B_BASE_RULE_DIFFERENCE $target:6 The preset changes this file.\nVIOLATION SWITCH_FALLTHROUGH_UNDOCUMENTED $target:6 A non-empty case falls through.\n");
$check('an additional legitimate finding is kept and does not replace the expected one', judgeFixture(false, ['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $target, 8, $both, '', 'ok') === []);
$withError = $report("VIOLATION SWITCH_FALLTHROUGH_UNDOCUMENTED $target:6 x\nERROR PHP_SYNTAX_INVALID $target:3 y\n", 'ERROR exit=2');
$check('a rejection that carries an Error is not a proof (exit 2)', judgeFixture(false, ['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $target, 2, $withError, '', 'ok') !== []);
$shared = $report("VIOLATION STRATEGY_B_UNCLASSIFIED_EDIT $target:6 The class_definition rule changes whitespace here.\n");
$check('a shared code needs its rule: the wrong rule fails', judgeFixture(false, ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The method_argument_space rule'], $target, 8, $shared, '', 'ok') !== []);
$check('a shared code needs its rule: the right rule holds', judgeFixture(false, ['V:STRATEGY_B_UNCLASSIFIED_EDIT~The class_definition rule'], $target, 8, $shared, '', 'ok') === []);
$check('a rejected fixture with no declared obligation is refused', judgeFixture(false, [], $target, 8, $right, '', 'ok') !== []);
$accepted = $report('', 'ACCEPTED exit=0');
$check('an accepted fixture without a finding holds', judgeFixture(true, [], $target, 0, $accepted, '', 'ok') === []);
$check('an accepted fixture with standard error fails', judgeFixture(true, [], $target, 0, $accepted, 'warning', 'ok') !== []);
$check('an invocation that changed the tree fails', judgeFixture(true, [], $target, 0, $accepted, '', 'changed') !== []);
$check('seven of eight checks fail', judgeFixture(true, [], $target, 0, str_replace('8 of 8', '7 of 8', $accepted), '', 'ok') !== []);
$check('a RESULT line that disagrees with the exit status fails', judgeFixture(true, [], $target, 3, $accepted, '', 'ok') !== []);
$check('a diagnostics count that disagrees with the findings fails', judgeFixture(false, ['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $target, 8, str_replace('diagnostics=1', 'diagnostics=4', $right), '', 'ok') !== []);

// ---- the runner output accounting: no lost line ----
$fixtures = ['alpha-one' => ['passes' => true], 'beta-two' => ['passes' => false], 'pipe-three' => ['passes' => true, 'requires' => '8.5.0']];
$runnerOk = "PASS alpha-one (exit 0)\nPASS beta-two (exit 8)\nSKIP pipe-three (requires PHP 8.5.0; running 8.4.28)\nPARTIAL: 20 of 28 fixtures exercised through the verification command on PHP 8.4.28; 8 skipped.\n";
$statuses = ['alpha-one' => 0, 'beta-two' => 8];
$check('a complete runner output is accounted for', judgeRunnerOutput($fixtures, $statuses, $runnerOk, 'partial', '8.4.28') === []);
$check('a lost SKIP line is refused (the F11-01 symptom)', judgeRunnerOutput($fixtures, $statuses, str_replace("SKIP pipe-three (requires PHP 8.5.0; running 8.4.28)\n", '', $runnerOk), 'partial', '8.4.28') !== []);
$check('a lost PASS line is refused', judgeRunnerOutput($fixtures, $statuses, str_replace("PASS beta-two (exit 8)\n", '', $runnerOk), 'partial', '8.4.28') !== []);
$check('a duplicated line is refused', judgeRunnerOutput($fixtures, $statuses, "PASS alpha-one (exit 0)\n" . $runnerOk, 'partial', '8.4.28') !== []);
$check('a PASS line whose status differs from the saved status is refused', judgeRunnerOutput($fixtures, ['alpha-one' => 0, 'beta-two' => 3], $runnerOk, 'partial', '8.4.28') !== []);
$check('a missing final line is refused', judgeRunnerOutput($fixtures, $statuses, "PASS alpha-one (exit 0)\nPASS beta-two (exit 8)\nSKIP pipe-three (requires PHP 8.5.0; running 8.4.28)\n", 'partial', '8.4.28') !== []);

// ---- the obligation judge ----
$finding = static fn(string $kind, string $code, string $message = ''): array => [$kind, $code, 'src/case.php:5', $message];
$ok = "RESULT VIOLATION exit=8 diagnostics=1\n";
$check('an expected violation holds', judgeCase('violation', ['V:ARRAY_CLOSER_NOT_ON_NEXT_LINE'], 8, $ok, '', true, [$finding('V', 'ARRAY_CLOSER_NOT_ON_NEXT_LINE')], 'src/case.php') === []);
$check('a violation of another rule is not the expected obligation', judgeCase('violation', ['V:ARRAY_CLOSER_NOT_ON_NEXT_LINE'], 8, $ok, '', true, [$finding('V', 'ARRAY_MULTIPLE_VALUES_ON_LINE')], 'src/case.php') !== []);
$check('an unresolved case with a Violation fails', judgeCase('unresolved', ['U:SWITCH_CLAIM_CONTRADICTED'], 8, "RESULT VIOLATION exit=8 diagnostics=2\n", '', true, [$finding('U', 'SWITCH_CLAIM_CONTRADICTED'), $finding('V', 'X')], 'src/case.php') !== []);
$check('a rejected case with an Error fails', judgeCase('violation', ['V:A'], 8, "RESULT VIOLATION exit=8 diagnostics=2\n", '', true, [$finding('V', 'A'), $finding('E', 'B')], 'src/case.php') !== []);
$check('an accepted case with standard error fails', judgeCase('accept', [], 0, "RESULT ACCEPTED exit=0 diagnostics=0\n", 'x', true, [], 'src/case.php') !== []);
$check('a modified tree fails', judgeCase('accept', [], 0, "RESULT ACCEPTED exit=0 diagnostics=0\n", '', false, [], 'src/case.php') !== []);
$check('an unparsable source that is an Error with the incomplete mark holds', judgeUnparsable(2, "RESULT ERROR exit=2 diagnostics=2\n", '', true, [$finding('E', 'PARSE_FAILURE'), $finding('U', 'INCOMPLETE_VERIFICATION')]) === []);
$check('an unparsable source that is Accepted fails', judgeUnparsable(0, "RESULT ACCEPTED exit=0 diagnostics=0\n", '', true, []) !== []);
$check('an unparsable source with a modified tree fails', judgeUnparsable(2, '', '', false, [$finding('E', 'PARSE_FAILURE'), $finding('U', 'INCOMPLETE_VERIFICATION')]) !== []);
$check('an unparsable source with standard error fails', judgeUnparsable(2, '', 'oops', true, [$finding('E', 'PARSE_FAILURE'), $finding('U', 'INCOMPLETE_VERIFICATION')]) !== []);

// ---- the driver, as a process, with a fake launcher ----
$work = sys_get_temp_dir() . '/qualification-controls.' . bin2hex(random_bytes(4));
mkdir($work . '/phase3/probes', 0777, true);
mkdir($work . '/phase3/mixed', 0777, true);
file_put_contents($work . '/phase3/probes/a-valid.php', "<?php\n\$a = 1;\n");
file_put_contents($work . '/phase3/probes/a-valid.expect', "accept\n");
file_put_contents($work . '/phase3/mixed/b-invalid.php', "<?php\n// INVALID\n");
file_put_contents($work . '/phase3/mixed/b-invalid.expect', "reject\n");
$cases = "<?php\nreturn ['specimens' => ['probes/a-valid' => ['accept'], 'mixed/b-invalid' => ['violation', ['V:CODE_X']]], 'gaps' => ['g-ok' => ['accept', 'o', [], \"<?php\\n\"], 'g-new' => ['accept', 'o', [], \"<?php\\n// NEWPHP\\n\", '99.0.0']]];\n";
file_put_contents($work . '/cases.php', $cases);
$launcher = <<<'SH'
#!/usr/bin/env bash
mode="${FAKE_MODE:-ok}"
if grep -q NEWPHP src/case.php; then
  [[ "$mode" == new-mutate ]] && echo changed >> src/case.php
  [[ "$mode" == new-stderr ]] && echo oops >&2
  [[ "$mode" == new-accept ]] && { printf 'php files captured: 1\nphp files examined: 1\nrequired checks executed: 8 of 8\nRESULT ACCEPTED exit=0 diagnostics=0\n'; exit 0; }
  printf 'php files captured: 1\nphp files examined: 0\nERROR PARSE_FAILURE src/case.php:2 x\nUNRESOLVED INCOMPLETE_VERIFICATION - y\nRESULT ERROR exit=2 diagnostics=2\n'
  exit 2
fi
[[ "$mode" == mutate ]] && echo changed >> src/case.php
[[ "$mode" == stderr ]] && echo oops >&2
if grep -q INVALID src/case.php; then
  code=CODE_X; [[ "$mode" == wrongcode ]] && code=CODE_Y
  printf 'php files captured: 1\nphp files examined: 1\nrequired checks executed: 8 of 8\nVIOLATION %s src/case.php:2 m\nRESULT VIOLATION exit=8 diagnostics=1\n' "$code"
  exit 8
fi
printf 'php files captured: 1\nphp files examined: 1\nrequired checks executed: 8 of 8\nRESULT ACCEPTED exit=0 diagnostics=0\n'
SH;
file_put_contents($work . '/launcher.sh', $launcher);
chmod($work . '/launcher.sh', 0755);
$run = static function (string $mode, array $overrides = []) use ($root, $work): int {
    putenv('FAKE_MODE=' . $mode);
    $arguments = array_merge(['launcher' => $work . '/launcher.sh', 'phase3' => $work . '/phase3', 'cases' => $work . '/cases.php', 'out' => $work . '/out.txt'], $overrides);
    $command = 'php ' . escapeshellarg($root . '/scripts/qualify-composed-obligations.php') . ' ' . implode(' ', array_map('escapeshellarg', array_values($arguments))) . ' >/dev/null 2>&1';
    exec($command, $unused, $status);

    return $status;
};
$check('the driver holds on a faithful launcher', $run('ok') === 0 && is_file($work . '/out.txt'));
$check('the driver fails when a rejection names another rule', $run('wrongcode') === 1);
$check('the driver fails when the command modifies the tree', $run('mutate') === 1);
$check('the driver fails on standard error', $run('stderr') === 1);
$check('the driver fails when the report cannot be written', $run('ok', ['out' => $work . '/missing-directory/out.txt']) === 1);
$check('the unsupported-host branch holds when the source is an Error and nothing else', $run('ok') === 0);
$check('the unsupported-host branch fails when the tree is modified', $run('new-mutate') === 1);
$check('the unsupported-host branch fails on standard error', $run('new-stderr') === 1);
$check('the unsupported-host branch fails when the source is Accepted', $run('new-accept') === 1);
$check('a missing launcher is refused (exit 2)', $run('ok', ['launcher' => $work . '/no-such-launcher']) === 2);
$check('a missing cases file is refused (exit 2)', $run('ok', ['cases' => $work . '/no-cases.php']) === 2);
unlink($work . '/phase3/probes/a-valid.php');
$check('a specimen of the cases file that is not on disk is refused (exit 2)', $run('ok') === 2);
file_put_contents($work . '/phase3/probes/a-valid.php', "<?php\n\$a = 1;\n");
file_put_contents($work . '/phase3/probes/extra.php', "<?php\n");
file_put_contents($work . '/phase3/probes/extra.expect', "accept\n");
$check('a specimen on disk that the cases file does not know is refused (exit 2)', $run('ok') === 2);
unlink($work . '/phase3/probes/extra.php');
unlink($work . '/phase3/probes/extra.expect');
file_put_contents($work . '/phase3/probes/a-valid.expect', "reject\n");
$check('a recorded expectation that disagrees with the cases file is refused (exit 2)', $run('ok') === 2);
file_put_contents($work . '/phase3/probes/a-valid.expect', "accept\n");
file_put_contents($work . '/phase3/probes/a-valid.php', '');
$check('an empty specimen is refused (exit 2)', $run('ok') === 2);
file_put_contents($work . '/phase3/probes/a-valid.php', "<?php\n\$a = 1;\n");
unlink($work . '/phase3/probes/a-valid.php');
unlink($work . '/phase3/probes/a-valid.expect');
$check('an empty set of specimens is refused, never a success with zero cases (exit 2)', $run('ok') === 2);
exec('rm -rf ' . escapeshellarg($work));

printf("qualification evidence controls: %d passed, %d failed\n", $passed, $failures);
exit($failures === 0 ? 0 : 1);
