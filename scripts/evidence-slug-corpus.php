<?php

declare(strict_types=1);

// P4-02 evidence: runs php-slug's regression corpus (the 169 fall-through comment cases and the switch-related
// structural cases, each with the DONOR's own expected verdict) through the production switch checker, and
// adjudicates every difference against the DEC-008 contract (DEC-006 carried forward), not against the donor's policy.
// The donor's verdicts are the donor's policy; they are not normative. The corpus is dumped from the donor at its exact
// commit by docs/evidence/phase-3/prior-art/dump-slug-corpus.sh into a scratch directory, and nothing of the donor is
// copied into this repository or used at runtime.
//
// Result files: both paths are judged first against every input and against each other (resolved path and inode, so an alias or a
// hard link of one file counts as the same file) and an unsafe path is refused untouched (exit 2, nothing removed). From safe paths
// on, the reports of an earlier attempt are removed before anything else is read, so after a successful removal a refusal (exit 2) never leaves them behind (a report that cannot be removed for lack of permission refuses the run and stays on disk unchanged, as evidence of nothing);
// both reports are written together through temporary files created exclusively. Exit 1: complete reports, with a structural case
// that ended in an operational failure.
//
// Usage: php scripts/evidence-slug-corpus.php <corpus directory> <comment-cases output .tsv> <structural-cases output .tsv> <human adjudication .tsv>
require dirname(__DIR__) . '/tests/bootstrap.php';
require __DIR__ . '/evidence-output.php';
require __DIR__ . '/evidence-input.php';

use Maatify\PerCsKit\CaseFlow\RecordLedger;
use Maatify\PerCsKit\CaseFlow\SwitchChecker;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Token\SourceTokenizer;

if ($argc !== 5) {
    fwrite(STDERR, "usage: evidence-slug-corpus.php <corpus directory> <comment-cases .tsv> <structural-cases .tsv> <human adjudication .tsv>\n");
    exit(2);
}
[, $directory, $commentOutput, $structuralOutput, $adjudicationFile] = $argv;
// Both reports belong to this attempt. Both paths are judged first, changing nothing, against every input and against each other
// (by resolved path and by inode, so aliases of one file count as one); only then is a previous pair removed.
$inputs = array_merge(glob($directory . '/*') ?: [], [$adjudicationFile]);
foreach ([checkEvidenceOutput($commentOutput, [...$inputs, $structuralOutput]), checkEvidenceOutput($structuralOutput, [...$inputs, $commentOutput])] as $refused) {
    if ($refused !== null) {
        fwrite(STDERR, "FAIL: $refused\n");
        exit(2);
    }
}
foreach ([removePreviousEvidence($commentOutput), removePreviousEvidence($structuralOutput)] as $refused) {
    if ($refused !== null) {
        fwrite(STDERR, "FAIL: $refused\n");
        exit(2);
    }
}
$human = humanAdjudication($adjudicationFile);

/**
 * Stops the run: an input does not have the shape of the donor's dump, so the evidence cannot be trusted.
 */
function refuseInput(string $message): never
{
    fwrite(STDERR, "FAIL: $message\n");
    exit(2);
}

/**
 * Reads a JSON file or stops with an error. Objects stay objects (no associative decoding), so that a list where an object is
 * required, and the reverse, are told apart.
 *
 * @return array{mixed, string} The decoded value and the text as written.
 */
function readJson(string $path): array
{
    $contents = @file_get_contents($path);
    if ($contents === false) {
        refuseInput("cannot read $path");
    }
    $decoded = json_decode($contents);
    if (json_last_error() !== JSON_ERROR_NONE) {
        refuseInput("$path is not valid JSON");
    }

    return [$decoded, $contents];
}

/**
 * Reads the donor's comment cases: a JSON list, each case `[comment string, label string or null, line integer, donor accepts
 * boolean]` with an optional fifth member, the statement string (the shape of `dump-slug-corpus.sh`). Anything else is refused,
 * never skipped and never given a default.
 *
 * @return list<array{string, string|null, int, bool, string|null}>
 */
function readCommentCases(string $path): array
{
    [$decoded] = readJson($path);
    if (!is_array($decoded) || !array_is_list($decoded)) {
        refuseInput("$path is not a JSON list of comment cases");
    }
    $cases = [];
    foreach ($decoded as $index => $case) {
        if (!is_array($case) || !array_is_list($case) || count($case) < 4 || count($case) > 5
            || !is_string($case[0]) || !(is_string($case[1]) || $case[1] === null) || !is_int($case[2]) || !is_bool($case[3])
            || (count($case) === 5 && !is_string($case[4]))) {
            refuseInput("comment case $index in $path is not [comment string, label string or null, line integer, donor boolean, optional statement string]");
        }
        if (is_string($case[1]) && preg_match('/[\x00-\x1f\x7f]/', $case[1]) === 1) {
            refuseInput("comment case $index in $path has a label with a control character, so it cannot be a record field");
        }
        $cases[] = [$case[0], $case[1], $case[2], $case[3], $case[4] ?? null];
    }

    return $cases;
}

