<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Cli\Application;
use Maatify\PerCsKit\Cli\PhpSyntaxValidator;
use Maatify\PerCsKit\StrategyB\FixerRunner;
use Maatify\PerCsKit\Tests\Fake\FakeFixerRunner;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * The command line: usage handling, the printed summary and the exit status contract.
 */
final class ApplicationTest extends TestCase
{
    /**
     * Runs the command inside a scratch tree and returns the exit status, the standard output and the standard error.
     *
     * @param list<string> $arguments
     * @param array<string, string> $tree
     *
     * @return array{int, string, string}
     */
    private function run(array $arguments, array $tree = []): array
    {
        $directory = $this->temporaryDirectory();
        foreach ($tree as $path => $contents) {
            @mkdir(dirname("$directory/$path"), 0777, true);
            file_put_contents("$directory/$path", $contents);
        }
        $out = '';
        $err = '';
        $application = new Application(
            static function (string $text) use (&$out): void {
                $out .= $text;
            },
            static function (string $text) use (&$err): void {
                $err .= $text;
            },
            static fn(string $tool): FixerRunner => FakeFixerRunner::rewriting([]),
            new PhpSyntaxValidator(),
        );
        $previous = getcwd();
        $this->assertTrue(chdir($directory));
        try {
            $status = $application->run($arguments);
        } finally {
            chdir($previous === false ? '/' : $previous);
        }

        return [$status, $out, $err];
    }

    public function testNoArgumentsAndUnknownInputsAreUsageErrorsWithTheUsageOnStandardError(): void
    {
        foreach ([[], ['verify'], ['check'], ['check', '--nope', 'src'], ['check', '--tool=tool', '/abs'], ['check', '--tool=tool', '../up'], ['check', '--tool=tool', 'a/../b']] as $arguments) {
            [$status, $out, $err] = $this->run($arguments, ['tool' => '', 'src/a.php' => "<?php\n"]);
            $this->assertSame(2, $status, implode(' ', $arguments));
            // Only a boolean is asserted: a failure message that quoted a report could start a line with the word ERROR.
            $this->assertSame(false, str_contains($out, 'RESULT'), 'a usage error prints no verdict: ' . implode(' ', $arguments));
            $this->assertTrue(str_contains($err, 'Usage: per-cs-kit check'), implode(' ', $arguments));
            $this->assertTrue(str_contains($err, 'php-cs-fixer executable was not found') === false, 'the refusal names its own cause: ' . implode(' ', $arguments));
        }
    }

    public function testHelpExitsZeroOnStandardOutput(): void
    {
        [$status, $out, $err] = $this->run(['--help']);
        $this->assertSame(0, $status);
        $this->assertTrue(str_contains($out, 'Exit status: 0 verified, 8 violation, 3 incomplete or unresolved, 2 error or usage.'));
        $this->assertSame('', $err);
    }

    public function testAMissingToolOrUnreadableRecordsFileIsAnErrorNotASkip(): void
    {
        [$status, , $err] = $this->run(['check', '--tool=missing/php-cs-fixer', 'src'], ['src/a.php' => "<?php\n"]);
        $this->assertSame(2, $status);
        $this->assertTrue(str_contains($err, 'php-cs-fixer executable was not found'));
        [$status, , $err] = $this->run(['check', '--tool=tool', '--records=nope.txt', 'src'], ['tool' => '', 'src/a.php' => "<?php\n"]);
        $this->assertSame(2, $status);
        $this->assertTrue(str_contains($err, 'review records file "nope.txt" cannot be read'));
    }

    public function testAnEmptyOrWrapperShapedDirectoryArgumentIsAnErrorAndNeverANormalisedLookalike(): void
    {
        $tree = ['tool' => '', 'src/a.php' => "<?php\n\ndeclare(strict_types=1);\n", 'file:/src/a.php' => "<?php\n\ndeclare(strict_types=1);\n"];
        foreach ([[''], ['file://src'], ['src', '']] as $roots) {
            [$status, $out] = $this->run(array_merge(['check', '--tool=tool'], $roots), $tree);
            $this->assertSame(2, $status, var_export($roots, true));
            $this->assertTrue(str_contains($out, 'ROOT_PATH_REFUSED'), var_export($roots, true) . ': ' . $out);
            $this->assertTrue(str_contains($out, 'RESULT ERROR'), var_export($roots, true));
            $this->assertTrue(str_contains($out, 'php files captured: 0'), var_export($roots, true));
        }
    }

    public function testAConformingDirectoryPrintsTheSummaryAndExitsZero(): void
    {
        [$status, $out, $err] = $this->run(['check', '--tool=tool', 'src'], ['tool' => '', 'src/a.php' => "<?php\n\ndeclare(strict_types=1);\n", 'src/readme.md' => 'x']);
        $this->assertSame(0, $status);
        $this->assertSame('', $err);
        $this->assertSame("per-cs-kit check\nroots: src\nphp files captured: 1\nphp files examined: 1\nother files not examined: 1\nrequired checks executed: 8 of 8\nRESULT ACCEPTED exit=0 diagnostics=0\n", $out);
    }

    public function testTheSummarySeparatesWhatWasCapturedFromWhatWasExaminedAndNamesWhatRan(): void
    {
        [$status, $out] = $this->run(['check', '--tool=tool', 'src'], ['tool' => '', 'src/a.php' => "<?php\n\ndeclare(strict_types=1);\n", 'src/data.bin' => "x\0y"]);
        $this->assertSame(2, $status);
        $this->assertTrue(str_contains($out, "php files captured: 1\nphp files examined: 0\nother files not examined: 0\nrequired checks executed: 0 of 8\n"));
        $this->assertTrue(str_contains($out, 'ERROR NUL_BYTE_REFUSED src/data.bin'));
        [$status, $out] = $this->run(['check', '--tool=tool', 'src', 'src/sub'], ['tool' => '', 'src/a.php' => "<?php\n", 'src/sub/b.php' => "<?php\n"]);
        $this->assertSame(2, $status);
        $this->assertTrue(str_contains($out, "php files captured: 0\nphp files examined: 0\nother files not examined: 0\nrequired checks executed: 0 of 8\n"));
    }

    public function testTheExitStatusFollowsTheWorstOutcome(): void
    {
        [$status, $out] = $this->run(['check', '--tool=tool', 'src'], ['tool' => '', 'src/a.php' => "<?php\nbreak;\n"]);
        $this->assertSame(2, $status);
        $this->assertTrue(str_contains($out, "ERROR PHP_SYNTAX_INVALID src/a.php:2 "));
        $this->assertTrue(str_contains($out, 'RESULT ERROR exit=2'));
        [$status, $out] = $this->run(['check', '--tool=tool', 'src'], ['tool' => '', 'src/readme.md' => 'x']);
        $this->assertSame(3, $status);
        $this->assertTrue(str_contains($out, 'required checks executed: 1 of 8'));
    }

    public function testReviewRecordsAreReadFromTheNamedFile(): void
    {
        [$status, $out] = $this->run(['check', '--tool=tool', '--records=records.txt', 'src'], ['tool' => '', 'records.txt' => "garbage line\n", 'src/a.php' => "<?php\n\ndeclare(strict_types=1);\n"]);
        $this->assertSame(2, $status);
        $this->assertTrue(str_contains($out, 'ERROR RECORD_MALFORMED'));
    }
}
