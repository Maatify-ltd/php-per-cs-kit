<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\CaseFlow\RecordLedger;
use Maatify\PerCsKit\Cli\ComposedVerification;
use Maatify\PerCsKit\Cli\PhpSyntaxValidator;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Source\SourceFile;
use Maatify\PerCsKit\StrategyB\FixerLane;
use Maatify\PerCsKit\StrategyB\ProcessFixerRunner;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * The public report is deterministic and one line per finding: what a failing tool says, and what the runner reads back,
 * must reach it without the random workspace path and without line breaks or control characters.
 */
final class ProcessFixerRunnerFailureTest extends TestCase
{
    private const SOURCE = "<?php\n\ndeclare(strict_types=1);\n";

    private function tool(string $body): string
    {
        $path = $this->temporaryDirectory() . '/tool.php';
        file_put_contents($path, "<?php\n" . $body);

        return $path;
    }

    private function message(string $tool): string
    {
        $result = (new ProcessFixerRunner($tool, 5))->run(FixerLane::ClassDefinition, [new SourceFile('a.php', self::SOURCE)]);
        $failure = $result->failure;
        $this->assertNotNull($failure);
        $this->assertSame(Outcome::Error, $failure->outcome);

        return $failure->message;
    }

    public function testTheSameCauseGivesTheSameOneLineMessageWithoutTheRandomWorkspacePath(): void
    {
        $tool = $this->tool('fwrite(STDERR, "Cannot read configuration " . getcwd() . "/config.php\nsecond line\twith a tab\r\nthird\n"); exit(16);');
        $first = $this->message($tool);
        $second = $this->message($tool);
        $this->assertSame($first, $second);
        $this->assertSame('The base tool (list) ended with exit status 16 (configuration error). Cannot read configuration <workspace>/config.php second line with a tab third', $first);
    }

    public function testNoPathOfTheWorkspaceSurvivesInAnyRepresentationOfIt(): void
    {
        // The tool may print the path in any spelling: the working directory, its real path, in quotes or after a colon.
        $tool = $this->tool('$c = getcwd(); fwrite(STDERR, "in \'" . $c . "/copy\' and (" . realpath($c) . "/fix.err): " . dirname($c) . "/x\n"); exit(1);');
        $message = $this->message($tool);
        $this->assertTrue(!str_contains($message, 'per-cs-kit-lane-'), $message);
        $this->assertTrue(str_contains($message, "in '<workspace>/copy' and (<workspace>/fix.err):"), $message);
        $this->assertSame($message, $this->message($tool));
    }

    public function testControlCharactersAreDroppedFromValidText(): void
    {
        $message = $this->message($this->tool('fwrite(STDERR, "caf\xc3\xa9 \x1b[31mred\x1b[0m\x00\x07 done\x7f\n"); exit(64);'));
        $this->assertSame('The base tool (list) ended with exit status 64 (exception within the tool). café [31mred[0m done', $message);
    }

    public function testInvalidBytesNeverReachTheReport(): void
    {
        $message = $this->message($this->tool('fwrite(STDERR, "bad \xff\xfe bytes\n"); exit(64);'));
        $this->assertSame(0, preg_match('/[\x00-\x1F\x7F]/', $message), 'no control character');
        $this->assertSame(1, preg_match('//u', $message), 'valid UTF-8');
        $this->assertSame('The base tool (list) ended with exit status 64 (exception within the tool). bad ?? bytes', $message);
    }

    public function testTheContextStaysBoundedAndTheStableReasonIsKept(): void
    {
        $tool = $this->tool('fwrite(STDERR, str_repeat("x", 5000)); exit(1);');
        $message = $this->message($tool);
        $prefix = 'The base tool (list) ended with exit status 1 (general error). ';
        $this->assertTrue(str_starts_with($message, $prefix));
        $this->assertSame(400, strlen($message) - strlen($prefix));
        $quiet = $this->message($this->tool('exit(32);'));
        $this->assertSame('The base tool (list) ended with exit status 32 (fixer configuration error).', $quiet);
    }

    public function testAReadBackFailureDoesNotCarryTheWorkspacePath(): void
    {
        $this->requireNonRoot();
        $tool = $this->tool('if ($argv[1] === "list-files") { echo "\'./copy/a.php\'\n"; exit(0); } $c = getcwd(); mkdir($c . "/copy/locked"); chmod($c . "/copy/locked", 0); exit(0);');
        $result = (new ProcessFixerRunner($tool, 5))->run(FixerLane::ClassDefinition, [new SourceFile('a.php', self::SOURCE)]);
        $failure = $result->failure;
        $this->assertNotNull($failure);
        $this->assertSame('STRATEGY_B_TREE_UNREADABLE', $failure->code);
        $this->assertTrue(!str_contains($failure->message, 'per-cs-kit-lane-'), $failure->message);
        $this->assertSame(0, preg_match('/[\x00-\x1F\x7F]/', $failure->message));
        $again = (new ProcessFixerRunner($tool, 5))->run(FixerLane::ClassDefinition, [new SourceFile('a.php', self::SOURCE)]);
        $this->assertSame($failure->message, $again->failure?->message);
    }

    public function testTheWholeRenderedReportOfTwoRunsIsIdentical(): void
    {
        $directory = $this->temporaryDirectory();
        mkdir($directory . '/src');
        file_put_contents($directory . '/src/a.php', self::SOURCE);
        $tool = $this->tool('fwrite(STDERR, "Cannot read configuration " . getcwd() . "/config.php\nsecond line\n"); exit(16);');
        $previous = getcwd();
        $this->assertTrue(chdir($directory));
        try {
            $renders = [];
            foreach ([1, 2] as $_) {
                $run = (new ComposedVerification(new ProcessFixerRunner($tool, 5), new PhpSyntaxValidator()))->run(['src'], RecordLedger::none());
                $renders[] = $run->report->render();
            }
        } finally {
            chdir($previous === false ? '/' : $previous);
        }
        $this->assertSame(true, $renders[0] === $renders[1], 'the report of two runs is identical');
        $this->assertTrue(str_contains($renders[0], 'ERROR STRATEGY_B_TOOL_FAILED'), 'the failure is reported');
        $this->assertTrue(!str_contains($renders[0], 'per-cs-kit-lane-'), 'no workspace path in the report');
        foreach (explode("\n", rtrim($renders[0], "\n")) as $line) {
            $this->assertSame(1, preg_match('/^(UNRESOLVED|ERROR|VIOLATION|RESULT) /', $line), 'one line per finding: ' . $line);
        }
        $this->assertTrue(str_contains($renders[0], 'Cannot read configuration <workspace>/config.php second line'), 'the context is sanitised');
    }
}
