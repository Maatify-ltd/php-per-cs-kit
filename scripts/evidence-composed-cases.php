<?php

declare(strict_types=1);

// P4-03 evidence: runs a directory of PHP cases through every implemented check except the switch comment records (the three
// strategy B components over the real tool, the supplemental checks and the switch checker) and writes one row per case. It
// is evidence, not a command: the composed public command is a later unit.
// Case sources are either the Phase 3 specimen files (`<name>.php` with `<name>.expect`: `accept` or `reject` on its first line)
// or the donor corpus dump (`cases.json`, each case `[passes, source]`, docs/evidence/phase-3/prior-art/dump-slug-corpus.sh).
//
// The kit column is the WORST actual outcome of the case (accept, violation, unresolved, error), never folded: only a
// Violation can agree with an expected reject, so an Error (an operational failure) or an Unresolved result is never a proof of
// the intended style violation. Every component keeps its own outcome column.
//
// Exit status (the contract):
//   2  the run cannot be trusted, and NO result file remains: an input that is missing, unreadable, malformed (a name with a
//      control character, a duplicated JSON key, a root that is not an object, a case that is not exactly `[boolean, string]`),
//      duplicated after name normalisation or not the expected number of cases; a wrong mode or count; a whole-lane failure; an
//      unwritable result path. A previous result file of the same path is removed once the path is judged safe, before anything
//      else is validated, so none of those refusals leaves the report of an earlier attempt behind.
//      The exception is a result path that is refused as UNSAFE (empty, a symbolic link, a directory, a special file, a missing
//      directory, or the same file as an input, by resolved path or by inode): it is reported and left completely untouched,
//      because it is not a result file of this tool. A wrong number of arguments touches nothing either.
//   1  the report is complete and written, and it must not be read as a success: probes and mixed modes (each specimen carries the
//      recorded expectation) fail on any row that is not an agreement; the corpus mode fails when a row ended in an OPERATIONAL
//      failure (an Error or a component that never ran: such a row is not a verdict of any kind).
//   0  the report is complete. In the corpus mode this still includes comparative differences and Unresolved rows: a difference
//      from the donor's verdict is evidence for the comparison, not an operational failure, and is counted, never hidden.
//
// Usage: php scripts/evidence-composed-cases.php <tool executable> <probes|mixed|corpus> <input directory> <output .tsv> <expected case count>
require dirname(__DIR__) . '/tests/bootstrap.php';
require __DIR__ . '/evidence-output.php';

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

if ($argc !== 6) {
    fwrite(STDERR, "usage: evidence-composed-cases.php <tool executable> <probes|mixed|corpus> <input directory> <output .tsv> <expected case count>\n");
    exit(2);
}
[, $tool, $kind, $directory, $output] = $argv;
// The result path is judged BEFORE anything else is validated and before anything is removed: an unsafe path (a link, a directory,
// an input, the same file as an input) is refused untouched, and from a safe path on every refusal below, a wrong mode or count
// included, removes the report of an earlier attempt so that it cannot pass for the result of this one.
$inputs = array_merge(glob($directory . '/*.php') ?: [], glob($directory . '/*.expect') ?: [], [$directory . '/cases.json']);
$refusedPath = prepareEvidenceOutput($output, $inputs);
if ($refusedPath !== null) {
    fwrite(STDERR, "FAIL: $refusedPath\n");
    exit(2);
}
if (!in_array($kind, ['probes', 'mixed', 'corpus'], true) || preg_match('/\A[1-9][0-9]*\z/', $argv[5]) !== 1) {
    fwrite(STDERR, "usage: evidence-composed-cases.php <tool executable> <probes|mixed|corpus> <input directory> <output .tsv> <expected case count>\n");
    exit(2);
}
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

/**
 * Returns the keys of the top-level object of a JSON text exactly as written, in order, so that a key given twice is seen: the
 * decoder keeps only the last one, and counting the decoded cases cannot reveal it. Returns null when the text is not an object
 * whose keys can be read.
 *
 * @return list<string>|null
 */
function topLevelKeys(string $json): ?array
{
    $keys = [];
    $depth = 0;
    $expectKey = false;
    $length = strlen($json);
    for ($i = 0; $i < $length; $i++) {
        $char = $json[$i];
        if ($char === '"') {
            $end = $i + 1;
            while ($end < $length && $json[$end] !== '"') {
                $end += $json[$end] === '\\' ? 2 : 1;
            }
            if ($end >= $length) {
                return null;
            }
            if ($depth === 1 && $expectKey) {
                $key = json_decode(substr($json, $i, $end - $i + 1));
                if (!is_string($key)) {
                    return null;
                }
                $keys[] = $key;
                $expectKey = false;
            }
            $i = $end;
        } elseif ($char === '{' || $char === '[') {
            $depth++;
            $expectKey = $depth === 1 && $char === '{';
        } elseif ($char === '}' || $char === ']') {
            $depth--;
        } elseif ($char === ',' && $depth === 1) {
            $expectKey = true;
        }
    }

    return $depth === 0 ? $keys : null;
}

