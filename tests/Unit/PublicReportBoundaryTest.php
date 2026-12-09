<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Cli\Application;
use Maatify\PerCsKit\Cli\PhpSyntaxValidator;
use Maatify\PerCsKit\StrategyB\FixerRunner;
use Maatify\PerCsKit\StrategyB\ProcessFixerRunner;
use Maatify\PerCsKit\Tests\Fake\FakeFixerRunner;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * The public report, end to end through `Application::run`: standard output is deterministic and has exactly the lines
 * of the contract whatever a tool prints, wherever the workspace is and whatever a root or an entry is called; the volatile
 * detail of a failure is a separate note on standard error.
 */
final class PublicReportBoundaryTest extends TestCase
{
    private const SOURCE = "<?php\n\ndeclare(strict_types=1);\n";

    private const FAILED_HEADER = "per-cs-kit check\nroots: src\nphp files captured: 1\nphp files examined: 1\nother files not examined: 0\nrequired checks executed: 4 of 8\n";

    private const INCOMPLETE = "UNRESOLVED INCOMPLETE_VERIFICATION - Required checks did not run: token-comparison, class-definition-lane, method-argument-space-lane, base-preset-lane.\n";

    /**
     * Runs the real command object over a scratch tree with the real process runner and a synthetic tool.
     *
     * @param list<string> $roots
     * @param array<string, string> $tree
     *
     * @return array{int, string, string}
     */
    private function cli(array $roots, array $tree, string $toolBody, string $parent = 'workspaces'): array
    {
        $base = $this->temporaryDirectory();
        $workspaceRoot = $base . '/' . $parent;
        mkdir($workspaceRoot);
        $directory = $base . '/tree';
        mkdir($directory);
        foreach ($tree as $path => $contents) {
            @mkdir(dirname("$directory/$path"), 0777, true);
            file_put_contents("$directory/$path", $contents);
        }
        $tool = $base . '/tool.php';
        file_put_contents($tool, "<?php\n" . $toolBody);
        $out = '';
        $err = '';
        $sink = static function (string $text) use (&$err): void {
            $err .= $text;
        };
        $application = new Application(
            static function (string $text) use (&$out): void {
                $out .= $text;
            },
            $sink,
            static fn(string $executable): FixerRunner => new ProcessFixerRunner($executable, 5, $workspaceRoot, PHP_BINARY, $sink),
            new PhpSyntaxValidator(),
        );
        $previous = getcwd();
        $this->assertTrue(chdir($directory));
        try {
            $status = $application->run(array_merge(['check', '--tool=' . $tool], $roots));
        } finally {
            chdir($previous === false ? '/' : $previous);
        }

        return [$status, $out, $err];
    }

    /**
     * @param list<string> $roots
     * @param array<string, string> $tree
     *
     * @return array{int, string, string}
     */
    private function cliWithFake(array $roots, array $tree): array
    {
        $directory = $this->temporaryDirectory();
        foreach ($tree as $path => $contents) {
            @mkdir(dirname("$directory/$path"), 0777, true);
            file_put_contents("$directory/$path", $contents);
        }
        file_put_contents($directory . '/tool', '');
        $out = '';
        $err = '';
        $application = new Application(
            static function (string $text) use (&$out): void {
                $out .= $text;
            },
            static function (string $text) use (&$err): void {
                $err .= $text;
            },
            static fn(string $executable): FixerRunner => FakeFixerRunner::rewriting([]),
            new PhpSyntaxValidator(),
        );
        $previous = getcwd();
        $this->assertTrue(chdir($directory));
        try {
            $status = $application->run(array_merge(['check', '--tool=tool'], $roots));
        } finally {
            chdir($previous === false ? '/' : $previous);
        }

        return [$status, $out, $err];
    }

