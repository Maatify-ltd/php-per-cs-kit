<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Cli;

use Maatify\PerCsKit\CaseFlow\RecordLedger;
use Maatify\PerCsKit\CaseFlow\SwitchChecker;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Report\RequiredChecks;
use Maatify\PerCsKit\Report\VerificationReport;
use Maatify\PerCsKit\Source\SourceFile;
use Maatify\PerCsKit\Source\SourceInventory;
use Maatify\PerCsKit\StrategyB\FixerLane;
use Maatify\PerCsKit\StrategyB\FixerRunner;
use Maatify\PerCsKit\StrategyB\LaneResult;
use Maatify\PerCsKit\StrategyB\StrategyBLane;
use Maatify\PerCsKit\Supplemental\SupplementalChecker;
use Maatify\PerCsKit\Token\ParsedSource;
use Maatify\PerCsKit\Token\SourceTokenizer;

/**
 * The composed PER-CS 3.1 verification: one run over one snapshot of the sources, one verdict.
 *
 * The roots are captured once (exact bytes, bytewise path order). Every required check then judges those same bytes:
 * the real PHP syntax validation, the switch check with its review records, the supplemental checks, and the three
 * isolated tool lanes (`class_definition`, `method_argument_space` and the unmodified preset without the three displaced
 * rules, the base-preset lane). The report lists a check as executed only when it ran to completion over every captured
 * file. A failure that stops a check (an unusable tool, a source that does not parse) is an Error diagnostic and leaves the
 * checks it prevented missing, so the verdict is never Accepted for a partial run, an empty inventory or a lane that did
 * not run. The caller's files are only read.
 *
 * Selection (the decision of this unit): a regular file is PHP source when its name ends in `.php`, compared without
 * regard to case, which is also the only suffix that the base tool's lanes examine. A file with another suffix that is
 * conventionally PHP (see {@see self::PHP_ASSOCIATED_SUFFIXES}) is never dropped silently: it is reported as Unresolved
 * `PHP_SUFFIX_NOT_SELECTED`, so the run cannot be accepted until the owner decides how such files are verified or
 * excluded. A file with neither a selected name nor such a suffix is still reported, as Unresolved
 * `PHP_SOURCE_NOT_SELECTED`, when its first bytes positively identify PHP (a `#!` line naming a PHP interpreter, or a PHP
 * opening tag at the start, or a PHP block in an `html`, `htm` or `xhtml` template, see
 * {@see SourceInventory::isUnselectedPhp()}): a maintained PHP script or mixed template is never a silent omission. A PHP
 * file that is identifiable by neither its name nor its start is not detected by itself (a stated limit); the consumer closes
 * it for the files it knows by declaring them (`--php-source`, DEC-010). A declaration is an exact relative file that is added
 * to the automatic identification, never an exemption: a declared file the lanes do not examine is Unresolved, a selected
 * `.php` file keeps its findings, and a declaration that names no regular file captured by the roots is an Error (unless the
 * inventory already refused that entry) that leaves the scope, and so every check, unestablished. No suffix support is added.
 */