/**
 * Stops the run when a case name cannot be written safely to a row of the result file.
 */
function requireSafeName(string $name): void
{
    if ($name === '' || preg_match('/[\x00-\x1f\x7f]/', $name) === 1) {
        refuse('a case name is empty or holds a control character (tab, line break or NUL), so it cannot be a row identity: ' . json_encode($name, JSON_INVALID_UTF8_SUBSTITUTE));
    }
}

// Cases are keyed by `c:` plus the name: a name made of digits (123.php, "123") would otherwise become an integer array key and
// reach the string functions as an integer. The name itself is carried in the entry.
/** @var array<string, array{string, string, string}> $cases Key to expected verdict, source and name. */
$cases = [];
if ($kind === 'corpus') {
    $json = readCase($directory . '/cases.json');
    // Objects stay objects (no associative decoding), so that a root that is a list, a case that is an object and a case with
    // more or fewer than two members are told apart from the shape the contract names: an OBJECT keyed by the original case
    // names, each case exactly the two-member list [boolean expectation, source string].
    $decoded = json_decode($json);
    $written = topLevelKeys($json);
    if (!$decoded instanceof stdClass || $written === null) {
        refuse('cases.json is not a JSON object keyed by case name (a list, a scalar or malformed text is refused)');
    }
    if (count($written) !== count(array_unique($written))) {
        $duplicated = array_keys(array_filter(array_count_values($written), static fn(int $n): bool => $n > 1));
        refuse('cases.json gives a key more than once, so one of the cases would be silently dropped: ' . implode(', ', $duplicated));
    }
    foreach ($decoded as $key => $case) {
        $name = (string) $key;
        requireSafeName($name);
        if (!is_array($case) || count($case) !== 2 || !is_bool($case[0]) || !is_string($case[1])) {
            refuse('unexpected case shape (exactly [boolean expectation, source string] is required): ' . $name);
        }
        if (stripos($case[1], 'switch') === false) {
            $cases['c:' . $name] = [$case[0] ? 'accept' : 'reject', $case[1], $name];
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
        $name = basename($file, '.php');
        requireSafeName($name);
        $lines = explode("\n", readCase(substr($file, 0, -4) . '.expect'));
        $first = trim($lines[0]);
        if ($first !== 'accept' && $first !== 'reject') {
            refuse('unusable expectation for ' . basename($file));
        }
        $cases['c:' . $name] = [$first, readCase($file), $name];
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
foreach ($cases as $name => [, $source, $display]) {
    $path = preg_replace('/[^A-Za-z0-9._-]+/', '-', $display) . '.php';
    if (isset($nameOf[$path])) {
        refuse("two cases share the path $path after name normalisation: " . $cases[$nameOf[$path]][2] . ' and ' . $display);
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
    'STRATEGY_B_REWRITE_UNPARSABLE',
    'STRATEGY_B_UNACCOUNTED_CHANGE',
    'STRATEGY_B_STRUCTURE_UNREADABLE',
    'STRATEGY_B_TOKEN_DIFFERENCE',
    'STRATEGY_B_BASE_RULE_DIFFERENCE',
    'STRATEGY_B_UNCLASSIFIED_EDIT',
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
$operational = 0;
foreach ($cases as $name => [$expected, , $display]) {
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
    if ($all === Outcome::Error) {
        $operational++;
    }
    $layout = $kind === 'corpus'
        ? $worstOf(array_diff_key($perComponent, ['other_rules' => 1, 'class_definition' => 1]))
        : $all;
    $key = $expected . ' -> all ' . strtolower($all->name) . ' [' . $verdictOf($all, $expected) . '], layout ' . strtolower($layout->name) . ' [' . $verdictOf($layout, $expected) . ']';
    $tally[$key] = ($tally[$key] ?? 0) + 1;
    $rows[] = implode("\t", [
        $display,
        $expected,
        strtolower($all->name),
        $verdictOf($all, $expected),
        strtolower($layout->name),
        $verdictOf($layout, $expected),
        ...array_values($shown),
        ($codes[$name] ?? []) === [] ? '-' : implode(',', $codes[$name]),
    ]);
}
$failure = writeEvidenceOutput($output, implode("\n", $rows) . "\n");
if ($failure !== null) {
    refuse($failure);
}
ksort($tally);
echo count($cases) . " cases ($kind)\n";
foreach ($tally as $key => $count) {
    echo str_pad((string) $count, 4, ' ', STR_PAD_LEFT) . "  $key\n";
}
echo "rows that ended in an operational failure (error or not-run, not a verdict of any kind): $operational\n";
if ($kind === 'corpus' && $operational > 0) {
    fwrite(STDERR, "FAIL: $operational corpus row(s) ended in an operational failure and are not verdicts; comparative differences alone do not fail the run\n");
    exit(1);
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
