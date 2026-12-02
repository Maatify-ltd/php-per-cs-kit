<?php

declare(strict_types=1);

// P4-03 evidence: runs a directory of PHP cases through every implemented check that is not the switch checker's
// comment obligation (the three strategy B components over the real tool, the supplemental checks and the switch
// checker) and writes one row per case. It is evidence, not a command: the composed public command is a later unit.
// Case sources are either the Phase 3 specimen files (`<name>.php` with `<name>.expect`: one line per probe, `accept` or
// `reject`) or the donor corpus dump (`cases.json`, each case `[passes, source]`, docs/evidence/phase-3/prior-art/dump-slug-corpus.sh).
//
// Usage: php scripts/evidence-composed-cases.php <tool executable> <probes|mixed|corpus> <input directory> <output .tsv>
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

if ($argc !== 5) {
    fwrite(STDERR, "usage: evidence-composed-cases.php <tool executable> <probes|mixed|corpus> <input directory> <output .tsv>\n");
    exit(2);
}
[, $tool, $kind, $directory, $output] = $argv;

/** @var array<string, array{string, string}> $cases Name to expected verdict and source. */
$cases = [];
if ($kind === 'corpus') {
    $decoded = json_decode((string) file_get_contents($directory . '/cases.json'), true);
    if (!is_array($decoded)) {
        fwrite(STDERR, "cannot read cases.json\n");
        exit(2);
    }
    foreach ($decoded as $name => $case) {
        if (is_array($case) && is_string($case[1] ?? null) && stripos($case[1], 'switch') === false) {
            $cases[(string) $name] = [($case[0] ?? false) === true ? 'accept' : 'reject', $case[1]];
        }
    }
} else {
    foreach (glob($directory . '/*.php') ?: [] as $file) {
        $expect = file($directory . '/' . basename($file, '.php') . '.expect', FILE_IGNORE_NEW_LINES);
        $first = $expect === false ? '' : trim($expect[0] ?? '');
        if ($first !== 'accept' && $first !== 'reject') {
            fwrite(STDERR, 'missing or unusable expectation for ' . basename($file) . "\n");
            exit(2);
        }
        $cases[basename($file, '.php')] = [$first, (string) file_get_contents($file)];
    }
}
ksort($cases, SORT_STRING);

$files = [];
$findings = [];
foreach ($cases as $name => [, $source]) {
    $path = preg_replace('/[^A-Za-z0-9._-]+/', '-', $name) . '.php';
    $outcome = SourceTokenizer::parseContents($path, $source);
    if ($outcome->source === null) {
        $findings[$name][] = 'parse-failure';
        continue;
    }
    $files[$name] = new SourceFile($path, $source);
    foreach (SupplementalChecker::check($outcome->source) as $diagnostic) {
        $findings[$name][] = $diagnostic->outcome->name . ':' . $diagnostic->code;
    }
    [$ledger] = RecordLedger::parse('');
    foreach (SwitchChecker::verify([$outcome->source], $ledger) as $diagnostic) {
        $findings[$name][] = $diagnostic->outcome->name . ':' . $diagnostic->code;
    }
}
$nameOf = [];
foreach ($files as $name => $file) {
    $nameOf[$file->path] = $name;
}
$lanes = new StrategyBLane(new ProcessFixerRunner($tool));
$laneFailure = [];
foreach (FixerLane::cases() as $lane) {
    $result = $lanes->verify($lane, array_values($files));
    foreach ($result->diagnostics as $diagnostic) {
        if ($diagnostic->path === '' || !isset($nameOf[$diagnostic->path])) {
            $laneFailure[] = $lane->value . ':' . $diagnostic->code;
            continue;
        }
        $findings[$nameOf[$diagnostic->path]][] = $lane->value . ':' . $diagnostic->outcome->name . ':' . $diagnostic->code;
    }
}
if ($laneFailure !== []) {
    fwrite(STDERR, 'a lane failed as a whole, so no case can be judged: ' . implode(', ', array_unique($laneFailure)) . "\n");
    exit(2);
}

// The donor corpus is made of short snippets that only exercise the donor's argument-layout check: most lack the blank line after the
// open tag or put a declaration brace on its own line differently, which the other preset rules report. For that corpus the
// column `layout` leaves those two components out and `all` keeps everything; both are written, neither is hidden.
$snippetShape = static fn(string $finding): bool => str_starts_with($finding, 'other_rules:') || str_starts_with($finding, 'class_definition:');
$rows = ["case\texpected\tall\tall_agreement\tlayout\tlayout_agreement\tfindings"];
$tally = [];
foreach ($cases as $name => [$expected]) {
    $found = array_values(array_unique($findings[$name] ?? []));
    sort($found, SORT_STRING);
    $columns = [];
    foreach ([$found, $kind === 'corpus' ? array_values(array_filter($found, static fn(string $f): bool => !$snippetShape($f))) : $found] as $set) {
        $verdict = $set === [] ? 'accept' : (in_array('parse-failure', $set, true) ? 'parse-failure' : 'reject');
        $agreement = $verdict === 'parse-failure' ? 'HOST-LIMIT' : ($verdict === $expected ? 'agree' : 'DIFFERENT');
        $columns[] = [$verdict, $agreement];
    }
    $key = $expected . ' -> all ' . $columns[0][0] . ' [' . $columns[0][1] . '], layout ' . $columns[1][0] . ' [' . $columns[1][1] . ']';
    $tally[$key] = ($tally[$key] ?? 0) + 1;
    $rows[] = implode("\t", [$name, $expected, $columns[0][0], $columns[0][1], $columns[1][0], $columns[1][1], $found === [] ? '-' : implode(',', $found)]);
}
if (file_put_contents($output, implode("\n", $rows) . "\n") === false) {
    fwrite(STDERR, "cannot write $output\n");
    exit(2);
}
ksort($tally);
echo count($cases) . " cases ($kind)\n";
foreach ($tally as $key => $count) {
    echo str_pad((string) $count, 4, ' ', STR_PAD_LEFT) . "  $key\n";
}
if ($kind !== 'corpus') {
    // The Phase 3 specimens carry the expectation that the study recorded for the real tool: any difference or host limit fails.
    $different = array_filter($tally, static fn(string $key): bool => str_contains($key, 'DIFFERENT') || str_contains($key, 'HOST-LIMIT'), ARRAY_FILTER_USE_KEY);
    if ($different !== []) {
        fwrite(STDERR, "FAIL: a specimen does not match its recorded expectation\n");
        exit(1);
    }
}