final class ComposedVerification
{
    /** Suffixes, other than `.php`, that name PHP source by convention: found below a root they are reported, not examined. */
    public const array PHP_ASSOCIATED_SUFFIXES = ['phtml', 'inc', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht', 'phps'];

    public function __construct(private readonly FixerRunner $runner, private readonly PhpSyntaxValidator $syntax) {}

    /**
     * Runs every required check over the PHP files below the roots.
     *
     * @param list<string> $roots Relative directories, none inside another and none repeated.
     * @param RecordLedger $ledger Review records of the run.
     * @param list<Diagnostic> $recordDiagnostics Findings about the records themselves.
     * @param list<string> $declared Files the consumer declares as maintained PHP source (DEC-010), relative to the working directory:
     *                               an addition to the automatic identification, never an exemption.
     */
    public function run(array $roots, RecordLedger $ledger, array $recordDiagnostics = [], array $declared = []): CheckRun
    {
        // The root policy of the inventory judges every root as given, before the lexical normalisation below can turn an
        // empty argument into `.` or a wrapper-shaped one into a different local path. Nothing is traversed on a refusal.
        $refused = [];
        foreach ($roots as $root) {
            if (SourceInventory::refusesRoot($root)) {
                $refused[] = new Diagnostic(Outcome::Error, 'ROOT_PATH_REFUSED', '', 0, 'The source root ' . self::quoted($root) . ' is empty, contains a NUL byte or a parent segment, or is a stream-wrapper path.');
            }
        }
        foreach ($declared as $path) {
            if (SourceInventory::refusesRoot($path)) {
                $refused[] = new Diagnostic(Outcome::Error, 'PHP_SOURCE_DECLARATION_REFUSED', '', 0, 'The declared PHP source ' . self::quoted($path) . ' is empty, contains a NUL byte or a parent segment, or is a stream-wrapper path.');
            }
        }
        if ($refused !== []) {
            // The findings about the records were made before this run: a refusal does not drop them.
            return new CheckRun(new VerificationReport([...$recordDiagnostics, ...$refused], []), 0, 0);
        }

        $prefixes = [];
        foreach ($roots as $root) {
            $prefixes[] = self::normalize($root);
        }
        $overlap = self::overlap($prefixes);
        if ($overlap !== null) {
            // Nothing was traversed: no check ran, so none is counted as executed.
            return new CheckRun(new VerificationReport([...$recordDiagnostics, $overlap], []), 0, 0);
        }

        $files = [];
        $ignored = [];
        $unselected = [];
        $diagnostics = $recordDiagnostics;
        foreach ($prefixes as $prefix) {
            $inventory = SourceInventory::collect($prefix === '' ? '.' : $prefix);
            foreach ($inventory->files as $file) {
                $files[] = new SourceFile(self::join($prefix, $file->path), $file->contents);
            }
            foreach ($inventory->ignored as $path) {
                $ignored[] = self::join($prefix, $path);
            }
            foreach ($inventory->unselectedPhp as $path) {
                $unselected[self::join($prefix, $path)] = true;
            }
            foreach ($inventory->diagnostics as $diagnostic) {
                $diagnostics[] = new Diagnostic($diagnostic->outcome, $diagnostic->code, self::join($prefix, $diagnostic->path), $diagnostic->line, $diagnostic->message);
            }
        }
        usort($files, static fn(SourceFile $left, SourceFile $right): int => strcmp($left->path, $right->path));
        sort($ignored, SORT_STRING);
        $declaredScope = $this->declarations($declared, $files, $ignored, $diagnostics);
        // The inventory is executed when every root was traversed to the end; an empty traversal is a completed one, a refused entry is not.
        $executed = $this->traversalCompleted($diagnostics, $recordDiagnostics) ? [RequiredChecks::SOURCE_INVENTORY] : [];
        foreach ($ignored as $path) {
            if (in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::PHP_ASSOCIATED_SUFFIXES, true)) {
                $diagnostics[] = new Diagnostic(Outcome::Unresolved, 'PHP_SUFFIX_NOT_SELECTED', $path, 0, 'The name has a PHP-associated suffix but only `.php` is selected as PHP source, so this file was not examined.');
            } elseif (isset($unselected[$path])) {
                $diagnostics[] = new Diagnostic(Outcome::Unresolved, 'PHP_SOURCE_NOT_SELECTED', $path, 0, 'The file is PHP source (it starts with a PHP `#!` line or an opening tag, or it is a markup template with a PHP block) but its name is not `.php`, so it was not examined.');
            } elseif (isset($declaredScope[$path])) {
                $diagnostics[] = new Diagnostic(Outcome::Unresolved, 'PHP_SOURCE_NOT_SELECTED', $path, 0, 'The file is declared as PHP source (--php-source) but its name is not `.php`, so it was not examined.');
            }
        }
        if ($files === [] || $this->inventoryFailed($diagnostics)) {
            if ($files === [] && $diagnostics === []) {
                $diagnostics[] = new Diagnostic(Outcome::Unresolved, 'EMPTY_INVENTORY', '', 0, 'The roots contain no PHP source file, so nothing was examined.');
            }

            return new CheckRun(new VerificationReport($diagnostics, $executed), 0, count($ignored), count($files));
        }

        $syntax = $this->syntax->validate($files);
        array_push($diagnostics, ...$syntax->diagnostics);
        if ($syntax->completed) {
            $executed[] = RequiredChecks::PHP_SYNTAX_VALIDATION;
        }

        $parsed = [];
        $unparsable = false;
        foreach ($files as $file) {
            $outcome = SourceTokenizer::parse($file);
            if ($outcome->source instanceof ParsedSource) {
                $parsed[] = $outcome->source;
                continue;
            }
            $unparsable = true;
            if ($outcome->diagnostic instanceof Diagnostic) {
                $diagnostics[] = $outcome->diagnostic;
            }
        }
        if ($unparsable) {
            return new CheckRun(new VerificationReport($diagnostics, $executed), count($files), count($ignored), count($files));
        }

        array_push($diagnostics, ...SwitchChecker::verify($parsed, $ledger));
        $executed[] = RequiredChecks::SWITCH_CASE_VERIFICATION;
        array_push($diagnostics, ...SupplementalChecker::verify($parsed));
        $executed[] = RequiredChecks::SUPPLEMENTAL_BASELINE_GAPS;

        $lane = new StrategyBLane($this->runner);
        $results = [];
        foreach ([FixerLane::ClassDefinition, FixerLane::MethodArgumentSpace, FixerLane::OtherRules] as $fixerLane) {
            $results[$fixerLane->value] = $lane->verify($fixerLane, $files);
            array_push($diagnostics, ...$results[$fixerLane->value]->diagnostics);
        }
        $classDefinition = $results[FixerLane::ClassDefinition->value];
        $methodArguments = $results[FixerLane::MethodArgumentSpace->value];
        $basePreset = $results[FixerLane::OtherRules->value];
        if ($classDefinition->completed) {
            $executed[] = RequiredChecks::CLASS_DEFINITION_LANE;
        }
        if ($methodArguments->completed) {
            $executed[] = RequiredChecks::METHOD_ARGUMENT_SPACE_LANE;
        }
        if ($basePreset->completed) {
            $executed[] = RequiredChecks::BASE_PRESET_LANE;
        }
        // The exact token comparison is the instrument of all three lanes: it ran only if every lane did.
        if ($this->allCompleted([$classDefinition, $methodArguments, $basePreset])) {
            $executed[] = RequiredChecks::TOKEN_COMPARISON;
        }

        return new CheckRun(new VerificationReport($diagnostics, $executed), count($files), count($ignored), count($files));
    }

