<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\CaseFlow\RecordLedger;
use Maatify\PerCsKit\Cli\CheckRun;
use Maatify\PerCsKit\Cli\ComposedVerification;
use Maatify\PerCsKit\Cli\PhpSyntaxValidator;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Report\RequiredChecks;
use Maatify\PerCsKit\Source\SourceFile;
use Maatify\PerCsKit\StrategyB\FixerLane;
use Maatify\PerCsKit\StrategyB\FixerRunResult;
use Maatify\PerCsKit\Tests\Fake\FakeFixerRunner;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * The composed run: one snapshot, every required check, one verdict that is never better than its weakest part.
 */
final class ComposedVerificationTest extends TestCase
{
    private const string GOOD = "<?php\n\ndeclare(strict_types=1);\n\n\$value = 1;\n";

    /**
     * Writes the files into a scratch tree, runs from inside it (the roots are relative to the working directory) and
     * returns the run together with the tree's fingerprint before and after.
     *
     * @param array<string, string> $tree
     * @param list<string> $roots
     * @param \Closure(FixerLane, list<SourceFile>): FixerRunResult|null $tool
     * @param list<Diagnostic> $recordDiagnostics
     * @param PhpSyntaxValidator|null $syntax The validation; the real one when null.
     * @param list<string> $declared The files declared as PHP source (DEC-010).
     *
     * @return array{CheckRun, string, string}
     */
    private function run(array $tree, array $roots, ?\Closure $tool = null, array $recordDiagnostics = [], ?PhpSyntaxValidator $syntax = null, array $declared = []): array
    {
        $directory = $this->temporaryDirectory();
        foreach ($tree as $path => $contents) {
            if (str_ends_with((string) $path, '/')) {
                mkdir("$directory/$path", 0777, true);
                continue;
            }
            @mkdir(dirname("$directory/$path"), 0777, true);
            file_put_contents("$directory/$path", $contents);
        }
        $runner = $tool === null ? FakeFixerRunner::rewriting([]) : new FakeFixerRunner($tool);
        $before = $this->fingerprint($directory);
        $previous = getcwd();
        $this->assertTrue(chdir($directory));
        try {
            $run = (new ComposedVerification($runner, $syntax ?? new PhpSyntaxValidator()))->run($roots, RecordLedger::none(), $recordDiagnostics, $declared);
        } finally {
            chdir($previous === false ? '/' : $previous);
        }

        return [$run, $before, $this->fingerprint($directory)];
    }

    /**
     * The tool's answer when it changes nothing: every file as it was given, optionally transformed.
     *
     * @param array<mixed> $files The files the tool was given.
     * @param (\Closure(string): string)|null $transform
     */
    private static function answer(array $files, ?\Closure $transform = null): FixerRunResult
    {
        $result = [];
        foreach (self::sources($files) as $file) {
            $result[$file->path] = $transform === null ? $file->contents : $transform($file->contents);
        }

        return FixerRunResult::completed($result);
    }

    /**
     * @param array<mixed> $files
     *
     * @return list<SourceFile>
     */
    private static function sources(array $files): array
    {
        $sources = [];
        foreach ($files as $file) {
            if (!$file instanceof SourceFile) {
                throw new \InvalidArgumentException('The tool was given something that is not a source file.');
            }
            $sources[] = $file;
        }

        return $sources;
    }

    private function fingerprint(string $directory): string
    {
        $parts = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            if ($item instanceof \SplFileInfo && $item->isFile()) {
                $parts[] = $item->getPathname() . ':' . sha1((string) file_get_contents($item->getPathname()));
            }
        }
        sort($parts);

