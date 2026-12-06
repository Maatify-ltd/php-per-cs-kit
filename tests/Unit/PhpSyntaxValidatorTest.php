<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Cli\PhpSyntaxValidator;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Source\SourceFile;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * The real syntax validation judges the exact bytes with PHP itself, and only a judgment by PHP counts as completed.
 */
final class PhpSyntaxValidatorTest extends TestCase
{
    /**
     * @return list<string>
     */
    private function codes(PhpSyntaxValidator $validator, SourceFile ...$files): array
    {
        return array_map(static fn($d): string => $d->code . '@' . $d->path . ':' . $d->line, $validator->validate(array_values($files))->diagnostics);
    }

    public function testASourceThatCompilesIsAcceptedWithoutAFinding(): void
    {
        $result = (new PhpSyntaxValidator())->validate([new SourceFile('a.php', "<?php\n\$x = 1;\n")]);
        $this->assertSame([], $result->diagnostics);
        $this->assertTrue($result->completed);
    }

    public function testTheTwoSourcesThatTheTokenParserAcceptsButCompilationRejectsAreErrors(): void
    {
        // P4-01 witnesses: TOKEN_PARSE accepts `break;` outside a loop and a duplicate parameter name.
        $validator = new PhpSyntaxValidator();
        $this->assertSame(['PHP_SYNTAX_INVALID@b.php:2'], $this->codes($validator, new SourceFile('b.php', "<?php\nbreak;\n")));
        $this->assertSame(['PHP_SYNTAX_INVALID@d.php:2'], $this->codes($validator, new SourceFile('d.php', "<?php\nfunction f(\$a, \$a) {}\n")));
        $result = $validator->validate([new SourceFile('b.php', "<?php\nbreak;\n")]);
        $this->assertSame(Outcome::Error, $result->diagnostics[0]->outcome);
        $this->assertTrue($result->completed, 'a rejected source is a judgment by PHP');
    }

    public function testAGrammarErrorIsAnErrorAndEveryOtherFileIsStillJudged(): void
    {
        $codes = $this->codes(new PhpSyntaxValidator(), new SourceFile('a.php', "<?php\n\$x = (;\n"), new SourceFile('b.php', "<?php\n\$y = 1;\n"), new SourceFile('c.php', "<?php\nbreak;\n"));
        $this->assertSame(['PHP_SYNTAX_INVALID@a.php:2', 'PHP_SYNTAX_INVALID@c.php:2'], $codes);
    }

    public function testTheExactBytesAreJudgedIncludingInlineHtmlAndNoTrailingNewline(): void
    {
        $validator = new PhpSyntaxValidator();
        $this->assertSame([], $this->codes($validator, new SourceFile('t.php', "<h1>x</h1>\n<?php echo 1; ?>\r\n<p>y</p>"), new SourceFile('e.php', '')));
        $big = "<?php\n" . str_repeat("\$a = 1;\n", 60000);
        $this->assertSame([], $this->codes($validator, new SourceFile('big.php', $big)));
    }

    public function testAPhpThatCannotBeStartedIsAFailureOfTheValidationNotAPass(): void
    {
        $result = (new PhpSyntaxValidator('/nonexistent/per-cs-kit-php'))->validate([new SourceFile('a.php', "<?php\n")]);
        $this->assertSame(['SYNTAX_TOOL_FAILURE'], array_map(static fn($d): string => $d->code, $result->diagnostics));
        $this->assertSame(false, $result->completed);
    }

    public function testAnAnswerThatIsNotRecognisedIsNotAPassEvenWithExitStatusZero(): void
    {
        $result = (new PhpSyntaxValidator($this->script("#!/bin/sh\ncat >/dev/null\necho fine\nexit 0\n")))->validate([new SourceFile('a.php', "<?php\n")]);
        $this->assertSame(['SYNTAX_TOOL_FAILURE'], array_map(static fn($d): string => $d->code, $result->diagnostics));
        $this->assertSame(false, $result->completed);
        $failing = (new PhpSyntaxValidator($this->script("#!/bin/sh\ncat >/dev/null\nexit 3\n")))->validate([new SourceFile('a.php', "<?php\n")]);
        $this->assertSame(false, $failing->completed);
        // The words of success with a failing status, and the words of a rejection with a status other than PHP's, are not judgments.
        $contradiction = (new PhpSyntaxValidator($this->script("#!/bin/sh\ncat >/dev/null\necho 'No syntax errors detected in Standard input code'\nexit 3\n")))->validate([new SourceFile('a.php', "<?php\n")]);
        $this->assertSame(['SYNTAX_TOOL_FAILURE'], array_map(static fn($d): string => $d->code, $contradiction->diagnostics));
        $other = (new PhpSyntaxValidator($this->script("#!/bin/sh\ncat >/dev/null\necho 'Parse error: x in Standard input code on line 2'\nexit 1\n")))->validate([new SourceFile('a.php', "<?php\n")]);
        $this->assertSame(['SYNTAX_TOOL_FAILURE'], array_map(static fn($d): string => $d->code, $other->diagnostics));
    }

    public function testAProcessThatExceedsItsTimeIsAFailureNotAPass(): void
    {
        $result = (new PhpSyntaxValidator($this->script("#!/bin/sh\nsleep 30\n"), 1))->validate([new SourceFile('a.php', "<?php\n")]);
        $this->assertSame(['SYNTAX_TOOL_FAILURE'], array_map(static fn($d): string => $d->code, $result->diagnostics));
        $this->assertSame(false, $result->completed);
    }

    private function script(string $contents): string
    {
        $path = $this->temporaryDirectory() . '/php';
        file_put_contents($path, $contents);
        chmod($path, 0700);

        return $path;
    }
}