/**
 * Reads the donor's structural cases: a JSON object keyed by case name, each case exactly `[donor passes boolean, source
 * string]`. A key given twice, an empty name or one with a control character, and any other shape are refused.
 *
 * @return array<string, array{bool, string}>
 */
function readStructuralCases(string $path): array
{
    [$decoded, $text] = readJson($path);
    $written = topLevelKeys($text);
    if (!$decoded instanceof stdClass || $written === null) {
        refuseInput("$path is not a JSON object keyed by case name");
    }
    if (count($written) !== count(array_unique($written))) {
        refuseInput("$path gives a key more than once, so one of the cases would be silently dropped");
    }
    $cases = [];
    foreach ($decoded as $key => $case) {
        $name = (string) $key;
        if (isUnsafeName($name)) {
            refuseInput('a structural case name is empty or holds a control character, so it cannot be a row identity: ' . json_encode($name, JSON_INVALID_UTF8_SUBSTITUTE));
        }
        if (!is_array($case) || count($case) !== 2 || !is_bool($case[0]) || !is_string($case[1])) {
            refuseInput("structural case $name in $path is not exactly [donor boolean, source string]");
        }
        $cases[$name] = [$case[0], $case[1]];
    }

    return $cases;
}

/**
 * Runs the checker on one source and returns the verdict word and the diagnostic codes.
 *
 * The word is the canonical worst outcome of everything found: the record file's own errors and the checker's
 * diagnostics, ranked by {@see Outcome::rank()} as the verification report ranks them. An Error is never flattened into
 * an Unresolved, and a malformed record is never dropped.
 *
 * @return array{string, string}
 */
function verdict(string $source, string $records): array
{
    $outcome = SourceTokenizer::parseContents('case.php', $source);
    if ($outcome->source === null) {
        return ['parse-failure', ''];
    }
    [$ledger, $recordErrors] = RecordLedger::parse($records);
    $found = [...$recordErrors, ...SwitchChecker::verify([$outcome->source], $ledger)];
    $worst = null;
    foreach ($found as $diagnostic) {
        if ($worst === null || $diagnostic->outcome->rank() > $worst->rank()) {
            $worst = $diagnostic->outcome;
        }
    }
    $word = $worst === null ? 'accept' : strtolower($worst->name);
    $codes = array_map(static fn(Diagnostic $diagnostic): string => $diagnostic->code, $found);
    sort($codes, SORT_STRING);

    return [$word, $codes === [] ? '-' : implode(',', $codes)];
}

/**
 * Reads the committed human adjudication of the donor-rejected cases that the checker accepts.
 *
 * Each row is a person's judgement against DEC-008, with its basis. It is deliberately not computed from the checker's own
 * predicates, because a checker cannot be its own witness.
 *
 * @return array<int, string> Case index to UNRELATED, CONTRADICTORY or AMBIGUOUS.
 */
function humanAdjudication(string $path): array
{
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        fwrite(STDERR, "cannot read $path\n");
        exit(2);
    }
    if (($lines[0] ?? null) !== "index\thuman_class\tbasis") {
        fwrite(STDERR, "adjudication header must be exactly: index<TAB>human_class<TAB>basis\n");
        exit(2);
    }
    $classes = [];
    foreach (array_slice($lines, 1) as $line) {
        $fields = explode("\t", $line);
        if (
            count($fields) !== 3
            || preg_match('/^(?:0|[1-9][0-9]{0,8})$/', $fields[0]) !== 1
            || !in_array($fields[1], ['UNRELATED', 'CONTRADICTORY', 'AMBIGUOUS'], true)
            || trim($fields[2]) === ''
        ) {
            fwrite(STDERR, "malformed adjudication row: $line\n");
            exit(2);
        }
        $index = (int) $fields[0];
        if (isset($classes[$index])) {
            fwrite(STDERR, "duplicate adjudication row for case {$fields[0]}\n");
            exit(2);
        }
        $classes[$index] = $fields[1];
    }

    return $classes;
}

