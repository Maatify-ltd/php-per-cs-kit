<?php

declare(strict_types=1);

// P4-02 evidence: runs php-slug's regression corpus (the 169 fall-through comment cases and the switch-related
// structural cases, each with the DONOR's own expected verdict) through the production switch checker, and
// adjudicates every difference against the DEC-006 contract, not against the donor's policy.
// The donor's verdicts are the donor's policy; they are not normative. The corpus is dumped from the donor at its exact
// commit by docs/evidence/phase-3/prior-art/dump-slug-corpus.sh into a scratch directory, and nothing of the donor is
// copied into this repository or used at runtime.
//
// Usage: php scripts/evidence-slug-corpus.php <corpus directory> <comment-cases output .tsv> <structural-cases output .tsv> <human adjudication .tsv>
require dirname(__DIR__) . '/tests/bootstrap.php';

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
$human = humanAdjudication($adjudicationFile);

/**
 * Reads a JSON file into an array or stops with an error.
 *
 * @return array<mixed>
 */
function readJson(string $path): array
{
    $contents = file_get_contents($path);
    $decoded = $contents === false ? null : json_decode($contents, true);
    if (!is_array($decoded)) {
        fwrite(STDERR, "cannot read $path\n");
        exit(2);
    }

    return $decoded;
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
 * Each row is a person's judgement against DEC-006, with its basis. It is deliberately not computed from the checker's own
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
    $classes = [];
    foreach (array_slice($lines, 1) as $line) {
        $fields = explode("\t", $line);
        if (count($fields) !== 3 || !in_array($fields[1], ['UNRELATED', 'CONTRADICTORY', 'AMBIGUOUS'], true)) {
            fwrite(STDERR, "malformed adjudication row: $line\n");
            exit(2);
        }
        $classes[(int) $fields[0]] = $fields[1];
    }

    return $classes;
}

$comments = readJson($directory . '/comment-cases.json');
$lines = ["index\tdonor_expected\tkit_verdict\tadjudication\tcodes\tcomment_first_line"];
$tally = [];
foreach ($comments as $index => $case) {
    if (!is_array($case) || !is_string($case[0] ?? null)) {
        fwrite(STDERR, "unexpected comment case shape at $index\n");
        exit(2);
    }
    $comment = $case[0];
    $label = is_string($case[1] ?? null) ? $case[1] : null;
    $line = is_int($case[2] ?? null) ? $case[2] : 3;
    $donorAccepts = ($case[3] ?? false) === true;
    $statement = is_string($case[4] ?? null) ? $case[4] : "echo 'one';";
    $source = "<?php\nswitch (\$value) {\n    case 1:\n        $statement\n        // $comment\n    case 2:\n        break;\n}\n";
    $records = $label === null ? '' : "case.php\t$line\t$label\t$comment\n";
    [$word, $codes] = verdict($source, $records);

    $accepted = $word === 'accept';
    $adjudication = match (true) {
        $donorAccepts && $word === 'accept' => 'agree',
        !$donorAccepts && !$accepted => 'agree',
        $donorAccepts && $word === 'unresolved' => 'non-success-burden',
        $donorAccepts && $word === 'violation' => 'unusual-wording-needs-record',
        $donorAccepts => 'NEEDS-ATTENTION',
        !isset($human[$index]) => 'NEEDS-ATTENTION',
        $human[$index] === 'UNRELATED' => 'accepted-human-unrelated',
        default => 'KNOWN-UNSOLVED-' . $human[$index],
    };
    unset($human[$index]);
    $key = ($donorAccepts ? 'donor-accept' : 'donor-reject') . ' -> ' . $word . ' [' . $adjudication . ']';
    $tally[$key] = ($tally[$key] ?? 0) + 1;
    $lines[] = implode("\t", [(string) $index, $donorAccepts ? 'accept' : 'reject', $word, $adjudication, $codes, rtrim(str_replace(["\n", "\t"], [' | ', ' '], substr($comment, 0, 90)))]);
}
file_put_contents($commentOutput, implode("\n", $lines) . "\n");
$stale = array_keys($human);
ksort($tally);
echo "comment cases: " . count($comments) . "\n";
$attention = 0;
foreach ($tally as $key => $count) {
    echo str_pad((string) $count, 4, ' ', STR_PAD_LEFT) . "  $key\n";
    if (str_contains($key, 'NEEDS-ATTENTION')) {
        $attention += $count;
    }
}
if ($stale !== []) {
    fwrite(STDERR, 'adjudication rows for cases that are not accepted donor-rejects: ' . implode(',', $stale) . "\n");
    $attention += count($stale);
}

$structural = readJson($directory . '/cases.json');
$lines = ["case\tdonor_expected\tkit_verdict\tcodes"];
$count = 0;
foreach ($structural as $name => $case) {
    if (!is_array($case) || !is_string($case[1] ?? null) || stripos($case[1], 'switch') === false) {
        continue;
    }
    [$word, $codes] = verdict($case[1], '');
    $lines[] = implode("\t", [(string) $name, ($case[0] ?? false) === true ? 'accept' : 'reject', $word, $codes]);
    $count++;
}
file_put_contents($structuralOutput, implode("\n", $lines) . "\n");
echo "structural switch cases: $count\n";
exit($attention === 0 ? 0 : 1);