    private function failedReport(): string
    {
        return self::FAILED_HEADER . self::INCOMPLETE . str_repeat("ERROR STRATEGY_B_TOOL_FAILED - The base tool (list) ended with exit status 16 (configuration error).\n", 3) . "RESULT ERROR exit=2 diagnostics=4\n";
    }

    /**
     * Every line of the standard output is a summary line, a finding or the one result line.
     */
    private function assertContractLines(string $out, string $why): void
    {
        $results = 0;
        foreach (explode("\n", rtrim($out, "\n")) as $index => $line) {
            if (str_starts_with($line, 'RESULT ')) {
                $results++;
            }
            $known = $index < 6 || preg_match('/^(UNRESOLVED|ERROR|VIOLATION|RESULT) /', $line) === 1;
            $this->assertSame(true, $known, $why . ': a line outside the contract at ' . $index);
        }
        $this->assertSame(1, $results, $why . ': exactly one result line');
    }

    public function testTheSameFailureHasTheSameStandardOutputWhateverTheWorkspaceAndTheVolatileDetail(): void
    {
        $tool = 'usleep(random_int(1000, 30000)); fwrite(STDERR, "took " . microtime(true) . "s: Cannot read configuration " . getcwd() . "/config.php\nsecond line\n"); exit(16);';
        $outputs = [];
        foreach (['work spaces (with a space)', 'workspaces'] as $parent) {
            [$status, $out, $err] = $this->cli(['src'], ['src/a.php' => self::SOURCE], $tool, $parent);
            $this->assertSame(2, $status, $parent);
            $this->assertSame(true, $this->failedReport() === $out, 'the report of the failure: ' . $parent);
            $this->assertSame(true, str_contains($err, 'Cannot read configuration'), 'the tool detail stays available as a note: ' . $parent);
            $this->assertSame(true, !str_contains($out, 'Cannot read'), 'the detail is not part of the report');
            $outputs[] = $out;
        }
        $this->assertSame(true, $outputs[0] === $outputs[1], 'the report of the runs is identical');
    }

    public function testTheNoteIsOneBoundedLineWithEveryLineBreakAndInvalidByteEscapedAndValidTextKept(): void
    {
        $tool = 'fwrite(STDERR, "first\xe2\x80\xa8second\xc2\x85third\xe2\x80\xa9fourth\ncaf\xc3\xa9 \xff end \x1b[0m " . str_repeat("\xc3\xa9", 1000)); exit(64);';
        [$status, $out, $err] = $this->cli(['src'], ['src/a.php' => self::SOURCE], $tool);
        $this->assertSame(2, $status);
        $this->assertSame(true, str_contains($out, 'exit status 64 (exception within the tool).'), 'the stable reason is in the report');
        $this->assertContractLines($out, 'tool detail');
        $notes = array_values(array_filter(explode("\n", $err), static fn(string $line): bool => $line !== ''));
        $this->assertSame(3, count($notes), 'one note per failed lane, one line each');
        $this->assertSame(true, str_contains($notes[0], 'first\\u{2028}second\\u{85}third\\u{2029}fourth\\x0Acaf' . "\xc3\xa9" . ' \\xFF end \\x1B[0m'), $notes[0]);
        $this->assertSame(1, preg_match('//u', $err), 'valid UTF-8');
        $this->assertSame(true, strlen($notes[0]) < 600, 'the note is bounded');
        $this->assertSame(true, str_contains($notes[0], str_repeat("\xc3\xa9", 100)), 'valid text is kept up to the bound');
    }