$comments = readCommentCases($directory . '/comment-cases.json');
$lines = ["index\tdonor_expected\tmechanical_verdict\trelation\thuman_semantic\tcodes\tcomment_first_line"];
$tally = [];
$consumed = [];
foreach ($comments as $index => [$comment, $label, $labelLine, $donorAccepts, $given]) {
    $line = $labelLine;
    $statement = $given ?? "echo 'one';";
    $source = "<?php\nswitch (\$value) {\n    case 1:\n        $statement\n        // $comment\n    case 2:\n        break;\n}\n";
    $records = $label === null ? '' : "case.php\t$line\t$label\t$comment\n";
    [$word, $codes] = verdict($source, $records);

    // The mechanical verdict and the semantic judgement are different things and stay in different columns. The relation
    // to the donor is computed only from a completed run: an operational error or a parse failure is never agreement.
    $semantic = '-';
    if ($word === 'error' || $word === 'parse-failure') {
        $relation = 'OPERATIONAL-ERROR';
    } else {
        $relation = match (true) {
            $donorAccepts && $word === 'accept' => 'agree',
            !$donorAccepts && $word !== 'accept' => 'agree',
            $donorAccepts && $word === 'unresolved' => 'non-success-burden',
            $donorAccepts && $word === 'violation' => 'unusual-wording-needs-record',
            default => 'mechanically-accepted-donor-reject',
        };
        if ($relation === 'mechanically-accepted-donor-reject') {
            if (!isset($human[$index])) {
                $relation = 'NEEDS-ATTENTION';
            } else {
                $semantic = $human[$index];
                $consumed[$index] = true;
                $relation = $semantic === 'UNRELATED' ? 'mechanically-accepted-human-unrelated' : 'mechanically-accepted-DISPUTED';
            }
        }
    }
    $key = ($donorAccepts ? 'donor-accept' : 'donor-reject') . ' -> ' . $word . ' [' . $relation . ($semantic === '-' ? '' : ', human ' . $semantic) . ']';
    $tally[$key] = ($tally[$key] ?? 0) + 1;
    $lines[] = implode("\t", [(string) $index, $donorAccepts ? 'accept' : 'reject', $word, $relation, $semantic, $codes, rtrim(str_replace(["\n", "\t"], [' | ', ' '], substr($comment, 0, 90)))]);
}
// Written with the structural report, once both are complete: a refusal in between leaves neither.
$commentReport = implode("\n", $lines) . "\n";
$stale = array_keys(array_diff_key($human, $consumed));
ksort($tally);
echo "comment cases: " . count($comments) . "\n";
$attention = 0;
foreach ($tally as $key => $count) {
    echo str_pad((string) $count, 4, ' ', STR_PAD_LEFT) . "  $key\n";
    if (str_contains($key, 'NEEDS-ATTENTION') || str_contains($key, 'OPERATIONAL-ERROR')) {
        $attention += $count;
    }
}
if ($stale !== []) {
    fwrite(STDERR, 'adjudication rows that do not match an accepted donor-rejected case (stale or out of range): ' . implode(',', $stale) . "\n");
    $attention += count($stale);
}

$structural = readStructuralCases($directory . '/cases.json');
$lines = ["case\tdonor_expected\tkit_verdict\tcodes"];
$count = 0;
$operational = 0;
$notSwitch = 0;
foreach ($structural as $name => [$donorPasses, $source]) {
    if (stripos($source, 'switch') === false) {
        // A well-formed case of another construct: not a switch case, and counted so that the skip is visible.
        $notSwitch++;
        continue;
    }
    [$word, $codes] = verdict($source, '');
    if ($word === 'error' || $word === 'parse-failure') {
        // An operational failure (an unreadable or unparsable source, a tool error) is not a verdict of the checker: it is
        // counted on its own and fails the run, never folded into a violation count or an agreement.
        $operational++;
    }
    $lines[] = implode("\t", [$name, $donorPasses ? 'accept' : 'reject', $word, $codes]);
    $count++;
}
if (($failure = writeEvidenceOutput($commentOutput, $commentReport)) !== null || ($failure = writeEvidenceOutput($structuralOutput, implode("\n", $lines) . "\n")) !== null) {
    @unlink($commentOutput);
    @unlink($structuralOutput);
    fwrite(STDERR, "FAIL: $failure\n");
    exit(2);
}
echo "structural switch cases: $count\nstructural cases of other constructs, not examined: $notSwitch\n";
echo "structural operational failures: $operational\n";
if ($operational > 0) {
    fwrite(STDERR, "$operational structural case(s) ended in an operational failure (error or parse failure) and are not verdicts\n");
    $attention += $operational;
}
exit($attention === 0 ? 0 : 1);
