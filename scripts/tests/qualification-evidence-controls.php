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

// ---- the suite analyzer: result kind, run-level findings, the saved files, the baseline ----
$kindWrong = str_replace('RESULT VIOLATION exit=8', 'RESULT UNRESOLVED exit=8', $right);
$check('a rejected fixture whose RESULT kind is not VIOLATION fails', judgeFixture(false, ['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $target, 8, $kindWrong, '', 'ok') !== []);
$mixedRun = $report("VIOLATION SWITCH_FALLTHROUGH_UNDOCUMENTED $target:6 A non-empty case falls through.\nUNRESOLVED INCOMPLETE_VERIFICATION - A check did not run.\n");
$check('a Violation with a legitimate run-level Unresolved beside it holds (worst outcome, no rule forbids every extra finding)', judgeFixture(false, ['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $target, 8, $mixedRun, '', 'ok') === []);
$onlyU = $report("UNRESOLVED SWITCH_FALLTHROUGH_UNDOCUMENTED $target:6 x\n");
$check('an Unresolved finding of the expected code is not the Violation cause', judgeFixture(false, ['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $target, 8, $onlyU, '', 'ok') !== []);
$elsewhere = $report("VIOLATION SWITCH_FALLTHROUGH_UNDOCUMENTED $target:6 x\nVIOLATION OTHER src/Baseline.php:3 y\n");
$check('a finding about another file (the baseline) fails even beside the expected obligation', judgeFixture(false, ['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $target, 8, $elsewhere, '', 'ok') !== []);
$check('one source captured instead of the baseline and the fixture fails', judgeFixture(true, [], $target, 0, str_replace('captured: 2', 'captured: 1', $accepted), '', 'ok') !== []);
$files = ['out' => 'x', 'err' => '', 'status' => "0\n", 'preserved' => "ok\n"];
$check('the saved files of an invocation, an empty standard error included, are valid', judgeLogFiles($files) === []);
$check('an unreadable standard error is not an empty one', judgeLogFiles([...$files, 'err' => null]) !== []);
$check('a missing saved output fails', judgeLogFiles([...$files, 'out' => null]) !== []);
$check('a status that is not an integer fails (never cast to zero)', judgeLogFiles([...$files, 'status' => "abc\n"]) !== []);
$check('an unknown preservation marker fails', judgeLogFiles([...$files, 'preserved' => "maybe\n"]) !== []);
$baselineOut = "per-cs-kit check\nphp files captured: 1\nphp files examined: 1\nother files not examined: 0\nrequired checks executed: 8 of 8\nRESULT ACCEPTED exit=0 diagnostics=0\n";
$check('the conforming baseline holds', judgeBaseline(0, $baselineOut, '', 'ok') === []);
$check('a baseline with a finding line fails', judgeBaseline(0, str_replace("RESULT", "VIOLATION X src/Baseline.php:3 y\nRESULT", $baselineOut), '', 'ok') !== []);
$check('a baseline that examined two files fails', judgeBaseline(0, str_replace('captured: 1', 'captured: 2', $baselineOut), '', 'ok') !== []);
$check('a baseline that examined zero files fails', judgeBaseline(0, str_replace('examined: 1', 'examined: 0', $baselineOut), '', 'ok') !== []);
$check('a baseline with another file not examined fails', judgeBaseline(0, str_replace('other files not examined: 0', 'other files not examined: 1', $baselineOut), '', 'ok') !== []);
$check('a baseline with standard error fails', judgeBaseline(0, $baselineOut, 'x', 'ok') !== []);
$check('a baseline that was not preserved fails', judgeBaseline(0, $baselineOut, '', 'changed') !== []);
$check('a baseline with a non-zero status fails', judgeBaseline(3, $baselineOut, '', 'ok') !== []);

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

// ---- the obligation judge: target, cause, counts ----
$summaryOne = "php files captured: 1\nphp files examined: 1\nother files not examined: 0\nrequired checks executed: 8 of 8\n";
$lineOf = static fn(array $f): string => ['V' => 'VIOLATION', 'U' => 'UNRESOLVED', 'E' => 'ERROR'][$f[0]] . " {$f[1]} {$f[2]} {$f[3]}";
$outputOf = static fn(array $findings, string $result, int $status, ?string $summary = null): string => ($summary ?? $summaryOne)
    . implode('', array_map(static fn(array $f): string => $lineOf($f) . "\n", $findings)) . "RESULT $result exit=$status diagnostics=" . count($findings) . "\n";
$find = static fn(string $kind, string $code, string $location = 'src/case.php:5', string $message = ''): array => [$kind, $code, $location, $message];
$judge = static function (string $outcome, array $expected, int $status, string $result, array $findings, array $o = []) use ($outputOf): array {
    return judgeCase($outcome, $expected, $status, $o['output'] ?? $outputOf($findings, $result, $status, $o['summary'] ?? null), $o['errors'] ?? '', $o['preserved'] ?? true, $findings, $o['path'] ?? 'src/case.php');
};
$check('an expected violation on the case file holds', $judge('violation', ['V:ARRAY_CLOSER_NOT_ON_NEXT_LINE'], 8, 'VIOLATION', [$find('V', 'ARRAY_CLOSER_NOT_ON_NEXT_LINE')]) === []);
$check('a violation of another rule is not the expected obligation', $judge('violation', ['V:ARRAY_CLOSER_NOT_ON_NEXT_LINE'], 8, 'VIOLATION', [$find('V', 'ARRAY_MULTIPLE_VALUES_ON_LINE')]) !== []);
$check('the expected code reported on ANOTHER FILE is not the proof for the case file (F11-03 counterexample 1)', $judge('violation', ['V:ARRAY_CLOSER_NOT_ON_NEXT_LINE'], 8, 'VIOLATION', [$find('V', 'ARRAY_CLOSER_NOT_ON_NEXT_LINE', 'src/other.php:5')]) !== []);
$check('a Violation outcome whose only finding is Unresolved is not a rejection (counterexample 2: declared U only)', $judge('violation', ['U:SWITCH_CLAIM_CONTRADICTED'], 8, 'VIOLATION', [$find('U', 'SWITCH_CLAIM_CONTRADICTED')]) !== []);
$check('a Violation outcome that declares its Violation cause but only an Unresolved finding was observed fails', $judge('violation', ['V:A', 'U:B'], 8, 'VIOLATION', [$find('U', 'B')]) !== []);
$check('a Violation outcome with its declared Violation cause and an Unresolved finding beside it holds (worst outcome, no U turned into V)', $judge('violation', ['U:B', 'V:A'], 8, 'VIOLATION', [$find('U', 'B'), $find('V', 'A')]) === []);
$check('an unresolved case with a Violation fails', $judge('unresolved', ['U:SWITCH_CLAIM_CONTRADICTED'], 8, 'VIOLATION', [$find('U', 'SWITCH_CLAIM_CONTRADICTED'), $find('V', 'X')]) !== []);
$check('an unresolved case that holds', $judge('unresolved', ['U:SWITCH_CLAIM_CONTRADICTED'], 3, 'UNRESOLVED', [$find('U', 'SWITCH_CLAIM_CONTRADICTED')]) === []);
$check('a rejected case with an Error fails', $judge('violation', ['V:A'], 8, 'VIOLATION', [$find('V', 'A'), $find('E', 'B')]) !== []);
$check('an accepted case holds', $judge('accept', [], 0, 'ACCEPTED', []) === []);
$check('an accepted case with standard error fails', $judge('accept', [], 0, 'ACCEPTED', [], ['errors' => 'x']) !== []);
$check('a modified tree fails', $judge('accept', [], 0, 'ACCEPTED', [], ['preserved' => false]) !== []);
$check('a result of another kind than the outcome fails (RESULT UNRESOLVED at exit 8)', $judge('violation', ['V:A'], 8, 'UNRESOLVED', [$find('V', 'A')]) !== []);
$check('zero files captured and examined with a textual 8 of 8 fails (counterexample 4)', $judge('accept', [], 0, 'ACCEPTED', [], ['summary' => "php files captured: 0\nphp files examined: 0\nother files not examined: 0\nrequired checks executed: 8 of 8\n"]) !== []);
$check('two files captured fails: the one case file only', $judge('accept', [], 0, 'ACCEPTED', [], ['summary' => "php files captured: 2\nphp files examined: 2\nother files not examined: 0\nrequired checks executed: 8 of 8\n"]) !== []);
$check('an unexamined other file fails', $judge('accept', [], 0, 'ACCEPTED', [], ['summary' => "php files captured: 1\nphp files examined: 1\nother files not examined: 1\nrequired checks executed: 8 of 8\n"]) !== []);
$check('seven of eight checks fail', $judge('accept', [], 0, 'ACCEPTED', [], ['summary' => "php files captured: 1\nphp files examined: 1\nother files not examined: 0\nrequired checks executed: 7 of 8\n"]) !== []);
$check('a missing summary line fails (never read as zero)', $judge('accept', [], 0, 'ACCEPTED', [], ['summary' => "php files captured: 1\nrequired checks executed: 8 of 8\n"]) !== []);
$check('a diagnostics count that disagrees with the finding lines fails', judgeCase('violation', ['V:A'], 8, str_replace('diagnostics=1', 'diagnostics=3', $outputOf([$find('V', 'A')], 'VIOLATION', 8)), '', true, [$find('V', 'A')], 'src/case.php') !== []);
$check('an error case needs an expected Error', $judge('error', ['U:A'], 2, 'ERROR', [$find('E', 'B'), $find('U', 'A')]) !== []);
// the unsupported-host branch
$incomplete = $find('U', 'INCOMPLETE_VERIFICATION', '-', 'Required checks did not run: token-comparison, switch-case-verification, class-definition-lane, method-argument-space-lane, supplemental-baseline-gaps, base-preset-lane.');
$parse = [$find('E', 'PARSE_FAILURE', 'src/case.php:6', 'cannot parse'), $find('E', 'PHP_SYNTAX_INVALID', 'src/case.php:6', 'rejects')];
$unsupported = [$incomplete, ...$parse];
$summaryTwo = "php files captured: 1\nphp files examined: 1\nother files not examined: 0\nrequired checks executed: 2 of 8\n";
$unsup = static fn(array $findings, array $o = []): array => judgeUnparsable($o['status'] ?? 2, $o['output'] ?? $outputOf($findings, 'ERROR', 2, $summaryTwo), $o['errors'] ?? '', $o['preserved'] ?? true, $findings, 'src/case.php');
$check('an unsupported source that is a coherent Error with the incomplete accounting holds (captured 1, examined 1, 2 of 8)', $unsup($unsupported) === []);
$check('an unsupported source that is Accepted fails', judgeUnparsable(0, "RESULT ACCEPTED exit=0 diagnostics=0\n", '', true, [], 'src/case.php') !== []);
$check('an unsupported source with a modified tree fails', $unsup($unsupported, ['preserved' => false]) !== []);
$check('an unsupported source with standard error fails', $unsup($unsupported, ['errors' => 'oops']) !== []);
$check('an unsupported report without a RESULT line fails (counterexample 3)', $unsup($unsupported, ['output' => $summaryTwo . implode('', array_map(static fn(array $f): string => $lineOf($f) . "\n", $unsupported))]) !== []);
$check('an unsupported source whose PARSE_FAILURE is about ANOTHER FILE fails (counterexample 3)', $unsup([$incomplete, $find('E', 'PARSE_FAILURE', 'src/other.php:6', 'x'), $find('E', 'PHP_SYNTAX_INVALID', 'src/other.php:6', 'y')]) !== []);
$check('an unsupported source with zero files captured and examined fails', $unsup($unsupported, ['output' => $outputOf($unsupported, 'ERROR', 2, "php files captured: 0\nphp files examined: 0\nother files not examined: 0\nrequired checks executed: 2 of 8\n")]) !== []);
$check('an unsupported source whose run is not marked incomplete (8 of 8 checks) fails', $unsup($unsupported, ['output' => $outputOf($unsupported, 'ERROR', 2, $summaryOne)]) !== []);
$check('an unsupported source without the INCOMPLETE_VERIFICATION finding fails', $unsup($parse) !== []);
$check('an unsupported source whose incomplete finding names the wrong number of checks fails', $unsup([$find('U', 'INCOMPLETE_VERIFICATION', '-', 'Required checks did not run: base-preset-lane.'), ...$parse]) !== []);
$check('an unsupported source with a status that is not 2 fails', $unsup($unsupported, ['status' => 3]) !== []);

// F11-03 residual: a location exception never substitutes for the expected source finding
foreach (['-', 'records.txt:1', 'records.txt.other:1', 'src/case.php.bak:5', 'src/case.phpx:5', 'xsrc/case.php:5'] as $location) {
    $check("the expected source code reported at '$location' is not the proof for the case file", $judge('violation', ['V:ARRAY_CLOSER_NOT_ON_NEXT_LINE'], 8, 'VIOLATION', [$find('V', 'ARRAY_CLOSER_NOT_ON_NEXT_LINE', $location)]) !== []);
}
$check('the expected source code at the case file without a line holds', $judge('violation', ['V:A'], 8, 'VIOLATION', [$find('V', 'A', 'src/case.php')]) === []);
$check('a record-wide Error expected at the run-level location holds', $judge('error', ['E:RECORD_MALFORMED'], 2, 'ERROR', [$find('E', 'RECORD_MALFORMED', '-', 'x')]) === []);
$check('a record-wide Error reported at a source location is not the run-level obligation', $judge('error', ['E:RECORD_DUPLICATE'], 2, 'ERROR', [$find('E', 'RECORD_DUPLICATE', 'src/case.php:5', 'x')]) !== []);
$check('a record-wide Error reported at records.txt is not the run-level obligation', $judge('error', ['E:RECORD_MALFORMED'], 2, 'ERROR', [$find('E', 'RECORD_MALFORMED', 'records.txt:1', 'x')]) !== []);
$check('RECORD_UNUSED and RECORD_AMBIGUOUS must carry the case source path (run-level is refused)', $judge('violation', ['U:RECORD_UNUSED', 'V:A'], 8, 'VIOLATION', [$find('U', 'RECORD_UNUSED', '-', 'x'), $find('V', 'A')]) !== []);
$check('RECORD_UNUSED at the case source beside a Violation holds', $judge('violation', ['U:RECORD_UNUSED', 'V:A'], 8, 'VIOLATION', [$find('U', 'RECORD_UNUSED', 'src/case.php:7', 'x'), $find('V', 'A')]) === []);
$check('an operational Error beside a rejection is refused, even at the run-level location', $judge('violation', ['V:A'], 8, 'VIOLATION', [$find('V', 'A'), $find('E', 'RECORD_MALFORMED', '-', 'x')]) !== [] /* an Error beside a rejection is refused as before */);
$check('an additional source-bound finding at a run-level location is refused', $judge('violation', ['V:A'], 8, 'VIOLATION', [$find('V', 'A'), $find('U', 'RECORD_UNUSED', '-', 'x')]) !== []);
$check('an incomplete verification in a run that executed 8 of 8 is refused', $judge('violation', ['V:A'], 8, 'VIOLATION', [$find('V', 'A'), $find('U', 'INCOMPLETE_VERIFICATION', '-', 'Required checks did not run: base-preset-lane.')]) !== []);
$check('an unsupported source whose incomplete finding is at a source location fails', $unsup([$find('U', 'INCOMPLETE_VERIFICATION', 'src/case.php:1', 'Required checks did not run: token-comparison, switch-case-verification, class-definition-lane, method-argument-space-lane, supplemental-baseline-gaps, base-preset-lane.'), ...$parse]) !== []);
$check('an unsupported source whose missing checks are not required check identities fails (six arbitrary strings)', $unsup([$find('U', 'INCOMPLETE_VERIFICATION', '-', 'Required checks did not run: a, b, c, d, e, f.'), ...$parse]) !== []);
$check('an unsupported source whose missing checks repeat one identity fails', $unsup([$find('U', 'INCOMPLETE_VERIFICATION', '-', 'Required checks did not run: token-comparison, token-comparison, class-definition-lane, method-argument-space-lane, supplemental-baseline-gaps, base-preset-lane.'), ...$parse]) !== []);
$check('an unsupported source whose missing checks are out of canonical order fails', $unsup([$find('U', 'INCOMPLETE_VERIFICATION', '-', 'Required checks did not run: switch-case-verification, token-comparison, class-definition-lane, method-argument-space-lane, supplemental-baseline-gaps, base-preset-lane.'), ...$parse]) !== []);
$check('an unsupported source whose PARSE_FAILURE is at the run-level location fails', $unsup([$incomplete, $find('E', 'PARSE_FAILURE', '-', 'x'), $find('E', 'PHP_SYNTAX_INVALID', 'src/case.php:6', 'y')]) !== []);

// ---- the driver, as a process, with a fake launcher ----
$work = sys_get_temp_dir() . '/qualification-controls.' . bin2hex(random_bytes(4));
mkdir($work . '/phase3/probes', 0777, true);
mkdir($work . '/phase3/mixed', 0777, true);
file_put_contents($work . '/phase3/probes/a-valid.php', "<?php\n\$a = 1;\n");
file_put_contents($work . '/phase3/probes/a-valid.expect', "accept\n");
file_put_contents($work . '/phase3/mixed/b-invalid.php', "<?php\n// INVALID\n");
file_put_contents($work . '/phase3/mixed/b-invalid.expect', "reject\n");
$cases = "<?php\nreturn ['specimens' => ['probes/a-valid' => ['accept'], 'mixed/b-invalid' => ['violation', ['V:CODE_X']]], 'gaps' => ['g-ok' => ['accept', 'o', [], \"<?php\\n\"], 'g-new' => ['accept', 'o', [], \"<?php\\n// NEWPHP\\n\", '99.0.0'], 'g-grammar' => ['parse-error', 'o', [], \"<?php\\n// NEWPHP\\n\"]]];\n";
file_put_contents($work . '/cases.php', $cases);
$launcher = <<<'SH'
#!/usr/bin/env bash
mode="${FAKE_MODE:-ok}"
counts='php files captured: 1\nphp files examined: 1\nother files not examined: 0\n'
[[ "$mode" == zero ]] && counts='php files captured: 0\nphp files examined: 0\nother files not examined: 0\n'
if grep -q NEWPHP src/case.php; then
  [[ "$mode" == new-mutate ]] && echo changed >> src/case.php
  [[ "$mode" == new-stderr ]] && echo oops >&2
  [[ "$mode" == new-accept ]] && { printf "${counts}required checks executed: 8 of 8\nRESULT ACCEPTED exit=0 diagnostics=0\n"; exit 0; }
  [[ "$mode" == new-elsewhere ]] && { printf "${counts}required checks executed: 2 of 8\nUNRESOLVED INCOMPLETE_VERIFICATION - Required checks did not run: token-comparison, switch-case-verification, class-definition-lane, method-argument-space-lane, supplemental-baseline-gaps, base-preset-lane.\nERROR PARSE_FAILURE src/other.php:2 x\nRESULT ERROR exit=2 diagnostics=2\n"; exit 2; }
  printf "${counts}required checks executed: 2 of 8\nUNRESOLVED INCOMPLETE_VERIFICATION - Required checks did not run: token-comparison, switch-case-verification, class-definition-lane, method-argument-space-lane, supplemental-baseline-gaps, base-preset-lane.\nERROR PARSE_FAILURE src/case.php:2 x\nRESULT ERROR exit=2 diagnostics=2\n"
  exit 2
fi
[[ "$mode" == mutate ]] && echo changed >> src/case.php
[[ "$mode" == stderr ]] && echo oops >&2
if grep -q INVALID src/case.php; then
  code=CODE_X; loc=src/case.php; [[ "$mode" == wrongcode ]] && code=CODE_Y; [[ "$mode" == elsewhere ]] && loc=src/other.php
  printf "${counts}required checks executed: 8 of 8\nVIOLATION %s %s:2 m\nRESULT VIOLATION exit=8 diagnostics=1\n" "$code" "$loc"
  exit 8
fi
printf "${counts}required checks executed: 8 of 8\nRESULT ACCEPTED exit=0 diagnostics=0\n"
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
$check('the driver fails when the expected code is reported on another file', $run('elsewhere') === 1);
$check('the driver fails when no file was captured or examined although eight checks are claimed', $run('zero') === 1);
$check('the driver refuses a report path whose directory does not exist (exit 2)', $run('ok', ['out' => $work . '/missing-directory/out.txt']) === 2);
$check('the unsupported-host branch holds when the source is an Error and nothing else', $run('ok') === 0);
$check('the unsupported-host branch fails when the tree is modified', $run('new-mutate') === 1);
$check('the unsupported-host branch fails on standard error', $run('new-stderr') === 1);
$check('the unsupported-host branch fails when the source is Accepted', $run('new-accept') === 1);
$check('the unsupported-host branch fails when the parse failure is about another file', $run('new-elsewhere') === 1);
$check('a missing launcher is refused (exit 2)', $run('ok', ['launcher' => $work . '/no-such-launcher']) === 2);
$check('a missing cases file is refused (exit 2)', $run('ok', ['cases' => $work . '/no-cases.php']) === 2);
// F11-05: the report path is an output, never an input; an unsafe path is refused with the file untouched
$digestOf = static fn(string $path): string|false => is_file($path) ? hash_file('sha256', $path) : false;
$untouched = static function (array $overrides, string $protectedFile) use ($run, $digestOf): bool {
    $before = $digestOf($protectedFile);

    return $run('ok', $overrides) === 2 && $before !== false && $digestOf($protectedFile) === $before;
};
$check('the driver refuses the cases file as its report path and leaves it untouched', $untouched(['out' => $work . '/cases.php'], $work . '/cases.php'));
$check('the driver refuses a specimen as its report path and leaves it untouched', $untouched(['out' => $work . '/phase3/probes/a-valid.php'], $work . '/phase3/probes/a-valid.php'));
$check('the driver refuses the recorded expectation as its report path and leaves it untouched', $untouched(['out' => $work . '/phase3/mixed/b-invalid.expect'], $work . '/phase3/mixed/b-invalid.expect'));
$check('the driver refuses the launcher as its report path and leaves it untouched', $untouched(['out' => $work . '/launcher.sh'], $work . '/launcher.sh'));
$check('the driver refuses an alias of an input (./ and ..) and leaves it untouched', $untouched(['out' => $work . '/phase3/../cases.php'], $work . '/cases.php') && $untouched(['out' => $work . '/./cases.php'], $work . '/cases.php'));
link($work . '/cases.php', $work . '/cases-hard.php');
$check('the driver refuses a hard link of an input and leaves the input untouched', $untouched(['out' => $work . '/cases-hard.php'], $work . '/cases.php'));
unlink($work . '/cases-hard.php');
symlink($work . '/cases.php', $work . '/cases-link.php');
$check('the driver refuses a symbolic link as its report path and leaves link and input untouched', $untouched(['out' => $work . '/cases-link.php'], $work . '/cases.php') && is_link($work . '/cases-link.php'));
unlink($work . '/cases-link.php');
$check('the driver refuses a directory as its report path (exit 2)', $run('ok', ['out' => $work . '/phase3']) === 2 && is_dir($work . '/phase3'));
file_put_contents($work . '/old-report.txt', "old success\n");
$check('a stale report is removed when a later attempt is refused for another reason (missing launcher)', $run('ok', ['out' => $work . '/old-report.txt', 'launcher' => $work . '/no-such-launcher']) === 2 && !file_exists($work . '/old-report.txt'));
file_put_contents($work . '/old-report.txt', "old success\n");
$check('a stale report is replaced by the new complete report of a successful attempt', $run('ok', ['out' => $work . '/old-report.txt']) === 0 && str_contains((string) file_get_contents($work . '/old-report.txt'), 'failures 0') && glob($work . '/old-report.txt.partial-*') === []);
file_put_contents($work . '/old-report.txt', "old success\n");
$check('a stale report does not survive a failed attempt (a case fails)', $run('wrongcode', ['out' => $work . '/old-report.txt']) === 1 && is_file($work . '/old-report.txt') && !str_contains((string) file_get_contents($work . '/old-report.txt'), 'old success'));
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

// ---- the suite verification command and the record lifecycle (F11-05): fail closed ----
$shell = static function (string $command, array $env = []): int {
    $prefix = '';
    foreach ($env as $name => $value) {
        $prefix .= $name . '=' . escapeshellarg($value) . ' ';
    }
    exec('env ' . $prefix . $command . ' >/dev/null 2>&1', $unused, $status);

    return $status;
};
$work2 = sys_get_temp_dir() . '/qualification-shell-controls.' . bin2hex(random_bytes(4));
mkdir($work2 . '/shims', 0777, true);
$fakeCli = $work2 . '/fake-cli.sh';
file_put_contents($fakeCli, "#!/usr/bin/env bash\n[[ \"\${FAKE_CLI_MODE:-}\" == mutate ]] && echo x >> src/per-cs-fixture-x.php\nprintf 'RESULT VIOLATION exit=8 diagnostics=0\\n'\nexit \"\${FAKE_CLI_STATUS:-8}\"\n");
chmod($fakeCli, 0755);
file_put_contents($work2 . '/shims/shasum', "#!/bin/sh\nexit 1\n");
chmod($work2 . '/shims/shasum', 0755);
$suiteCommand = $root . '/scripts/qualify-composed-suite-command.sh';
$invocation = static function (array $env = [], bool $withRecords = true, string $logs = '') use ($work2, $fakeCli, $suiteCommand, $shell): array {
    $checkout = $work2 . '/checkout';
    $logDir = $logs !== '' ? $logs : $work2 . '/logs';
    exec('rm -rf ' . escapeshellarg($checkout) . ' ' . escapeshellarg($work2 . '/logs'));
    mkdir($checkout . '/src', 0777, true);
    mkdir($work2 . '/logs', 0777, true);
    file_put_contents($checkout . '/src/per-cs-fixture-x.php', "<?php\n");
    if ($withRecords) {
        file_put_contents($checkout . '/records.txt', "src/per-cs-fixture-x.php\t3\tcase 1:\tcomment\n");
    }
    $status = $shell('bash -c ' . escapeshellarg('cd ' . escapeshellarg($checkout) . ' && exec bash ' . escapeshellarg($suiteCommand)), $env + ['KIT_CLI' => $fakeCli, 'LOGS' => $logDir]);

    return [$status, @file_get_contents($work2 . '/logs/per-cs-fixture-x.preserved'), @file_get_contents($work2 . '/logs/per-cs-fixture-x.status')];
};
[$status, $marker, $saved] = $invocation();
$check('the verification command returns the status of the command and proves preservation (exit 8, marker ok)', $status === 8 && trim((string) $marker) === 'ok' && trim((string) $saved) === '8');
[$status, $marker] = $invocation(['FAKE_CLI_MODE' => 'mutate']);
$check('a command that modifies the checkout is exit 99 with the marker changed', $status === 99 && trim((string) $marker) === 'changed');
[$status, $marker] = $invocation(['PATH' => $work2 . '/shims:' . (string) getenv('PATH')]);
$check('a fingerprint that cannot be computed leaves no preservation marker and exit 98', $status === 98 && $marker === false);
[$status, $marker] = $invocation([], false);
$check('records that cannot be prepared leave no preservation marker and exit 98', $status === 98 && $marker === false);
[$status, $marker] = $invocation([], true, $work2 . '/no-such-directory');
$check('a results directory that cannot be written leaves no preservation marker and exit 98', $status === 98 && $marker === false);
// An earlier record never stands for a failed attempt: it is removed before anything can fail.
$wrapper = $root . '/scripts/qualify-composed-suite.sh';
$stale = $work2 . '/stale.txt';
file_put_contents($stale, "old success\n");
$status = $shell('bash ' . escapeshellarg($wrapper) . ' lowest --php /no/such/php --evidence ' . escapeshellarg($stale));
$check('a run that fails at its start (no such interpreter) removes the earlier record at the evidence path', $status === 2 && !file_exists($stale));
file_put_contents($stale, "old success\n");
$status = $shell('bash ' . escapeshellarg($wrapper) . ' lowest --expect bogus --evidence ' . escapeshellarg($stale));
$check('a run with an unknown expectation removes the earlier record at the evidence path', $status === 2 && !file_exists($stale));
mkdir($work2 . '/bare', 0777, true);
symlink(trim((string) shell_exec('command -v php')), $work2 . '/bare/php');
foreach (['composer', 'git', 'tar', 'shasum'] as $tool) {
    file_put_contents($work2 . '/bare/' . $tool, "#!/bin/sh\nexit 0\n");
    chmod($work2 . '/bare/' . $tool, 0755);
}
foreach (['dirname', 'rm'] as $tool) {
    symlink(trim((string) shell_exec('command -v ' . $tool)), $work2 . '/bare/' . $tool);
}
file_put_contents($stale, "old success\n");
$status = $shell(escapeshellarg(trim((string) shell_exec('command -v bash'))) . ' ' . escapeshellarg($wrapper) . ' lowest --evidence ' . escapeshellarg($stale), ['PATH' => $work2 . '/bare']);
$check('a run that fails on a missing prerequisite (jq) removes the earlier record at the evidence path', $status === 1 && !file_exists($stale));
// F11-05: the evidence path of the wrapper is validated as an output BEFORE anything is removed. A disposable repository holds the
// wrapper, the lifecycle scripts and a tracked input; the same refusal paths as the Lead's reproduction (a nonexistent interpreter).
$repo = $work2 . '/repo';
mkdir($repo . '/scripts', 0777, true);
foreach (['qualify-composed-suite.sh', 'evidence-output.php', 'evidence-output-prepare.php'] as $name) {
    copy($root . '/scripts/' . $name, $repo . '/scripts/' . $name);
}
file_put_contents($repo . '/composer.json', "{\"name\": \"tracked/input\"}\n");
$shell('git -C ' . escapeshellarg($repo) . ' init -q && git -C ' . escapeshellarg($repo) . ' add -A');
$repoWrapper = 'bash ' . escapeshellarg($repo . '/scripts/qualify-composed-suite.sh') . ' lowest --php /no/such/php --evidence ';
$tracked = $repo . '/composer.json';
$trackedHash = hash_file('sha256', $tracked);
$status = $shell($repoWrapper . escapeshellarg($tracked));
$check('a tracked input given as the evidence path is refused (exit 2) and left untouched, before the interpreter check', $status === 2 && hash_file('sha256', $tracked) === $trackedHash);
$status = $shell($repoWrapper . escapeshellarg($repo . '/scripts/../composer.json'));
$check('an alias of the tracked input (..) is refused and the input stays', $status === 2 && is_file($tracked) && hash_file('sha256', $tracked) === $trackedHash);
link($tracked, $repo . '/hard.json');
$status = $shell($repoWrapper . escapeshellarg($repo . '/hard.json'));
$check('a hard link of the tracked input is refused and the input stays', $status === 2 && is_file($tracked) && hash_file('sha256', $tracked) === $trackedHash && is_file($repo . '/hard.json'));
unlink($repo . '/hard.json');
symlink($tracked, $repo . '/soft.json');
$status = $shell($repoWrapper . escapeshellarg($repo . '/soft.json'));
$check('a symbolic link to the tracked input is refused and both stay', $status === 2 && is_link($repo . '/soft.json') && hash_file('sha256', $tracked) === $trackedHash);
unlink($repo . '/soft.json');
$status = $shell($repoWrapper . escapeshellarg($repo . '/scripts'));
$check('a directory as the evidence path is refused and stays', $status === 2 && is_dir($repo . '/scripts'));
$status = $shell($repoWrapper . escapeshellarg($repo . '/scripts/qualify-composed-suite.sh'));
$check('the wrapper itself as the evidence path is refused and stays', $status === 2 && is_file($repo . '/scripts/qualify-composed-suite.sh'));
$status = $shell($repoWrapper . escapeshellarg($repo . '/no-such-dir/record.txt'));
$check('an evidence path in a directory that does not exist is refused (exit 2)', $status === 2);
mkdir($repo . '/docs/evidence/phase-5/p5-01', 0777, true);
file_put_contents($repo . '/docs/evidence/phase-5/p5-01/run-x.txt', "old success\n");
$shell('git -C ' . escapeshellarg($repo) . ' add -A');
$status = $shell($repoWrapper . escapeshellarg($repo . '/docs/evidence/phase-5/p5-01/run-x.txt'));
$check('a legitimate stale record (a recorded run, tracked) is still removed by an early refusal', $status === 2 && !file_exists($repo . '/docs/evidence/phase-5/p5-01/run-x.txt'));
// the interpreter is an input too, and a path that cannot be validated (no PHP at all) is left untouched
$fakeInterpreter = $work2 . '/interpreter-copy';
copy(trim((string) shell_exec('command -v php')), $fakeInterpreter);
chmod($fakeInterpreter, 0755);
$status = $shell('bash ' . escapeshellarg($repo . '/scripts/qualify-composed-suite.sh') . ' lowest --php ' . escapeshellarg($fakeInterpreter) . ' --evidence ' . escapeshellarg($fakeInterpreter));
$check('the interpreter given as the evidence path is refused and stays', $status === 2 && is_file($fakeInterpreter));
file_put_contents($work2 . '/untouched.txt', "old success\n");
mkdir($work2 . '/nophp', 0777, true);
foreach (['dirname', 'rm', 'git'] as $tool) {
    symlink(trim((string) shell_exec('command -v ' . $tool)), $work2 . '/nophp/' . $tool);
}
$status = $shell(escapeshellarg(trim((string) shell_exec('command -v bash'))) . ' ' . escapeshellarg($repo . '/scripts/qualify-composed-suite.sh') . ' lowest --php /no/such/php --evidence ' . escapeshellarg($work2 . '/untouched.txt'), ['PATH' => $work2 . '/nophp']);
$check('an evidence path that cannot be validated (no PHP) is refused and left untouched', $status === 2 && is_file($work2 . '/untouched.txt'));
exec('rm -rf ' . escapeshellarg($work2));

printf("qualification evidence controls: %d passed, %d failed\n", $passed, $failures);
exit($failures === 0 ? 0 : 1);
