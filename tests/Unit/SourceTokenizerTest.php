<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Source\SourceFile;
use Maatify\PerCsKit\Tests\TestCase;
use Maatify\PerCsKit\Token\SourceTokenizer;

/**
 * Controls for tokenization with the engine parser and for explicit parse-failure behavior.
 */
final class SourceTokenizerTest extends TestCase
{
    public function testTokenStreamIsLossless(): void
    {
        $contents = "<?php\n\n// c\n\$a = <<<EOT\n  x {\$y}\nEOT;\n?>\ntail";
        $outcome = SourceTokenizer::parse(new SourceFile('a.php', $contents));
        $this->assertTrue($outcome->source !== null);
        $joined = implode('', array_map(static fn(\PhpToken $token): string => $token->text, $outcome->source->tokens));
        $this->assertSame($contents, $joined);
    }

    public function testSignificantTokensDropOnlyWhitespace(): void
    {
        $outcome = SourceTokenizer::parse(new SourceFile('a.php', "<?php\n// c\n\$a   =  'x  y';\n"));
        $this->assertTrue($outcome->source !== null);
        $texts = array_map(static fn(\PhpToken $token): string => $token->text, $outcome->source->significantTokens());
        $this->assertSame(["<?php\n", '// c', '$a', '=', "'x  y'", ';'], $texts);
    }

    public function testInvalidSyntaxIsAnErrorWithLine(): void
    {
        $outcome = SourceTokenizer::parse(new SourceFile('bad.php', "<?php\n\n\$x = ;\n"));
        $this->assertSame(null, $outcome->source);
        $this->assertTrue($outcome->diagnostic !== null);
        $this->assertSame(Outcome::Error, $outcome->diagnostic->outcome);
        $this->assertSame('PARSE_FAILURE', $outcome->diagnostic->code);
        $this->assertSame('bad.php', $outcome->diagnostic->path);
        $this->assertSame(3, $outcome->diagnostic->line);
    }

    public function testSyntaxNewerThanTheRunningPhpFailsExplicitly(): void
    {
        // The pipe operator needs PHP 8.5. On an older host the source must fail, never pass in silence.
        $outcome = SourceTokenizer::parse(new SourceFile('pipe.php', "<?php\n\$r = 'a' |> strtoupper(...);\n"));
        if (PHP_VERSION_ID >= 80500) {
            $this->assertTrue($outcome->source !== null);

            return;
        }
        $this->assertSame('PARSE_FAILURE', $outcome->diagnostic?->code);
    }
}
