<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Source\SourceFile;
use Maatify\PerCsKit\Token\ComparisonStatus;
use Maatify\PerCsKit\Token\ParsedSource;
use Maatify\PerCsKit\Token\SourceTokenizer;
use Maatify\PerCsKit\Token\TokenComparison;

/**
 * Strategy B (DEC-008): runs one rule, or the rest of the preset, on a disposable copy of the unchanged source and
 * accounts for every change the tool made.
 *
 * A lane is complete when the tool ran and every changed file could be judged; a violation is a completed negative judgement, while an
 * error for a file (for example a rewrite that cannot be parsed, so no token comparison exists) leaves the lane incomplete.
 *
 * Accounting, per file: the rewritten bytes are tokenized; the non-whitespace tokens must equal the original's (kind
 * and exact bytes); every whitespace gap that differs is one edit, and each edit must be attributed to exactly one
 * permitted pattern of the lane by its structural context. The method_argument_space lane has one permitted pattern (the parameter-attribute blank line). The class_definition lane has
 * the anonymous-class attribute join of DEC-008 and the empty class body brace, which the Owner approved in concept and
 * which is recorded as the PROPOSED DEC-009 (DEC-008 stays ACTIVE and enumerates only the first until DEC-009 is activated by the authorized merge). The internal
 * base component permits none: any change is a violation. A change that is not a whitespace gap, an edit with no
 * pattern, a pattern that cannot read a balanced structure, an unparsable rewrite, or any tool, tree or coverage
 * problem is never an accept. The original bytes are never written: the runner receives bytes only.
 */
final class StrategyBLane
{
    public function __construct(private readonly FixerRunner $runner) {}

    /**
     * Runs one lane over captured sources.
     *
     * @param list<SourceFile> $files The captured sources, in the inventory's deterministic order.
     */
    public function verify(FixerLane $lane, array $files): LaneResult
    {
        if ($files === []) {
            return new LaneResult($lane, [new Diagnostic(Outcome::Unresolved, 'STRATEGY_B_NO_SOURCE', '', 0, 'No source file was given to the ' . $lane->value . ' lane; nothing was verified.')], 0, 0, 0, false);
        }
        $parsed = [];
        $errors = [];
        foreach ($files as $file) {
            $outcome = SourceTokenizer::parse($file);
            if ($outcome->source === null) {
                $errors[] = $outcome->diagnostic ?? new Diagnostic(Outcome::Error, 'STRATEGY_B_PARSE_FAILURE', $file->path, 0, 'The source cannot be parsed.');
                continue;
            }
            $parsed[$file->path] = $outcome->source;
        }
        if ($errors !== []) {
            return new LaneResult($lane, $errors, count($files), 0, 0, false);
        }
        $run = $this->runner->run($lane, $files);
        if ($run->failure !== null) {
            return new LaneResult($lane, [$run->failure], count($files), 0, 0, false);
        }
        $expected = array_map(static fn(SourceFile $file): string => $file->path, $files);
        $actual = array_keys($run->files);
        sort($expected, SORT_STRING);
        sort($actual, SORT_STRING);
        if ($expected !== $actual) {
            return new LaneResult($lane, [new Diagnostic(Outcome::Error, 'STRATEGY_B_TREE_CHANGED', '', 0, 'The tool result does not hold exactly the given files.')], count($files), 0, 0, false);
        }

        $diagnostics = [];
        $changed = 0;
        $accepted = 0;
        $completed = true;
        foreach ($files as $file) {
            $rewritten = $run->files[$file->path];
            if ($rewritten === $file->contents) {
                continue;
            }
            $changed++;
            [$found, $count] = $this->accountFile($lane, $parsed[$file->path], $rewritten);
            array_push($diagnostics, ...$found);
            $accepted += $count;
            foreach ($found as $finding) {
                // A violation is a completed negative judgement; an error means the edits of this file could not be judged.
                $completed = $completed && $finding->outcome !== Outcome::Error;
            }
        }

        return new LaneResult($lane, $diagnostics, count($files), $changed, $accepted, $completed);
    }

    /**
     * Accounts for every change in one rewritten file.
     *
     * @return array{list<Diagnostic>, int} The diagnostics and the number of edits attributed to a permitted pattern.
     */
    private function accountFile(FixerLane $lane, ParsedSource $original, string $rewritten): array
    {
        $path = $original->path;
        $after = SourceTokenizer::parseContents($path, $rewritten)->source;
        if ($after === null) {
            return [[new Diagnostic(Outcome::Error, 'STRATEGY_B_REWRITE_UNPARSABLE', $path, 0, 'The ' . $lane->value . ' rewrite cannot be parsed, so no edit of it can be attributed.')], 0];
        }
        $comparison = TokenComparison::compareParsed($original, $after);
        if ($comparison->status !== ComparisonStatus::Equal) {
            $line = $original->significantTokens()[$comparison->significantIndex]->line ?? 0;

            return [[new Diagnostic(Outcome::Violation, 'STRATEGY_B_TOKEN_DIFFERENCE', $path, $line, sprintf('The %s rewrite changes more than whitespace: %s became %s.', $lane->value, $comparison->before, $comparison->after))], 0];
        }
        $beforeStructure = new SourceStructure($original);
        $edits = EditExtractor::extract($beforeStructure, new SourceStructure($after));
        if ($edits === null || $edits === []) {
            return [[new Diagnostic(Outcome::Error, 'STRATEGY_B_UNACCOUNTED_CHANGE', $path, 0, 'The bytes changed but no whitespace edit accounts for the change.')], 0];
        }
        if ($lane === FixerLane::OtherRules) {
            return [[new Diagnostic(Outcome::Violation, 'STRATEGY_B_BASE_RULE_DIFFERENCE', $path, $edits[0]->line, 'The preset without the displaced rules would change this file (' . count($edits) . ' whitespace edits); it must make no change.')], 0];
        }
        if (!$beforeStructure->isBalanced()) {
            return [[new Diagnostic(Outcome::Error, 'STRATEGY_B_STRUCTURE_UNREADABLE', $path, $edits[0]->line, 'The groups of the original are not balanced, so no edit can be attributed to a structural context.')], 0];
        }
        $patterns = $lane === FixerLane::ClassDefinition ? [new AnonymousClassAttributeJoin(), new EmptyClassBodyBrace()] : [new ParameterAttributeBlankLine()];
        $afterStructure = new SourceStructure($after);
        $claimed = [];
        $names = [];
        foreach ($patterns as $pattern) {
            $names[] = $pattern->name();
            foreach ($pattern->claim($beforeStructure, $afterStructure, $edits) as $position) {
                $claimed[$position] = true;
            }
        }
        $diagnostics = [];
        foreach ($edits as $position => $edit) {
            if (isset($claimed[$position])) {
                continue;
            }
            $diagnostics[] = new Diagnostic(Outcome::Violation, 'STRATEGY_B_UNCLASSIFIED_EDIT', $path, $edit->line, sprintf('The %s rule changes whitespace here, which is not part of a complete %s: %s became %s.', $lane->value, implode(' or ', $names), json_encode($edit->before), json_encode($edit->after)));
        }
        $accepted = count($claimed);

        return [$diagnostics, $accepted];
    }
}