    /**
     * Matches the declared files with the identity of the files the roots actually captured. A declaration names an exact file: it
     * is normalised like a root, so `./views//page.tpl` and `views/page.tpl` are one declaration, and an identical one is idempotent.
     * A selected `.php` file is already examined and needs nothing; a valid regular file that is not selected by name is returned
     * (so that it is reported as not examined, whatever its content); a declaration that names no such file is an Error unless the
     * inventory already refused that very entry.
     *
     * @param list<string> $declared
     * @param list<SourceFile> $files The selected files, with their roots joined.
     * @param list<string> $ignored The valid regular files that are not selected, with their roots joined.
     * @param list<Diagnostic> $diagnostics Appended to.
     *
     * @return array<string, true> The declared files that are valid, regular and not selected by name.
     */
    private function declarations(array $declared, array $files, array $ignored, array &$diagnostics): array
    {
        $selected = [];
        foreach ($files as $file) {
            $selected[$file->path] = true;
        }
        $unselected = array_fill_keys($ignored, true);
        // Only an Error of the traversal about an entry is a refusal of that entry: the summary of an empty root (Unresolved, no
        // entry of its own) and the findings about the review records are not.
        $refused = [];
        foreach ($diagnostics as $diagnostic) {
            if ($diagnostic->outcome === Outcome::Error && $diagnostic->path !== '' && !str_starts_with($diagnostic->code, 'RECORD_')) {
                $refused[$diagnostic->path] = true;
            }
        }
        // The identities stay strings: an array key would turn a canonical integer name such as `123` into an int.
        $names = [];
        foreach ($declared as $path) {
            $names[] = self::normalize($path);
        }
        $names = array_values(array_unique($names, SORT_STRING));
        sort($names, SORT_STRING);
        $scope = [];
        foreach ($names as $name) {
            if ($name !== '' && isset($selected[$name])) {
                continue;
            }
            if ($name !== '' && isset($unselected[$name])) {
                $scope[$name] = true;
            } elseif ($name === '' || !isset($refused[$name])) {
                $diagnostics[] = new Diagnostic(Outcome::Error, 'PHP_SOURCE_DECLARATION_UNMATCHED', $name === '' ? '.' : $name, 0, 'The declared PHP source is not a regular file that the roots captured (it is outside the roots, absent, a directory, or an entry the inventory refused), so the declaration cannot be honoured.');
            }
        }

        return $scope;
    }

