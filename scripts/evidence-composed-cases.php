<?php

declare(strict_types=1);

// P4-03 evidence: runs a directory of PHP cases through every implemented check except the switch comment records (the three
// strategy B components over the real tool, the supplemental checks and the switch checker) and writes one row per case. It
// is evidence, not a command: the composed public command is a later unit.
// Case sources are either the Phase 3 specimen files (`<name>.php` with `<name>.expect`: `accept` or `reject` on its first line)
// or the donor corpus dump (`cases.json`, each case `[passes, source]`, docs/evidence/phase-3/prior-art/dump-slug-corpus.sh).
//
// The kit column is the WORST actual outcome of the case (accept, violation, unresolved, error), never folded: only a
// Violation can agree with an expected reject, so an Error (an operational failure) or an Unresolved result is a difference
// and fails the run, it is never a proof of the intended style violation. Every component keeps its own outcome column. An
// input that is missing, unreadable, duplicated after name normalisation or not the expected number of cases fails the run.
//
// Usage: php scripts/evidence-composed-cases.php <tool executable> <probes|mixed|corpus> <input directory> <output .tsv> <expected case count>
require dirname(__DIR__) . '/tests/bootstrap.php';

use Maatify\PerCsKit\CaseFlow\RecordLedger;
use Maatify\PerCsKit\CaseFlow\SwitchChecker;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Source\SourceFile;
use Maatify\PerCsKit\StrategyB\FixerLane;
use Maatify\PerCsKit\StrategyB\ProcessFixerRunner;
use Maatify\PerCsKit\StrategyB\StrategyBLane;
use Maatify\PerCsKit\Supplemental\SupplementalChecker;
use Maatify\PerCsKit\Token\SourceTokenizer;

if ($argc !== 6 || !in_array($argv[2], ['probes', 'mixed', 'corpus'], true) || preg_match('/\A[1-9][0-9]*\z/', $argv[5]) !== 1) {
    fwrite(STDERR, "usage: evidence-composed-cases.php <tool executable> <probes|mixed|corpus> <input directory> <output .tsv> <expected case count>\n");
    exit(2);
}
[, $tool, $kind, $directory, $output] = $argv;
$expectedCount = (int) $argv[5];

/**
 * Stops the run: the evidence cannot be trusted.
 */
function refuse(string $message): never
{
    fwrite(STDERR, "FAIL: $message\n");
    exit(2);
}

/**
 * Reads a file completely or stops the run.
 */
function readCase(string $path): string
{
    $contents = @file_get_contents($path);
    if ($contents === false) {
        refuse("cannot read $path");
    }

    return $contents;
}

/** @var array<string, array{string, string}> $cases Name to expected verdict and source. */
$cases = [];
if ($kind === 'corpus') {
    $decoded = json_decode(readCase($directory . '/cases.json'), true);
    if (!is_array($decoded)) {
        refuse('cases.json is not a JSON object');
    }
    foreach ($decoded as $name => $case) {
        if (!is_array($case) || !is_string($case[1] ?? null)) {
            refuse('unexpected case shape: ' . $name);
        }
        if (stripos($case[1], 'switch') === false) {
            $cases[(string) $name] = [($case[0] ?? false) === true ? 'accept' : 'reject', $case[1]];
        }
    }
} else {
    $sources = glob($directory . '/*.php');
    $expectations = glob($directory . '/*.expect');
    if ($sources === false || $expectations === false) {
        refuse("cannot list $directory");
    }
    foreach ($expectations as $expectation) {
        if (!is_file(substr($expectation, 0, -7) . '.php')) {
            refuse('an expectation has no specimen: ' . basename($expectation));
        }
    }
    foreach ($sources as $file) {
        $lines = explode("\n", readCase(substr($file, 0, -4) . '.expect'));
        $first = trim($lines[0]);
        if ($first !== 'accept' && $first !== 'reject') {
            refuse('unusable expectation for ' . basename($file));
        }
        $cases[basename($file, '.php')] = [$first, readCase($file)];
    }
}
ksort($cases, SORT_STRING);
if (count($cases) !== $expectedCount) {
    refuse(sprintf('%d cases found, %d expected: the specimen set is incomplete or changed', count($cases), $expectedCount));
}

$worstOf = static function (array $outcomes): Outcome {
    $worst = Outcome::Accepted;
    foreach ($outcomes as $outcome) {
        if ($outcome->rank() > $worst->rank()) {
            $worst = $outcome;
        }
    }

    return $worst;
};

