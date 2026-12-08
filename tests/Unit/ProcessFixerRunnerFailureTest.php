<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Source\SourceFile;
use Maatify\PerCsKit\StrategyB\FixerLane;
use Maatify\PerCsKit\StrategyB\ProcessFixerRunner;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * A failing tool gives a stable finding (the code, the status and its meaning); what the tool or the file system said is
 * volatile and goes to a separate note, with the exact workspace path named and the line escaped and bounded.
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

    /**
     * @return array{string, list<string>} The finding's message and the notes.
     */
    private function failure(string $tool, ?string $workspaceRoot = null): array
    {
        $notes = [];
        $notice = static function (string $note) use (&$notes): void {
            $notes[] = $note;
        };
        $result = (new ProcessFixerRunner($tool, 5, $workspaceRoot, PHP_BINARY, $notice))->run(FixerLane::ClassDefinition, [new SourceFile('a.php', self::SOURCE)]);
        $failure = $result->failure;
        $this->assertNotNull($failure);
        $this->assertSame(Outcome::Error, $failure->outcome);

        return [$failure->message, $notes];
    }

    public function testTheFindingIsTheStableReasonAndTheDetailIsASeparateNote(): void
    {
        $tool = $this->tool('usleep(random_int(1000, 20000)); fwrite(STDERR, "took " . microtime(true) . "s: Cannot read configuration " . getcwd() . "/config.php\nsecond line\twith a tab\r\nthird\n"); exit(16);');
        [$first, $firstNotes] = $this->failure($tool);
        [$second, $secondNotes] = $this->failure($tool);
        $this->assertSame('The base tool (list) ended with exit status 16 (configuration error).', $first);
        $this->assertSame($first, $second);
        $this->assertSame(1, count($firstNotes));
        $this->assertSame(1, preg_match('/\Aper-cs-kit: note \(not part of the report\): base tool \(list\) reported: took [0-9.]+s: Cannot read configuration <workspace>\/config\.php\\\\x0Asecond line\\\\x09with a tab\\\\x0D\\\\x0Athird\n\z/', $firstNotes[0]), $firstNotes[0]);
        $this->assertSame(1, count($secondNotes));
    }

    public function testTheExactWorkspacePathIsNamedWhateverItContains(): void
    {
        // A parent with a space defeated a guess from the shape of the path; the path the runner chose is known and replaced.
        $parent = $this->temporaryDirectory() . '/a parent (with) \'quotes\'';
        mkdir($parent);
        [, $notes] = $this->failure($this->tool('$c = getcwd(); fwrite(STDERR, "in " . $c . "/copy and " . realpath($c) . "/fix.err done"); exit(1);'), $parent);
        $this->assertSame(true, str_ends_with($notes[0], "reported: in <workspace>/copy and <workspace>/fix.err done\n"), $notes[0]);
        $this->assertSame(true, !str_contains($notes[0], 'a parent'), $notes[0]);
    }

    public function testAnUnrelatedPathThatLooksLikeAWorkspaceIsNotRewritten(): void
    {
        [, $notes] = $this->failure($this->tool('fwrite(STDERR, "see src/per-cs-kit-lane-0123456789abcdef/file.php"); exit(1);'));
        $this->assertSame(true, str_ends_with($notes[0], "reported: see src/per-cs-kit-lane-0123456789abcdef/file.php\n"), $notes[0]);
    }

    public function testWithoutANoticeTheFindingIsTheSame(): void
    {
        $tool = $this->tool('fwrite(STDERR, "detail"); exit(32);');
        $result = (new ProcessFixerRunner($tool, 5))->run(FixerLane::ClassDefinition, [new SourceFile('a.php', self::SOURCE)]);
        $failure = $result->failure;
        $this->assertNotNull($failure);
        $this->assertSame('The base tool (list) ended with exit status 32 (fixer configuration error).', $failure->message);
        [$message] = $this->failure($tool);
        $this->assertSame($failure->message, $message);
    }

    public function testTheNoteIsBoundedWithoutDamagingValidText(): void
    {
        [, $notes] = $this->failure($this->tool('fwrite(STDERR, str_repeat("\xc3\xa9", 1000)); exit(1);'));
        $detail = substr($notes[0], strlen('per-cs-kit: note (not part of the report): base tool (list) reported: '), -1);
        $this->assertSame(1, preg_match('//u', $detail), 'valid UTF-8');
        $this->assertSame(400, strlen($detail));
        $this->assertSame(str_repeat("\xc3\xa9", 200), $detail);
        [, $odd] = $this->failure($this->tool('fwrite(STDERR, "x" . str_repeat("\xc3\xa9", 1000)); exit(1);'));
        $oddDetail = substr($odd[0], strlen('per-cs-kit: note (not part of the report): base tool (list) reported: '), -1);
        $this->assertSame(1, preg_match('//u', $oddDetail), 'the cut falls back to a character boundary');
        $this->assertSame(399, strlen($oddDetail));
    }

    public function testAReadBackFailureHasAStableFindingAndItsDetailInTheNote(): void
    {
        $this->requireNonRoot();
        $tool = $this->tool('if ($argv[1] === "list-files") { echo "\'./copy/a.php\'\n"; exit(0); } $c = getcwd(); mkdir($c . "/copy/locked"); chmod($c . "/copy/locked", 0); exit(0);');
        [$message, $notes] = $this->failure($tool);
        $this->assertSame('The rewritten tree cannot be read.', $message);
        $this->assertSame(1, count($notes));
        // The wording of the exception differs between PHP versions (some name the path, some do not): only its cause is asserted.
        $this->assertSame(true, str_contains($notes[0], 'Permission denied'), $notes[0]);
        $this->assertSame(true, !str_contains($notes[0], 'per-cs-kit-lane-'), $notes[0]);
    }
}