    /**
     * The argument as a quoted text for a message. Valid UTF-8 is JSON-encoded as before; an invalid byte is never substituted
     * (the substitution character would make two different arguments one text): the bytes stay as they are for the single
     * escape of the report, which names every invalid byte.
     */
    private static function quoted(string $value): string
    {
        return preg_match('//u', $value) === 1 ? json_encode($value, JSON_THROW_ON_ERROR) : '"' . $value . '"';
    }

    /**
     * @param list<LaneResult> $results
     */
    private function allCompleted(array $results): bool
    {
        foreach ($results as $result) {
            if (!$result->completed) {
                return false;
            }
        }

        return true;
    }

    /**
     * Tells whether every root was traversed to the end: no Error was raised by the traversal (a refused entry or root). The findings
     * of the review records are not the traversal's and the Unresolved findings (an empty root, an unselected PHP file) do not stop it.
     *
     * @param list<Diagnostic> $diagnostics Everything collected so far, record findings included.
     * @param list<Diagnostic> $recordDiagnostics The findings about the review records.
     */
    private function traversalCompleted(array $diagnostics, array $recordDiagnostics): bool
    {
        foreach (array_slice($diagnostics, count($recordDiagnostics)) as $diagnostic) {
            if ($diagnostic->outcome === Outcome::Error) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<Diagnostic> $diagnostics
     */
    private function inventoryFailed(array $diagnostics): bool
    {
        foreach ($diagnostics as $diagnostic) {
            if (!in_array($diagnostic->code, ['PHP_SUFFIX_NOT_SELECTED', 'PHP_SOURCE_NOT_SELECTED'], true) && !str_starts_with($diagnostic->code, 'RECORD_')) {
                return true;
            }
        }

        return false;
    }

    private static function normalize(string $root): string
    {
        $segments = array_filter(explode('/', $root), static fn(string $segment): bool => $segment !== '' && $segment !== '.');

        return implode('/', $segments);
    }

    private static function join(string $prefix, string $path): string
    {
        if ($path === '') {
            return $prefix;
        }

        return $prefix === '' ? $path : $prefix . '/' . $path;
    }

    /**
     * @param list<string> $prefixes
     */
    private static function overlap(array $prefixes): ?Diagnostic
    {
        foreach ($prefixes as $index => $one) {
            foreach ($prefixes as $other => $two) {
                if ($index < $other && ($one === $two || $one === '' || $two === '' || str_starts_with($two, $one . '/') || str_starts_with($one, $two . '/'))) {
                    return new Diagnostic(Outcome::Error, 'ROOT_OVERLAP', '', 0, 'The roots "' . $one . '" and "' . $two . '" overlap, so one file could be examined twice or under two names.');
                }
            }
        }

        return null;
    }
}