/** @var array<string, SourceFile> $files */
$files = [];
/** @var array<string, array<string, list<Outcome>>> $components Case name to component to outcomes. */
$components = [];
$nameOf = [];
/** @var array<string, list<string>> $codes Case name to the diagnostic codes of every component. */
$codes = [];
/** @var array<string, array<string, true>> $notRun Case name to the components that were never executed for it. */
$notRun = [];
foreach ($cases as $name => [, $source]) {
    $path = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) . '.php';
    if (isset($nameOf[$path])) {
        refuse("two cases share the path $path after name normalisation: " . $nameOf[$path] . ' and ' . $name);
    }
    $nameOf[$path] = $name;
    $outcome = SourceTokenizer::parseContents($path, $source);
    if ($outcome->source === null) {
        $components[$name]['parse'][] = Outcome::Error;
        $codes[$name][] = 'parse:Error:' . ($outcome->diagnostic->code ?? 'PARSE_FAILURE');
        foreach (['supplemental', 'switch', 'class_definition', 'method_argument_space', 'other_rules'] as $skipped) {
            $notRun[$name][$skipped] = true;
        }
        continue;
    }
    $files[$name] = new SourceFile($path, $source);
    foreach (SupplementalChecker::check($outcome->source) as $diagnostic) {
        $components[$name]['supplemental'][] = $diagnostic->outcome;
        $codes[$name][] = 'supplemental:' . $diagnostic->outcome->name . ':' . $diagnostic->code;
    }
    [$ledger] = RecordLedger::parse('');
    foreach (SwitchChecker::verify([$outcome->source], $ledger) as $diagnostic) {
        $components[$name]['switch'][] = $diagnostic->outcome;
        $codes[$name][] = 'switch:' . $diagnostic->outcome->name . ':' . $diagnostic->code;
    }
}
$lanes = new StrategyBLane(new ProcessFixerRunner($tool));
$perFileCodes = [
    'STRATEGY_B_REWRITE_UNPARSABLE', 'STRATEGY_B_UNACCOUNTED_CHANGE', 'STRATEGY_B_STRUCTURE_UNREADABLE',
    'STRATEGY_B_TOKEN_DIFFERENCE', 'STRATEGY_B_BASE_RULE_DIFFERENCE', 'STRATEGY_B_UNCLASSIFIED_EDIT',
];
foreach (FixerLane::cases() as $lane) {
    $result = $lanes->verify($lane, array_values($files));
    foreach ($result->diagnostics as $diagnostic) {
        // Only these codes belong to one file's own rewrite. Any other diagnostic, even one that names a path, aborted the whole
        // lane before any other file was accounted (the lane returns early): the files that did not get a diagnostic were never
        // verified in this lane, so no row may be written for them, accepted or otherwise.
        if (!in_array($diagnostic->code, $perFileCodes, true) || $diagnostic->path === '' || !isset($nameOf[$diagnostic->path])) {
            refuse('the ' . $lane->value . ' lane failed as a whole (' . $diagnostic->code . ($diagnostic->path === '' ? '' : ' at ' . $diagnostic->path) . '), so the other files were never verified in it and no case can be judged');
        }
        $components[$nameOf[$diagnostic->path]][$lane->value][] = $diagnostic->outcome;
        $codes[$nameOf[$diagnostic->path]][] = $lane->value . ':' . $diagnostic->outcome->name . ':' . $diagnostic->code;
    }
    if ($result->examined !== count($files)) {
        refuse('the ' . $lane->value . ' lane examined ' . $result->examined . ' of ' . count($files) . ' files');
    }
}
$componentNames = ['parse', 'supplemental', 'switch', 'class_definition', 'method_argument_space', 'other_rules'];

// The donor corpus is made of short snippets that only exercise the donor's argument-layout check: most lack the blank line after the
// open tag or place a declaration brace differently, which the other preset rules report. For that corpus the `layout` column
// leaves the base component and class_definition out and `all` keeps everything; both are written, neither is hidden.
$verdictOf = static function (Outcome $worst, string $expected): string {
    if ($worst === Outcome::Accepted) {
        return $expected === 'accept' ? 'agree' : 'DIFFERENT';
    }

    return $worst === Outcome::Violation && $expected === 'reject' ? 'agree' : ($worst === Outcome::Violation ? 'DIFFERENT' : 'NOT-A-VERDICT');
};
$rows = ["case\texpected\tall\tall_agreement\tlayout\tlayout_agreement\t" . implode("\t", $componentNames) . "\tfindings"];
$tally = [];
foreach ($cases as $name => [$expected]) {
    $perComponent = [];
    foreach ($componentNames as $component) {
        $perComponent[$component] = $worstOf($components[$name][$component] ?? []);
    }
    // A component that never ran for the case (the source did not parse, so no other component was executed) is not an accept:
    // it is written as `not-run` and counts as an Error in the worst outcome.
    $shown = [];
    foreach ($componentNames as $component) {
        $shown[$component] = isset($notRun[$name][$component]) ? 'not-run' : strtolower($perComponent[$component]->name);
        if (isset($notRun[$name][$component])) {
            $perComponent[$component] = Outcome::Error;
        }
    }
    $all = $worstOf($perComponent);
    $layout = $kind === 'corpus'
        ? $worstOf(array_diff_key($perComponent, ['other_rules' => 1, 'class_definition' => 1]))
        : $all;
    $key = $expected . ' -> all ' . strtolower($all->name) . ' [' . $verdictOf($all, $expected) . '], layout ' . strtolower($layout->name) . ' [' . $verdictOf($layout, $expected) . ']';
    $tally[$key] = ($tally[$key] ?? 0) + 1;
    $rows[] = implode("\t", [
        $name, $expected, strtolower($all->name), $verdictOf($all, $expected), strtolower($layout->name), $verdictOf($layout, $expected),
        ...array_values($shown),
        ($codes[$name] ?? []) === [] ? '-' : implode(',', $codes[$name]),
    ]);
}
if (file_put_contents($output, implode("\n", $rows) . "\n") === false) {
    refuse("cannot write $output");
}
ksort($tally);
echo count($cases) . " cases ($kind)\n";
foreach ($tally as $key => $count) {
    echo str_pad((string) $count, 4, ' ', STR_PAD_LEFT) . "  $key\n";
}
if ($kind !== 'corpus') {
    // The Phase 3 specimens carry the expectation that the study recorded for the real tool: anything but agreement fails, and an
    // operational error or an unresolved result is never read as the intended violation.
    foreach (array_keys($tally) as $key) {
        if (!str_contains($key, '[agree], layout') || !str_ends_with($key, '[agree]')) {
            fwrite(STDERR, "FAIL: a specimen does not agree with its recorded expectation ($key)\n");
            exit(1);
        }
    }
}