        return implode("\n", $parts);
    }

    /**
     * @return list<string>
     */
    private function codes(CheckRun $run): array
    {
        return array_map(static fn(Diagnostic $d): string => strtoupper(substr($d->outcome->name, 0, 1)) . ':' . $d->code . '@' . $d->path, $run->report->diagnostics());
    }

    public function testAConformingTreeRunsEveryRequiredCheckAndIsAccepted(): void
    {
        [$run, $before, $after] = $this->run(['src/a.php' => self::GOOD, 'lib/b.php' => self::GOOD, 'lib/notes.txt' => 'x'], ['src', 'lib']);
        $this->assertSame([], $this->codes($run));
        $this->assertSame([], $run->report->missingChecks());
        $this->assertSame(Outcome::Accepted, $run->report->outcome());
        $this->assertSame(0, $run->report->exitCode());
        $this->assertSame([2, 1], [$run->examined, $run->ignored]);
        $this->assertSame($before, $after, 'the verified tree is never written');
    }

    public function testEveryLaneAndEveryCheckSeesTheSameFilesInTheSameOrder(): void
    {
        $seen = [];
        $tool = static function (FixerLane $lane, array $files) use (&$seen): FixerRunResult {
            $seen[$lane->value] = array_map(static fn(SourceFile $file): string => $file->path, self::sources($files));

            return self::answer($files);
        };
        $this->run(['z/b.php' => self::GOOD, 'a/c.php' => self::GOOD, 'a/Z.php' => self::GOOD], ['z', 'a'], $tool);
        $expected = ['a/Z.php', 'a/c.php', 'z/b.php'];
        $this->assertSame(['class_definition' => $expected, 'method_argument_space' => $expected, 'other_rules' => $expected], $seen);
    }

    public function testAViolationOfALaneIsEightAndNothingElseIsSkipped(): void
    {
        $tool = static fn(FixerLane $lane, array $files): FixerRunResult => self::answer($files, $lane === FixerLane::ClassDefinition ? static fn(string $contents): string => str_replace('= 1', '= 2', $contents) : null);
        [$run] = $this->run(['src/a.php' => self::GOOD], ['src'], $tool);
        $this->assertSame(['V:STRATEGY_B_TOKEN_DIFFERENCE@src/a.php'], $this->codes($run));
        $this->assertSame(8, $run->report->exitCode());
        $this->assertSame([], $run->report->missingChecks());
    }

    public function testASourceThatTheTokenParserAcceptsButPhpRejectsIsAnError(): void
    {
        [$run] = $this->run(['src/a.php' => self::GOOD, 'src/b.php' => "<?php\n\nbreak;\n"], ['src']);
        $this->assertSame(['E:PHP_SYNTAX_INVALID@src/b.php'], $this->codes($run));
        $this->assertSame(2, $run->report->exitCode());
        $this->assertSame([], $run->report->missingChecks(), 'the validation itself ran to completion');
    }

    public function testAnUnparsableSourceIsAnErrorAndThePassesThatNeedTokensDidNotRun(): void
    {
        [$run] = $this->run(['src/a.php' => self::GOOD, 'src/b.php' => "<?php\n\$x = (;\n"], ['src']);
        $this->assertSame(2, $run->report->exitCode());
        $codes = $this->codes($run);
        $this->assertTrue(in_array('E:PARSE_FAILURE@src/b.php', $codes, true));
        $this->assertTrue(in_array('E:PHP_SYNTAX_INVALID@src/b.php', $codes, true));
        $this->assertTrue(in_array('U:INCOMPLETE_VERIFICATION@', $codes, true));
        $this->assertSame([RequiredChecks::TOKEN_COMPARISON, RequiredChecks::SWITCH_CASE_VERIFICATION, RequiredChecks::CLASS_DEFINITION_LANE, RequiredChecks::METHOD_ARGUMENT_SPACE_LANE, RequiredChecks::SUPPLEMENTAL_BASELINE_GAPS, RequiredChecks::BASE_PRESET_LANE], $run->report->missingChecks());
    }

    public function testAnEmptyInventoryIsNeverASuccess(): void
    {
        [$run] = $this->run(['src/readme.txt' => 'no php here'], ['src']);
        $this->assertSame(['U:INCOMPLETE_VERIFICATION@', 'U:EMPTY_INVENTORY@src'], $this->codes($run));
        $this->assertSame(3, $run->report->exitCode());
        $this->assertSame(7, count($run->report->missingChecks()));
        [$mixed] = $this->run(['full/a.php' => self::GOOD, 'empty/x.txt' => 'y'], ['full', 'empty']);
        $this->assertSame(3, $mixed->report->exitCode(), 'one root without PHP does not pass because another has some');
    }

    public function testAFileWithAnotherPhpAssociatedSuffixIsReportedNeverDroppedSilently(): void
    {
        [$run] = $this->run(['src/a.php' => self::GOOD, 'src/view.phtml' => "<?php echo 1; ?>\n", 'src/old.INC' => '<?php', 'src/data.json' => '{}', 'src/Up.PHP' => self::GOOD], ['src']);
        $this->assertSame(['U:PHP_SUFFIX_NOT_SELECTED@src/old.INC', 'U:PHP_SUFFIX_NOT_SELECTED@src/view.phtml'], $this->codes($run));
        $this->assertSame(3, $run->report->exitCode());
        $this->assertSame([], $run->report->missingChecks());
        $this->assertSame([2, 3], [$run->examined, $run->ignored]);
    }

    public function testAnIdentifiablePhpFileWithoutASelectedSuffixIsNeverASilentSuccess(): void
    {
        // The witness of the lead's finding: a compliant `.php` file beside a malformed extensionless PHP script.
        [$run, $before, $after] = $this->run(['src/a.php' => self::GOOD, 'src/console' => "#!/usr/bin/env php\n<?php\n\nbreak;\n"], ['src']);
        $this->assertSame(['U:PHP_SOURCE_NOT_SELECTED@src/console'], $this->codes($run));
        $this->assertSame(3, $run->report->exitCode());
        $this->assertSame([], $run->report->missingChecks(), 'the selected files were still examined by every check');
        $this->assertSame([1, 1], [$run->examined, $run->ignored]);
        $this->assertSame($before, $after);
        // A conforming extensionless script is not examined either, so it is no success.
        [$conforming] = $this->run(['src/a.php' => self::GOOD, 'src/tool' => "#!/usr/bin/env php\n<?php\n\ndeclare(strict_types=1);\n"], ['src']);
        $this->assertSame(['U:PHP_SOURCE_NOT_SELECTED@src/tool'], $this->codes($conforming));
        // Ordinary files and prose that mention PHP are data.
        [$ordinary] = $this->run(['src/a.php' => self::GOOD, 'src/run' => "#!/bin/sh\nexec php x.php\n", 'src/notes.md' => "```php\n<?php\n```\n", 'src/data.json' => '{}'], ['src']);
        $this->assertSame([], $this->codes($ordinary));
        $this->assertSame(0, $ordinary->report->exitCode());
        $this->assertSame(3, $ordinary->ignored);
        // A conventional PHP suffix is reported once, by its suffix, not twice.
        [$suffix] = $this->run(['src/a.php' => self::GOOD, 'src/view.phtml' => "<?php echo 1;\n"], ['src']);
        $this->assertSame(['U:PHP_SUFFIX_NOT_SELECTED@src/view.phtml'], $this->codes($suffix));
        // The unselected file stops nothing else: a violation and a compile failure beside it are still reported, and the worst outcome wins.
        [$mixed] = $this->run(['src/a.php' => self::GOOD, 'src/b.php' => "<?php\n\nbreak;\n", 'src/console' => "#!/usr/bin/env php\n<?php\n"], ['src']);
        $this->assertSame(['E:PHP_SYNTAX_INVALID@src/b.php', 'U:PHP_SOURCE_NOT_SELECTED@src/console'], $this->codes($mixed));
        $this->assertSame(2, $mixed->report->exitCode());
    }

    public function testAMaintainedMixedTemplateIsNeverASilentSuccessButOrdinaryMarkupIs(): void
    {
        // The witness of the lead's second finding: a compliant `.php` beside an HTML template with a PHP block that does not compile.
        [$run, $before, $after] = $this->run(['src/a.php' => self::GOOD, 'src/page.html' => "<html>\n<?php break; ?>\n</html>\n"], ['src']);
        $this->assertSame(['U:PHP_SOURCE_NOT_SELECTED@src/page.html'], $this->codes($run));
        $this->assertSame(3, $run->report->exitCode());
        $this->assertSame([], $run->report->missingChecks());
        $this->assertSame($before, $after);
        [$conforming] = $this->run(['src/a.php' => self::GOOD, 'src/view.htm' => "<ul><?php foreach ([1] as \$i): ?><li><?= \$i ?></li><?php endforeach; ?></ul>\n"], ['src']);
        $this->assertSame(['U:PHP_SOURCE_NOT_SELECTED@src/view.htm'], $this->codes($conforming));
        [$ordinary] = $this->run(['src/a.php' => self::GOOD, 'src/plain.html' => "<html><body>text</body></html>\n", 'src/notes.md' => "```php\n<?php break;\n```\n", 'src/escaped.html' => '<pre>&lt;?php break;</pre>'], ['src']);
        $this->assertSame([], $this->codes($ordinary));
        $this->assertSame(0, $ordinary->report->exitCode());
    }

    public function testRootsThatOverlapOrRepeatAreRefusedBeforeAnythingIsExamined(): void
    {
        foreach ([['src', 'src/sub'], ['.', 'src'], ['src', '.'], ['src', 'src/'], ['./src', 'src'], ['src/sub', 'src']] as $roots) {
            [$run] = $this->run(['src/a.php' => self::GOOD, 'src/sub/b.php' => self::GOOD], $roots);
            $this->assertSame(['U:INCOMPLETE_VERIFICATION@', 'E:ROOT_OVERLAP@'], $this->codes($run), implode(' ', $roots));
            $this->assertSame(2, $run->report->exitCode());
            $this->assertSame([0, 0], [$run->examined, $run->ignored]);
        }
    }

    public function testARootTheInventoryRefusesIsRefusedBeforeNormalisationCanChangeIt(): void
    {
        // An empty argument would be normalised to the current directory, and a wrapper-shaped one to a different local
        // path that exists here: the original form is judged first, exactly as `SourceInventory` judges it.
        $tree = ['src/a.php' => self::GOOD, 'file:/src/a.php' => self::GOOD];
        foreach ([[''], ['file://src'], ['phar://x.phar'], ['src', ''], ['', 'src'], ["src\0"], ['src/../src']] as $roots) {
            [$run, $before, $after] = $this->run($tree, $roots);
            $this->assertSame(['U:INCOMPLETE_VERIFICATION@', 'E:ROOT_PATH_REFUSED@'], $this->codes($run), var_export($roots, true));
            $this->assertSame(2, $run->report->exitCode());
            $this->assertSame([0, 0, 0], [$run->examined, $run->ignored, $run->captured], var_export($roots, true));
            $this->assertSame($before, $after);
        }
        // Every refused root is named, in the order given.
        [$both] = $this->run($tree, ['', 'phar://x.phar']);
        $this->assertSame(['U:INCOMPLETE_VERIFICATION@', 'E:ROOT_PATH_REFUSED@', 'E:ROOT_PATH_REFUSED@'], $this->codes($both));
        // Valid forms keep their lexical normalisation and are accepted with every check executed.
        foreach ([['.'], ['./src'], ['src/'], ['src//'], ['./src/./'], ['.//src']] as $roots) {
            [$run] = $this->run(['src/a.php' => self::GOOD], $roots);
            $this->assertSame([], $this->codes($run), var_export($roots, true));
            $this->assertSame([], $run->report->missingChecks(), var_export($roots, true));
            $this->assertSame(Outcome::Accepted, $run->report->outcome());
        }
    }

    public function testALaneThatCouldNotRunIsNotCountedAsExecutedAndTheVerdictIsAnError(): void
    {
        $expected = [FixerLane::ClassDefinition->value => RequiredChecks::CLASS_DEFINITION_LANE, FixerLane::MethodArgumentSpace->value => RequiredChecks::METHOD_ARGUMENT_SPACE_LANE, FixerLane::OtherRules->value => RequiredChecks::BASE_PRESET_LANE];
        foreach ($expected as $failing => $check) {
            $tool = static function (FixerLane $lane, array $files) use ($failing): FixerRunResult {
                if ($lane->value === $failing) {
                    return FixerRunResult::failed(new Diagnostic(Outcome::Error, 'STRATEGY_B_TOOL_FAILED', '', 0, 'The tool failed.'));
                }

                return self::answer($files);
            };
            [$run] = $this->run(['src/a.php' => self::GOOD], ['src'], $tool);
            $this->assertSame(['U:INCOMPLETE_VERIFICATION@', 'E:STRATEGY_B_TOOL_FAILED@'], $this->codes($run), $failing);
            $this->assertSame([RequiredChecks::TOKEN_COMPARISON, $check], $run->report->missingChecks(), $failing);
            $this->assertSame(2, $run->report->exitCode());
        }
    }

    public function testAnUnparsableRewriteIsAnErrorThatLeavesItsLaneAndTheTokenComparisonMissing(): void
    {
        $expected = [FixerLane::ClassDefinition->value => RequiredChecks::CLASS_DEFINITION_LANE, FixerLane::MethodArgumentSpace->value => RequiredChecks::METHOD_ARGUMENT_SPACE_LANE, FixerLane::OtherRules->value => RequiredChecks::BASE_PRESET_LANE];
        foreach ($expected as $broken => $check) {
            $tool = static function (FixerLane $lane, array $files) use ($broken): FixerRunResult {
                return self::answer($files, $lane->value === $broken ? static fn(string $contents): string => $contents . "\$x = ;\n" : null);
            };
            [$run] = $this->run(['src/a.php' => self::GOOD], ['src'], $tool);
            $this->assertSame(['U:INCOMPLETE_VERIFICATION@', 'E:STRATEGY_B_REWRITE_UNPARSABLE@src/a.php'], $this->codes($run), $broken);
            $this->assertSame([RequiredChecks::TOKEN_COMPARISON, $check], $run->report->missingChecks(), $broken);
            $this->assertSame(2, $run->report->exitCode(), $broken);
        }
    }

    public function testAValidNegativeJudgementIsACompletedCheckAndOtherCompletedChecksAreRetained(): void
    {
        $changing = static fn(string $contents): string => str_replace('$value = 1', '$value = 2', $contents);
        $tool = static fn(FixerLane $lane, array $files): FixerRunResult => self::answer($files, $lane === FixerLane::ClassDefinition ? $changing : null);
        [$violation] = $this->run(['src/a.php' => self::GOOD], ['src'], $tool);
        $this->assertSame(['V:STRATEGY_B_TOKEN_DIFFERENCE@src/a.php'], $this->codes($violation));
        $this->assertSame([], $violation->report->missingChecks(), 'a token difference is a completed negative judgement, not a missing check');
        $this->assertSame(8, $violation->report->exitCode());
        // An unparsable rewrite in one lane and a token difference in another: the error outranks, only what did not complete is missing.
        $both = static function (FixerLane $lane, array $files) use ($changing): FixerRunResult {
            return match ($lane) {
                FixerLane::ClassDefinition => self::answer($files, static fn(string $contents): string => $contents . "\$x = ;\n"),
                FixerLane::OtherRules => self::answer($files, $changing),
                default => self::answer($files),
            };
        };
        [$mixed] = $this->run(['src/a.php' => self::GOOD], ['src'], $both);
        $this->assertSame(['U:INCOMPLETE_VERIFICATION@', 'E:STRATEGY_B_REWRITE_UNPARSABLE@src/a.php', 'V:STRATEGY_B_TOKEN_DIFFERENCE@src/a.php'], $this->codes($mixed));
        $this->assertSame([RequiredChecks::TOKEN_COMPARISON, RequiredChecks::CLASS_DEFINITION_LANE], $mixed->report->missingChecks());
        $this->assertSame(2, $mixed->report->exitCode());
    }

    public function testTheReportNamesWhatRanAndTheCountsSeparateCapturedFromExamined(): void
    {
        // Overlapping roots: nothing was traversed, so nothing ran, nothing was captured and nothing was examined.
        [$overlap] = $this->run(['src/a.php' => self::GOOD, 'src/sub/b.php' => self::GOOD], ['src', 'src/sub']);
        $this->assertSame(RequiredChecks::all(), $overlap->report->missingChecks());
        $this->assertSame([0, 0, 0], [$overlap->captured, $overlap->examined, $overlap->ignored]);
        // A refused entry: the traversal did not complete, so even the inventory is not executed; the captured file was never examined.
        [$refused] = $this->run(['src/a.php' => self::GOOD, 'src/data.bin' => "x\0y"], ['src']);
        $this->assertSame(['U:INCOMPLETE_VERIFICATION@', 'E:NUL_BYTE_REFUSED@src/data.bin'], $this->codes($refused));
        $this->assertSame(RequiredChecks::all(), $refused->report->missingChecks());
        $this->assertSame(2, $refused->report->exitCode());
        $this->assertSame([1, 0, 0], [$refused->captured, $refused->examined, $refused->ignored]);
        // A traversal that completed and found nothing is a completed inventory: only what depends on files is missing.
        [$empty] = $this->run(['src/notes.txt' => 'x'], ['src']);
        $this->assertTrue(!in_array(RequiredChecks::SOURCE_INVENTORY, $empty->report->missingChecks(), true));
        $this->assertSame(7, count($empty->report->missingChecks()));
        $this->assertSame([0, 0, 1], [$empty->captured, $empty->examined, $empty->ignored]);
        // One root without PHP beside a root with PHP: the files were captured but the run stops before examining them.
        [$stopped] = $this->run(['full/a.php' => self::GOOD, 'empty/x.txt' => 'y'], ['full', 'empty']);
        $this->assertSame([1, 0], [$stopped->captured, $stopped->examined]);
        // An unparsable source: the syntax validation and the parse ran over every captured file.
        [$parse] = $this->run(['src/a.php' => self::GOOD, 'src/b.php' => "<?php\n\$x = ;\n"], ['src']);
        $this->assertSame([2, 2], [$parse->captured, $parse->examined]);
        // A complete run examines what it captured.
        [$complete] = $this->run(['src/a.php' => self::GOOD, 'src/b.php' => self::GOOD], ['src']);
        $this->assertSame([2, 2], [$complete->captured, $complete->examined]);
    }

    public function testAValidationThatCouldNotJudgeIsNotCountedAsExecuted(): void
    {
        [$run] = $this->run(['src/a.php' => self::GOOD], ['src'], null, [], new PhpSyntaxValidator('/nonexistent/per-cs-kit-php'));
        $this->assertSame(['U:INCOMPLETE_VERIFICATION@', 'E:SYNTAX_TOOL_FAILURE@src/a.php'], $this->codes($run));
        $this->assertSame([RequiredChecks::PHP_SYNTAX_VALIDATION], $run->report->missingChecks());
        $this->assertSame(2, $run->report->exitCode());
    }

    public function testNoRootAtAllIsAnEmptyInventoryNotASuccess(): void
    {
        [$run] = $this->run([], []);
        $this->assertSame(['U:EMPTY_INVENTORY@', 'U:INCOMPLETE_VERIFICATION@'], $this->codes($run));
        $this->assertSame(3, $run->report->exitCode());
    }

    public function testFindingsAboutTheReviewRecordsCountTowardTheVerdict(): void
    {
        [, $diagnostics] = RecordLedger::parse("not a record\n");
        [$run] = $this->run(['src/a.php' => self::GOOD], ['src'], null, $diagnostics);
        $this->assertSame(['E:RECORD_MALFORMED@'], $this->codes($run));
        $this->assertSame([], $run->report->missingChecks(), 'a finding about the records is not a refused traversal');
        $this->assertSame(2, $run->report->exitCode());
    }

    public function testTheReportIsDeterministicAndOrderedByPathWhateverTheFindingOrder(): void
    {
        $tree = ['b/two.php' => "<?php\nbreak;\n", 'a/one.php' => "<?php\nbreak;\n", 'a/zero.php' => self::GOOD];
        [$first] = $this->run($tree, ['b', 'a']);
        [$second] = $this->run($tree, ['a', 'b']);
        $this->assertSame($first->report->render(), $second->report->render());
        $this->assertSame(['E:PHP_SYNTAX_INVALID@a/one.php', 'E:PHP_SYNTAX_INVALID@b/two.php'], $this->codes($first));
    }

    private const string MIXED = "<html>\n<?php break; ?>\n</html>\n";

    /**
     * The findings of the run without the summary finding that a missing check adds.
     *
     * @return list<string>
     */
    private function findings(CheckRun $run): array
    {
        return array_values(array_filter($this->codes($run), static fn(string $code): bool => $code !== 'U:INCOMPLETE_VERIFICATION@'));
    }

    public function testADeclaredFileThatTheChecksDoNotExamineIsUnresolvedAndNeverAccepted(): void
    {
        $tree = ['src/a.php' => self::GOOD, 'views/page.tpl' => self::MIXED, 'views/plain' => "<html>\n<?php break; ?>\n</html>\n", 'views/v.php' => self::GOOD];
        // No declaration is no blanket claim: nothing mechanical identifies the mixed `.tpl` or the extensionless markup file.
        [$none] = $this->run($tree, ['src', 'views']);
        $this->assertSame([], $this->findings($none));
        $this->assertSame(0, $none->report->exitCode());
        // The declaration is the scope: each file is reported as not examined, the selected files keep every check.
        [$run, $before, $after] = $this->run($tree, ['src', 'views'], null, [], null, ['views/page.tpl', 'views/plain']);
        $this->assertSame(['U:PHP_SOURCE_NOT_SELECTED@views/page.tpl', 'U:PHP_SOURCE_NOT_SELECTED@views/plain'], $this->findings($run));
        $this->assertSame(3, $run->report->exitCode());
        $this->assertSame([], $run->report->missingChecks(), 'the eight checks ran over the selected file');
        $this->assertSame([2, 2, 2], [$run->examined, $run->captured, $run->ignored]);
        $this->assertSame(true, str_contains($run->report->diagnostics()[0]->message, 'declared as PHP source (--php-source)'));
        $this->assertSame($before, $after, 'the verified tree is never written');
        // A flawless declared file is not a success either, and not a violation.
        [$flawless] = $this->run(['src/a.php' => self::GOOD, 'views/v.php' => self::GOOD, 'views/page.tpl' => self::GOOD, 'views/data.txt' => 'x'], ['src', 'views'], null, [], null, ['views/page.tpl', 'views/data.txt']);
        $this->assertSame(['U:PHP_SOURCE_NOT_SELECTED@views/data.txt', 'U:PHP_SOURCE_NOT_SELECTED@views/page.tpl'], $this->findings($flawless));
        $this->assertSame(3, $flawless->report->exitCode());
    }

    public function testADeclarationNeverDuplicatesOrDowngradesWhatIsAlreadyFound(): void
    {
        $tree = ['src/a.php' => self::GOOD, 'src/console' => "#!/usr/bin/env php\n<?php\n\nbreak;\n", 'src/view.phtml' => "<?php echo 1;\n", 'src/b.PHP' => self::GOOD];
        [$plain] = $this->run($tree, ['src']);
        [$declared] = $this->run($tree, ['src'], null, [], null, ['src/console', 'src/view.phtml', 'src/b.PHP', 'src/a.php']);
        $this->assertSame($this->findings($plain), $this->findings($declared));
        $this->assertSame(['U:PHP_SOURCE_NOT_SELECTED@src/console', 'U:PHP_SUFFIX_NOT_SELECTED@src/view.phtml'], $this->findings($declared));
        $this->assertSame(array_map(static fn(Diagnostic $d): string => $d->message, $plain->report->diagnostics()), array_map(static fn(Diagnostic $d): string => $d->message, $declared->report->diagnostics()));
        $this->assertSame([2, 2], [$declared->examined, $declared->captured]);
    }

    public function testRepeatedAndEquivalentDeclarationsAreOneIdentity(): void
    {
        $tree = ['src/a.php' => self::GOOD, 'src/page.tpl' => self::MIXED];
        [$run] = $this->run($tree, ['src'], null, [], null, ['src/page.tpl', './src//page.tpl', 'src/page.tpl', 'src/./page.tpl/']);
        $this->assertSame(['U:PHP_SOURCE_NOT_SELECTED@src/page.tpl'], $this->findings($run));
        // The same file with the root `.`.
        [$dot] = $this->run($tree, ['.'], null, [], null, ['src/page.tpl']);
        $this->assertSame(['U:PHP_SOURCE_NOT_SELECTED@src/page.tpl'], $this->findings($dot));
    }

    public function testADeclaredPhpFileKeepsItsRealFindings(): void
    {
        $changing = static fn(FixerLane $lane, array $files): FixerRunResult => $lane === FixerLane::ClassDefinition
            ? self::answer($files, static fn(string $contents): string => str_replace('$value = 1;', "\$value  =  1;", $contents))
            : self::answer($files);
        [$run] = $this->run(['src/a.php' => self::GOOD], ['src'], $changing, [], null, ['src/a.php']);
        [$plain] = $this->run(['src/a.php' => self::GOOD], ['src'], $changing);
        $this->assertSame($this->findings($plain), $this->findings($run));
        $this->assertSame(8, $run->report->exitCode(), 'a real style finding stays a violation');
        [$broken] = $this->run(['src/a.php' => "<?php\n\nbreak;\n"], ['src'], null, [], null, ['src/a.php']);
        $this->assertSame(['E:PHP_SYNTAX_INVALID@src/a.php'], $this->findings($broken));
    }

    public function testADeclarationThatNamesNoCapturedRegularFileIsAnErrorNeverDropped(): void
    {
        $tree = ['src/a.php' => self::GOOD, 'src/sub/b.php' => self::GOOD, 'other/x.tpl' => 'x'];
        foreach (['other/x.tpl' => 'outside the roots', 'src/missing.tpl' => 'absent', 'src/sub' => 'a directory', '.' => 'the root itself', 'src' => 'a root'] as $declared => $why) {
            [$run, $before, $after] = $this->run($tree, ['src'], null, [], null, [$declared]);
            $this->assertSame(true, count($this->findings($run)) === 1 && str_starts_with($this->findings($run)[0], 'E:PHP_SOURCE_DECLARATION_UNMATCHED@'), $why . ': ' . json_encode($this->findings($run)));
            $this->assertSame(2, $run->report->exitCode(), $why);
            $this->assertSame(8, count($run->report->missingChecks()), $why . ': the scope is not established, so no check is counted');
            $this->assertSame($before, $after);
        }
        // The error does not hide the Unresolved finding of a declared file that was matched: the worst outcome wins, every finding is kept.
        [$both] = $this->run(['src/a.php' => self::GOOD, 'src/page.tpl' => self::MIXED], ['src'], null, [], null, ['src/page.tpl', 'src/nope.tpl']);
        $this->assertSame(['E:PHP_SOURCE_DECLARATION_UNMATCHED@src/nope.tpl', 'U:PHP_SOURCE_NOT_SELECTED@src/page.tpl'], $this->findings($both));
        $this->assertSame(2, $both->report->exitCode());
    }

    public function testAnEntryTheInventoryRefusesIsNotReportedTwice(): void
    {
        $directory = $this->temporaryDirectory();
        mkdir($directory . '/src');
        file_put_contents($directory . '/src/a.php', self::GOOD);
        file_put_contents($directory . '/src/real.tpl', 'x');
        $this->assertTrue(symlink('real.tpl', $directory . '/src/link.tpl'));
        $previous = getcwd();
        $this->assertTrue(chdir($directory));
        try {
            $run = (new ComposedVerification(FakeFixerRunner::rewriting([]), new PhpSyntaxValidator()))->run(['src'], RecordLedger::none(), [], ['src/link.tpl']);
        } finally {
            chdir($previous === false ? '/' : $previous);
        }
        $this->assertSame(['E:SYMLINK_REFUSED@src/link.tpl'], $this->findings($run));
    }

    public function testADeclarationThatIsRefusedAsGivenStopsBeforeAnythingIsExamined(): void
    {
        foreach (['', "src/a\0.tpl", 'phar://src/a.tpl', 'file://src/a.tpl', 'src/../src/a.tpl'] as $declared) {
            [$run] = $this->run(['src/a.php' => self::GOOD], ['src'], null, [], null, [$declared]);
            $this->assertSame(['E:PHP_SOURCE_DECLARATION_REFUSED@'], $this->findings($run), var_export($declared, true));
            $this->assertSame([2, 8, 0, 0], [$run->report->exitCode(), count($run->report->missingChecks()), $run->examined, $run->captured], var_export($declared, true));
        }
    }

    public function testAStyleViolationBesideADeclaredUnsupportedFileKeepsBothFindings(): void
    {
        $changing = static fn(FixerLane $lane, array $files): FixerRunResult => $lane === FixerLane::ClassDefinition
            ? self::answer($files, static fn(string $contents): string => str_replace('$value = 1;', "\$value  =  1;", $contents))
            : self::answer($files);
        [$run, $before, $after] = $this->run(['src/a.php' => self::GOOD, 'src/page.tpl' => self::MIXED], ['src'], $changing, [], null, ['src/page.tpl']);
        $found = $this->findings($run);
        $violations = array_values(array_filter($found, static fn(string $code): bool => str_starts_with($code, 'V:') && str_ends_with($code, '@src/a.php')));
        $this->assertSame(true, $violations !== [], 'the real style violation of the selected file: ' . implode(' ', $found));
        $this->assertSame(true, in_array('U:PHP_SOURCE_NOT_SELECTED@src/page.tpl', $found, true), 'the declared file is still reported');
        $this->assertSame(count($violations) + 1, count($found), 'nothing else is reported');
        $this->assertSame(8, $run->report->exitCode());
        $this->assertSame([], $run->report->missingChecks(), 'every check ran over the selected file');
        $this->assertSame($before, $after);
    }

    public function testAFailedLaneBesideADeclaredFileIsAnErrorAndTheLaneAndTheTokenComparisonAreNotCounted(): void
    {
        $failing = static fn(FixerLane $lane, array $files): FixerRunResult => $lane === FixerLane::ClassDefinition
            ? FixerRunResult::failed(new Diagnostic(Outcome::Error, 'STRATEGY_B_TOOL_FAILED', '', 0, 'The base tool (list) ended with exit status 16 (configuration error).'))
            : self::answer($files);
        [$run] = $this->run(['src/a.php' => self::GOOD, 'src/page.tpl' => self::MIXED], ['src'], $failing, [], null, ['src/page.tpl']);
        $this->assertSame(['E:STRATEGY_B_TOOL_FAILED@', 'U:PHP_SOURCE_NOT_SELECTED@src/page.tpl'], $this->findings($run));
        $this->assertSame(2, $run->report->exitCode());
        // The stopped lane and the token comparison (which needs all three lanes) are missing; every independent check is counted.
        $missing = $run->report->missingChecks();
        sort($missing);
        $this->assertSame([RequiredChecks::CLASS_DEFINITION_LANE, RequiredChecks::TOKEN_COMPARISON], $missing);
    }

    public function testADeclaredNumericNameKeepsItsStringIdentity(): void
    {
        // A canonical integer name must not become an int (an array key would do that) and crash the typed finding.
        foreach (['123' => '123', './123' => '123', '-1' => '-1', '0123' => '0123', '0' => '0'] as $declared => $path) {
            [$run] = $this->run(['src/a.php' => self::GOOD], ['src'], null, [], null, [(string) $declared]);
            $this->assertSame(['E:PHP_SOURCE_DECLARATION_UNMATCHED@' . $path], $this->findings($run), 'declared ' . $declared);
            $this->assertSame(2, $run->report->exitCode());
        }
        // Two spellings of one name are one identity; a different spelling is another one.
        [$run] = $this->run(['src/a.php' => self::GOOD], ['src'], null, [], null, ['123', './123', '0123']);
        $this->assertSame(['E:PHP_SOURCE_DECLARATION_UNMATCHED@0123', 'E:PHP_SOURCE_DECLARATION_UNMATCHED@123'], $this->findings($run));
        // A present numeric regular file under the root `.` is an unsupported declared file: Unresolved, one identity.
        [$present] = $this->run(['src/a.php' => self::GOOD, './123' => 'x', './-1' => 'y'], ['.'], null, [], null, ['123', './123', '-1']);
        $this->assertSame(['U:PHP_SOURCE_NOT_SELECTED@-1', 'U:PHP_SOURCE_NOT_SELECTED@123'], $this->findings($present));
        $this->assertSame(3, $present->report->exitCode());
        $this->assertSame([], $present->report->missingChecks());
    }

    public function testADeclarationNamingAnEmptyRootIsUnmatchedAndTheEmptyRootStaysReported(): void
    {
        [$run, $before, $after] = $this->run(['src/a.php' => self::GOOD, 'views/' => ''], ['src', 'views'], null, [], null, ['views']);
        $this->assertSame(['U:EMPTY_INVENTORY@views', 'E:PHP_SOURCE_DECLARATION_UNMATCHED@views'], $this->findings($run));
        $this->assertSame(2, $run->report->exitCode());
        $this->assertSame(8, count($run->report->missingChecks()));
        $this->assertSame([0, 1], [$run->examined, $run->captured]);
        $this->assertSame($before, $after);
        // Without the declaration the existing contract stands: the empty root is Unresolved, the other root is examined.
        [$plain] = $this->run(['src/a.php' => self::GOOD, 'views/' => ''], ['src', 'views']);
        $this->assertSame(['U:EMPTY_INVENTORY@views'], $this->findings($plain));
        $this->assertSame(3, $plain->report->exitCode());
        // An empty root stops the run after the traversal (the inventory alone is executed): the file of the other root is
        // captured, not examined, and the seven checks that need files are missing.
        $this->assertSame([0, 1], [$plain->examined, $plain->captured]);
        $missing = $plain->report->missingChecks();
        sort($missing);
        $this->assertSame(['base-preset-lane', 'class-definition-lane', 'method-argument-space-lane', 'php-syntax-validation', 'supplemental-baseline-gaps', 'switch-case-verification', 'token-comparison'], $missing);
        // A refused entry is reported once, and a finding about the review records is not a refusal of a declared entry.
        $records = [new Diagnostic(Outcome::Error, 'RECORD_MALFORMED', 'src/page.tpl', 0, 'The record is malformed.')];
        [$withRecord] = $this->run(['src/a.php' => self::GOOD], ['src'], null, $records, null, ['src/page.tpl']);
        $this->assertSame(['E:PHP_SOURCE_DECLARATION_UNMATCHED@src/page.tpl', 'E:RECORD_MALFORMED@src/page.tpl'], $this->findings($withRecord));
    }
}
