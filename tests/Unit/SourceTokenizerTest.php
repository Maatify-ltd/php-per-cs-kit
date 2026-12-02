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
        $this->assertNotNull($outcome->source);
        $joined = implode('', array_map(static fn(\PhpToken $token): string => $token->text, $outcome->source->tokens));
        $this->assertSame($contents, $joined);
    }

    public function testSignificantTokensDropOnlyWhitespace(): void
    {
        $outcome = SourceTokenizer::parse(new SourceFile('a.php', "<?php\n// c\n\$a   =  'x  y';\n"));
        $this->assertNotNull($outcome->source);
        $texts = array_map(static fn(\PhpToken $token): string => $token->text, $outcome->source->significantTokens());
        $this->assertSame(["<?php\n", '// c', '$a', '=', "'x  y'", ';'], $texts);
    }

    public function testInvalidSyntaxIsAnErrorWithLine(): void
    {
        $outcome = SourceTokenizer::parse(new SourceFile('bad.php', "<?php\n\n\$x = ;\n"));
        $this->assertSame(null, $outcome->source);
        $this->assertNotNull($outcome->diagnostic);
        $this->assertSame(Outcome::Error, $outcome->diagnostic->outcome);
        $this->assertSame('PARSE_FAILURE', $outcome->diagnostic->code);
        $this->assertSame('bad.php', $outcome->diagnostic->path);
        $this->assertSame(3, $outcome->diagnostic->line);
    }

    public function testSyntaxNewerThanTheRunningPhpFailsExplicitly(): void
    {
        // The pipe operator needs PHP 8.5. On an older host the source must fail, never pass in silence.
        $outcome = SourceTokenizer::parse(new SourceFile('pipe.php', "<?php\n\$r = 'a' |> strtoupper(...);\n"));
        if ($outcome->source !== null) {
            return; // This host parses the operator (PHP 8.5 or newer): nothing to refuse.
        }
        $this->assertNotNull($outcome->diagnostic);
        $this->assertSame('PARSE_FAILURE', $outcome->diagnostic->code);
    }

    public function testTokenParseIsNotACompileCheck(): void
    {
        // Documented limit, pinned so nobody reads a successful parse as proof of valid source: the engine's grammar
        // parse accepts these, while `php -l` (full compilation) rejects them. The composed boundary must add the
        // real syntax validation (required check php-syntax-validation).
        $cases = [
            'break-outside-loop' => "<?php\nbreak;\n",
            'duplicate-parameter' => "<?php\nfunction f(\$a, \$a) {}\n",
        ];
        foreach ($cases as $name => $contents) {
            $outcome = SourceTokenizer::parse(new SourceFile("$name.php", $contents));
            if ($outcome->source === null) {
                $this->markSkipped("this PHP rejects $name at the grammar stage; the limit is not observable here");
            }
            $directory = $this->temporaryDirectory();
            file_put_contents("$directory/$name.php", $contents);
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg("$directory/$name.php") . ' 2>&1', $output, $status);
            $this->assertTrue($status !== 0, "php -l must reject $name although TOKEN_PARSE accepted it");
        }
    }
}
