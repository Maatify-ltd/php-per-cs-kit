<?php

declare(strict_types=1);

// P4-02 evidence: runs php-slug's regression corpus (the 169 fall-through comment cases and the switch-related
// structural cases, each with the DONOR's own expected verdict) through the production switch checker, and
// adjudicates every difference against the DEC-006 contract, not against the donor's policy.
// The donor's verdicts are the donor's policy; they are not normative. The corpus is dumped from the donor at its exact
// commit by docs/evidence/phase-3/prior-art/dump-slug-corpus.sh into a scratch directory, and nothing of the donor is
// copied into this repository or used at runtime.
//
// Usage: php scripts/evidence-slug-corpus.php <corpus directory> <comment-cases output .tsv> <structural-cases output .tsv>
require dirname(__DIR__) . '/tests/bootstrap.php';

use Maatify\PerCsKit\CaseFlow\FallThroughWording;
use Maatify\PerCsKit\CaseFlow\RecordLedger;
use Maatify\PerCsKit\CaseFlow\SwitchChecker;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Token\SourceTokenizer;

if ($argc !== 4) {
    fwrite(STDERR, "usage: evidence-slug-corpus.php <corpus directory> <comment-cases .tsv> <structural-cases .tsv>\n");
    exit(2);
}
[, $directory, $commentOutput, $structuralOutput] = $argv;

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
 * @return array{string, string}
 */
function verdict(string $source, string $records): array
{
    $outcome = SourceTokenizer::parseContents('case.php', $source);
    if ($outcome->source === null) {
        return ['parse-failure', ''];
    }
    [$ledger] = RecordLedger::parse($records);
    $found = SwitchChecker::verify([$outcome->source], $ledger);
    $word = 'accept';
    foreach ($found as $diagnostic) {
        if ($diagnostic->outcome === Outcome::Violation) {
            $word = 'violation';
            break;
        }
        $word = 'unresolved';
    }
    $codes = array_map(static fn(Diagnostic $diagnostic): string => $diagnostic->code, $found);
    sort($codes, SORT_STRING);

    return [$word, $codes === [] ? '-' : implode(',', $codes)];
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

    $neighbor = trim(explode("\n", $comment, 2)[1] ?? '');
    $neighbor = (string) preg_replace('/^\/\/\s*/', '', $neighbor);
    $adjudication = match (true) {
        $donorAccepts && $word === 'accept' => 'agree',
        !$donorAccepts && $word !== 'accept' => 'agree',
        $donorAccepts && $word === 'unresolved' => 'non-success-burden',
        $donorAccepts && $word === 'violation' => 'unusual-wording-needs-record',
        $neighbor !== '' && !FallThroughWording::namesBreak($neighbor) && !FallThroughWording::namesCaseOrSwitch($neighbor) => 'contract-unrelated-neighbor',
        default => 'NEEDS-ATTENTION',
    };
    $key = ($donorAccepts ? 'donor-accept' : 'donor-reject') . ' -> ' . $word . ' [' . $adjudication . ']';
    $tally[$key] = ($tally[$key] ?? 0) + 1;
    $lines[] = implode("\t", [(string) $index, $donorAccepts ? 'accept' : 'reject', $word, $adjudication, $codes, rtrim(str_replace(["\n", "\t"], [' | ', ' '], substr($comment, 0, 90)))]);
}
file_put_contents($commentOutput, implode("\n", $lines) . "\n");
ksort($tally);
echo "comment cases: " . count($comments) . "\n";
foreach ($tally as $key => $count) {
    echo str_pad((string) $count, 4, ' ', STR_PAD_LEFT) . "  $key\n";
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
