<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Tests\TestCase;
use Maatify\PerCsKit\Token\ComparisonStatus;
use Maatify\PerCsKit\Token\TokenComparison;

/**
 * Controls for exact non-whitespace token comparison, including the cases that the Phase 3 prototype got wrong.
 */
final class TokenComparisonTest extends TestCase
{
    public function testWhitespaceOnlyEditsAreEqual(): void
    {
        $before = "<?php\n\$x = foo(\n    1,\n\n    2\n);\n";
        $after = "<?php\n\$x = foo(1, 2);\n";
        $this->assertSame(ComparisonStatus::Equal, TokenComparison::compare($before, $after)->status);
    }

    public function testIdenticalSourcesAreEqual(): void
    {
        $source = "<?php\nfunction f(): int { return 1; }\n";
        $this->assertTrue(TokenComparison::compare($source, $source)->isEqual());
    }

    public function testJoinInsideMultiLineStringLiteralIsDifferent(): void
    {
        // The Phase 3 prototype accepted this join (known-limitations witness 1): it changes the literal's bytes.
        $before = "<?php\n\$x = 'a\n    b';\n";
        $after = "<?php\n\$x = 'a b';\n";
        $result = TokenComparison::compare($before, $after);
        $this->assertSame(ComparisonStatus::Different, $result->status);
        $this->assertSame('T_CONSTANT_ENCAPSED_STRING', explode(' ', $result->before)[0]);
    }

    public function testWhitespaceInsideQuotedStringIsDifferent(): void
    {
        $result = TokenComparison::compare("<?php\n\$x = 'a  b';\n", "<?php\n\$x = 'a b';\n");
        $this->assertSame(ComparisonStatus::Different, $result->status);
    }

    public function testHeredocBodyChangeIsDifferent(): void
    {
        $before = "<?php\n\$x = <<<EOT\n  line one\n  line two\nEOT;\n";
        $after = "<?php\n\$x = <<<EOT\n  line one line two\nEOT;\n";
        $this->assertSame(ComparisonStatus::Different, TokenComparison::compare($before, $after)->status);
    }

    public function testNowdocBodyChangeIsDifferent(): void
    {
        $before = "<?php\n\$x = <<<'EOT'\nalpha  beta\nEOT;\n";
        $after = "<?php\n\$x = <<<'EOT'\nalpha beta\nEOT;\n";
        $this->assertSame(ComparisonStatus::Different, TokenComparison::compare($before, $after)->status);
    }

    public function testHeredocClosingIndentationChangeIsDifferent(): void
    {
        $before = "<?php\n\$x = <<<EOT\n    body\n    EOT;\n";
        $after = "<?php\n\$x = <<<EOT\n    body\n  EOT;\n";
        $this->assertSame(ComparisonStatus::Different, TokenComparison::compare($before, $after)->status);
    }

    public function testNumericFusionIsDifferent(): void
    {
        // `1 . 2` concatenates two integers; `1.2` is one float. A whitespace-normalised comparison accepts this.
        $this->assertSame(
            ComparisonStatus::Different,
            TokenComparison::compare("<?php\n\$x = 1 . 2;\n", "<?php\n\$x = 1.2;\n")->status,
        );
    }

    public function testKeywordFusionIsDifferent(): void
    {
        $this->assertSame(
            ComparisonStatus::Different,
            TokenComparison::compare("<?php\n\$x = new Foo();\n", "<?php\n\$x = newFoo();\n")->status,
        );
    }

    public function testChangedCommentTextIsDifferent(): void
    {
        $this->assertSame(
            ComparisonStatus::Different,
            TokenComparison::compare("<?php\n// no break\nfoo();\n", "<?php\n// no  break\nfoo();\n")->status,
        );
    }

    public function testJoiningCodeAfterLineCommentIsDifferent(): void
    {
        // Removing the newline after a line comment turns the next statement into comment text.
        $result = TokenComparison::compare("<?php\n// note\nfoo();\n", "<?php\n// note foo();\n");
        $this->assertSame(ComparisonStatus::Different, $result->status);
    }

    public function testTokenAddedOrRemovedIsDifferent(): void
    {
        $this->assertSame(
            ComparisonStatus::Different,
            TokenComparison::compare("<?php\nfoo();\n", "<?php\nfoo();\nbar();\n")->status,
        );
        $this->assertSame(
            ComparisonStatus::Different,
            TokenComparison::compare("<?php\nfoo();\nbar();\n", "<?php\nfoo();\n")->status,
        );
    }

    public function testInlineHtmlWhitespaceIsDifferent(): void
    {
        $this->assertSame(
            ComparisonStatus::Different,
            TokenComparison::compare("<p>  </p>\n<?php foo();\n", "<p> </p>\n<?php foo();\n")->status,
        );
    }

    public function testUnparsableSourceIsNeverEqual(): void
    {
        $result = TokenComparison::compare("<?php\n\$x = ;\n", "<?php\n\$x = ;\n");
        $this->assertSame(ComparisonStatus::Unparsable, $result->status);
        $this->assertTrue(!$result->isEqual());
    }
}