    public function testAReadBackFailureIsAStableReasonWithTheDetailInTheNote(): void
    {
        $this->requireNonRoot();
        $tool = 'if ($argv[1] === "list-files") { echo "\'./copy/src/a.php\'\n"; exit(0); } $c = getcwd(); mkdir($c . "/copy/locked"); chmod($c . "/copy/locked", 0); exit(0);';
        [$status, $out, $err] = $this->cli(['src'], ['src/a.php' => self::SOURCE], $tool, 'work spaces');
        $this->assertSame(2, $status);
        $this->assertSame(true, str_contains($out, "ERROR STRATEGY_B_TREE_UNREADABLE - The rewritten tree cannot be read.\n"), 'the standard output');
        $this->assertSame(true, !str_contains($out, 'per-cs-kit-lane-') && !str_contains($out, 'work spaces'), 'no workspace path in the report');
        $this->assertSame(true, str_contains($err, 'Permission denied'), 'the detail is in the note');
        $this->assertContractLines($out, 'read-back');
    }

    public function testARootWithALineBreakCannotForgeAResultLine(): void
    {
        $root = "src\nRESULT ACCEPTED exit=0 diagnostics=0";
        [$status, $out] = $this->cliWithFake([$root], [$root . '/a.php' => self::SOURCE]);
        $this->assertSame(0, $status);
        $expected = "per-cs-kit check\nroots: src\\x0ARESULT ACCEPTED exit=0 diagnostics=0\nphp files captured: 1\nphp files examined: 1\nother files not examined: 0\nrequired checks executed: 8 of 8\nRESULT ACCEPTED exit=0 diagnostics=0\n";
        $this->assertSame(true, $expected === $out, 'the summary of the accepted run');
        [$status, $overlap] = $this->cliWithFake([$root, $root . '/sub'], [$root . '/a.php' => self::SOURCE]);
        $this->assertSame(2, $status);
        $this->assertContractLines($overlap, 'overlap');
        $this->assertSame(true, str_contains($overlap, 'ERROR ROOT_OVERLAP - The roots "src\\x0ARESULT ACCEPTED exit=0 diagnostics=0" and "src\\x0ARESULT ACCEPTED exit=0 diagnostics=0/sub" overlap,'), 'the standard output');
    }

    public function testAnEntryTheToolCreatedWithALineBreakInItsNameCannotForgeALine(): void
    {
        $name = "l\nRESULT ACCEPTED exit=0 diagnostics=0";
        $tool = 'if ($argv[1] === "list-files") { echo "\'./copy/src/a.php\'\n"; exit(0); } symlink("/etc/hosts", getcwd() . "/copy/l\nRESULT ACCEPTED exit=0 diagnostics=0"); exit(0);';
        [$status, $out] = $this->cli(['src'], ['src/a.php' => self::SOURCE], $tool);
        $this->assertSame(2, $status);
        $this->assertContractLines($out, 'tool-created entry');
        $this->assertSame(true, str_contains($out, 'ERROR STRATEGY_B_TREE_CHANGED l\\x0ARESULT ACCEPTED exit=0 diagnostics=0 The tool left a symbolic link in the copy.'), 'the standard output');
        $this->assertSame(false, str_contains($out, $name));
    }

    public function testAUsageErrorNamingAFileWithALineBreakStaysOneMessage(): void
    {
        [$status, $out, $err] = $this->cliWithFake(['src', "--records=nope\nper-cs-kit: forged"], ['src/a.php' => self::SOURCE]);
        $this->assertSame(2, $status);
        $this->assertSame(true, $out === '', 'a usage error prints no report');
        $this->assertSame(true, str_starts_with($err, 'per-cs-kit: The review records file "nope\\x0Aper-cs-kit: forged" cannot be read.' . "\n\n"), 'the standard error');
        $this->assertSame(1, substr_count($err, "\nper-cs-kit:") + (str_starts_with($err, 'per-cs-kit:') ? 1 : 0));
    }

