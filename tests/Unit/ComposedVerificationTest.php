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
     *
     * @return array{CheckRun, string, string}
     */
    private function run(array $tree, array $roots, ?\Closure $tool = null, array $recordDiagnostics = [], ?PhpSyntaxValidator $syntax = null): array
    {
        $directory = $this->temporaryDirectory();
        foreach ($tree as $path => $contents) {
            @mkdir(dirname("$directory/$path"), 0777, true);
            file_put_contents("$directory/$path", $contents);
        }
        $runner = $tool === null ? FakeFixerRunner::rewriting([]) : new FakeFixerRunner($tool);
        $before = $this->fingerprint($directory);
        $previous = getcwd();
        $this->assertTrue(chdir($directory));
        try {
            $run = (new ComposedVerification($runner, $syntax ?? new PhpSyntaxValidator()))->run($roots, RecordLedger::none(), $recordDiagnostics);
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
}