    public function testTheNativeApplicationSendsTheToolDetailToTheStandardErrorNote(): void
    {
        $base = $this->temporaryDirectory();
        mkdir($base . '/src');
        file_put_contents($base . '/src/a.php', self::SOURCE);
        file_put_contents($base . '/tool.php', "<?php\nfwrite(STDERR, 'Cannot read ' . getcwd() . '/config.php'); exit(16);");
        $out = '';
        $err = '';
        $previous = getcwd();
        $this->assertTrue(chdir($base));
        try {
            $status = Application::native(
                static function (string $text) use (&$out): void {
                    $out .= $text;
                },
                static function (string $text) use (&$err): void {
                    $err .= $text;
                },
            )->run(['check', '--tool=' . $base . '/tool.php', 'src']);
        } finally {
            chdir($previous === false ? '/' : $previous);
        }
        $this->assertSame(2, $status);
        $this->assertSame(true, $this->failedReport() === $out, 'the report of the native run');
        $this->assertSame(1, preg_match('/^per-cs-kit: note \(not part of the report\): base tool \(list\) reported: Cannot read <workspace>\/config\.php$/m', $err), 'the standard error');
    }

    public function testOrdinaryFindingsKeepTheirPathsAndMessagesUnchanged(): void
    {
        [$status, $out] = $this->cliWithFake(['src'], ['src/a.php' => self::SOURCE, 'src/view.phtml' => '<?php echo 1;']);
        $this->assertSame(3, $status);
        $this->assertSame(true, str_contains($out, "UNRESOLVED PHP_SUFFIX_NOT_SELECTED src/view.phtml The name has a PHP-associated suffix but only `.php` is selected as PHP source, so this file was not examined.\n"), 'the standard output');
        $this->assertContractLines($out, 'ordinary');
    }

    public function testTwoDifferentPathsNeverPrintTheSameWhenOneHasALiteralEscapeAndTheOtherTheActualCharacter(): void
    {
        $directory = $this->temporaryDirectory();
        mkdir($directory . '/src');
        file_put_contents($directory . '/src/a.php', self::SOURCE);
        // Valid UTF-8 names only, so that every file system can hold them: the invalid-byte pair is proved by OneLineTest.
        file_put_contents($directory . '/src/c\\x0Ad.phtml', '<p>literal</p>');
        file_put_contents($directory . '/src/c' . "\n" . 'd.phtml', '<p>control</p>');
        file_put_contents($directory . '/src/s\\u{2028}t.phtml', '<p>literal</p>');
        file_put_contents($directory . '/src/s' . "\xe2\x80\xa8" . 't.phtml', '<p>separator</p>');
        file_put_contents($directory . '/tool', '');
        $out = '';
        $application = new Application(
            static function (string $text) use (&$out): void {
                $out .= $text;
            },
            static function (): void {},
            static fn(string $executable): FixerRunner => FakeFixerRunner::rewriting([]),
            new PhpSyntaxValidator(),
        );
        $previous = getcwd();
        $this->assertTrue(chdir($directory));
        try {
            $application->run(['check', '--tool=tool', 'src']);
        } finally {
            chdir($previous === false ? '/' : $previous);
        }

        $paths = [];
        foreach (explode("\n", $out) as $line) {
            if (preg_match('/^(?:UNRESOLVED|ERROR) (PHP_SUFFIX_NOT_SELECTED|ENTRY_NAME_REFUSED) (\S+) /', $line, $found) === 1) {
                $paths[] = $found[1] . ' ' . $found[2];
            }
        }
        $expected = ['ENTRY_NAME_REFUSED src/c\\x0Ad.phtml', 'PHP_SUFFIX_NOT_SELECTED src/c\\x5Cx0Ad.phtml', 'PHP_SUFFIX_NOT_SELECTED src/s\\x5Cu{2028}t.phtml', 'PHP_SUFFIX_NOT_SELECTED src/s\\u{2028}t.phtml'];
        sort($paths);
        sort($expected);
        $this->assertSame(true, $paths === $expected, 'the printed identities: ' . json_encode($paths));
        $this->assertSame(true, str_contains($out, 'ERROR ENTRY_NAME_REFUSED src/c\\x0Ad.phtml The entry name contains a control character.'), 'the refusal text');
    }
}
