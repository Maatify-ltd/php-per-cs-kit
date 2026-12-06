<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\RequiredChecks;
use Maatify\PerCsKit\Supplemental\SupplementalChecker;
use Maatify\PerCsKit\Tests\TestCase;
use Maatify\PerCsKit\Token\ParsedSource;
use Maatify\PerCsKit\Token\SourceTokenizer;

/**
 * Behavior of the supplemental PER-CS 3.1 checks: pipe spacing, placement and indent, anonymous class attributes and
 * the `yield from` array. Codes are written `V:` (violation), `U:` (unresolved) or `E:` (tokenizer error).
 *
 * The pipe operator parses only on PHP 8.5 and newer. On an older host a pipe source never reaches the checker: the
 * tokenizer reports PARSE_FAILURE, which each pipe test asserts explicitly instead of skipping.
 */
final class SupplementalChecksTest extends TestCase
{
    private const string HEADER = "<?php\n\ndeclare(strict_types=1);\n\n";

    public function testTheCheckIdIsTheSupplementalBaselineGapsCheck(): void
    {
        $this->assertSame(RequiredChecks::SUPPLEMENTAL_BASELINE_GAPS, SupplementalChecker::CHECK_ID);
        $this->assertSame([], SupplementalChecker::verify([]));
    }

    // ---- pipe: spacing (6.2) ----

    public function testPipeSpacingNeedsWhitespaceOnBothSides(): void
    {
        $this->assertPipe(['V:PIPE_SPACING'], "\$r = 'v'|>strtoupper(...);");
        $this->assertPipe(['V:PIPE_SPACING'], "\$r = \$s |>f(...);");
        $this->assertPipe(['V:PIPE_SPACING'], "\$r = \$s|> f(...);");
        $this->assertPipe(['V:PIPE_SPACING'], "\$r = \$s /* c */|> f(...);");
        $this->assertPipe(['V:PIPE_SPACING'], "\$r = \$s |>/* c */ f(...);");
        $this->assertPipe([], "\$r = 'v' |> strtoupper(...) |> trim(...);");
        $this->assertPipe([], "\$r = \$s /* c */ |> /* d */ f(...);");
    }

    public function testEveryPipeOfAChainIsExaminedAndOnlyTheBadOneIsReported(): void
    {
        $found = $this->diagnose("\$r = \$s |> a(...)|> b(...) |> c(...);");
        $this->assertPipeLines(['V:PIPE_SPACING'], [5], $found);
    }

    // ---- pipe: placement (6.4) ----

    public function testALineBreakAfterThePipeIsATrailingPlacement(): void
    {
        $this->assertPipe(['V:PIPE_TRAILING_PLACEMENT'], "\$r = 'v' |>\n    strtoupper(...);");
        $this->assertPipe(['V:PIPE_TRAILING_PLACEMENT'], "\$r = \$s |> // note\n    f(...);");
        $this->assertPipe(['V:PIPE_TRAILING_PLACEMENT'], "\$r = \$s |> /* a\n    b */ f(...);");
        $this->assertPipe([], "\$r = 'v'\n    |> strtoupper(...)\n    |> trim(...);");
    }

    public function testALineBreakInsideACommentBeforeThePipeRequiresALeadingPipe(): void
    {
        $this->assertPipe(['V:PIPE_LEADING_PLACEMENT'], "\$r = \$source /* Normalize the value.\n    End of note. */ |> trim(...);");
        $this->assertPipe([], "\$r = \$source /* Normalize the value.\n    End of note. */\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_LEADING_PLACEMENT'], "\$r = \$source /* a\n b */ /* c */ |> trim(...);");
        $this->assertPipe([], "\$r = \$source /* one line */ |> trim(...);");
        $this->assertPipe([], "\$r = \$source // note\n    |> trim(...);");
    }

    // ---- pipe: continuation indent (6.4) ----

    public function testTheContinuationIndentIsMeasuredFromTheStatementStart(): void
    {
        $this->assertPipe([], "\$r = \$provider\n    ->value()\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = \$provider\n    ->value()\n        |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = \$provider\n    ->value()\n|> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = \$provider\n\t|> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = \$provider\n  |> trim(...);");
        $this->assertPipe([], "\$r = \$provider\n\n    |> trim(...);");
        $this->assertPipe([], "\$a = \$b\n    /* stage */\n    |> /* prepare */ trim(...);");
    }

    public function testEachPipeOfALongChainIsIndentedAndOnlyTheWrongOneIsReported(): void
    {
        $found = $this->diagnose("\$r = \$s\n    |> a(...)\n        |> b(...)\n    |> c(...);");
        $this->assertPipeLines(['V:PIPE_CONTINUATION_INDENT'], [7], $found);
        $this->assertPipe([], "\$r = \$s\n    |> a(...)\n    |> b(...)\n    |> c(...)\n    |> d(...);");
        $this->assertPipe([], "\$r = \$s |> a(...)\n    |> b(...)\n    |> c(...);");
    }

    public function testTheIndentIsRelativeToTheExpressionStartInsideBlocks(): void
    {
        $closure = "\$f = function (string \$s): string {\n    return \$s\n        |> trim(...)\n        |> strtoupper(...);\n};";
        $this->assertPipe([], $closure);
        $wrong = "\$f = function (string \$s): string {\n    return \$s\n    |> trim(...);\n};";
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], $wrong);
        $method = "final class Piped\n{\n    public function run(string \$s): string\n    {\n        return \$s\n            |> trim(...);\n    }\n}";
        $this->assertPipe([], $method);
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], str_replace("\n            |>", "\n        |>", $method));
    }

    public function testAStatementAfterABlockStartsFreshAndALabelEndsAtItsColon(): void
    {
        $this->assertPipe([], "if (\$x) {\n    \$y = 1;\n}\n\$r = \$s\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "if (\$x) {\n    \$y = 1;\n}\n\$r = \$s\n        |> trim(...);");
        $this->assertPipe([], "if (\$x) {\n    \$y = 1;\n} else {\n    \$y = 2;\n}\n\$r = \$s\n    |> trim(...);");
        $this->assertPipe([], "switch (\$x) {\n    case 1:\n        \$r = \$s\n            |> trim(...);\n        break;\n}");
        $this->assertPipe([], "switch (\$x) {\n    case \$a ? 1 : 2:\n        \$r = \$s\n            |> trim(...);\n        break;\n}");
        $this->assertPipe([], "switch (\$x) {\n    default:\n        \$r = \$s\n            |> trim(...);\n}");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "switch (\$x) {\n    case 1:\n        \$r = \$s\n        |> trim(...);\n        break;\n}");
    }

    public function testABlockOperandContinuesTheExpressionOfThePipe(): void
    {
        $this->assertPipe([], "\$r = function () {\n    return 1;\n}\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = function () {\n    return 1;\n}\n        |> trim(...);");
        $this->assertPipe([], "\$r = function (): string {\n    return 'a';\n}\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = function (): string {\n    return 'a';\n}\n        |> trim(...);");
        $this->assertPipe([], "\$r = function () use (\$a): string {\n    return \$a;\n}\n    |> trim(...);");
        $this->assertPipe([], "\$r = fn(): string => 'a'\n    |> trim(...);");
        $this->assertPipe([], "\$r = match (\$k) {\n    1 => 'a',\n    default => 'b',\n}\n    |> strtoupper(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = match (\$k) {\n    1 => 'a',\n    default => 'b',\n}\n        |> strtoupper(...);");
        $this->assertPipe([], "\$r = foo(\n    \$a,\n    \$b,\n)\n    |> trim(...);");
        $this->assertPipe([], "\$r = \"x {\$a} y\"\n    |> trim(...);");
    }

    public function testAPipeInsideCallArgumentsIsIndentedFromTheArgumentLine(): void
    {
        $this->assertPipe([], "\$r = foo(\n    \$a\n        |> trim(...),\n    \$b\n        |> strtoupper(...),\n);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = foo(\n    \$a\n    |> trim(...),\n);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = foo(\n    \$a\n            |> trim(...),\n);");
        $this->assertPipe([], "\$a = pair(\n    first: \$input\n        |> trim(...),\n    second: \$other |> trim(...),\n)\n    |> strtoupper(...);");
        $this->assertPipe([], "\$r = foo(\n    \$first |> trim(...),\n    \$second\n        |> trim(...)\n        |> strtoupper(...),\n);");
    }

    public function testAPipeInsideAnArrayElementIsIndentedFromTheElementLine(): void
    {
        $this->assertPipe([], "\$r = [\n    \$a\n        |> trim(...),\n    'k' => \$b\n        |> trim(...),\n];");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = [\n    \$a\n    |> trim(...),\n];");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = [\n    'k' => \$b\n    |> trim(...),\n];");
    }

    public function testAPipeInsideAMatchArmIsIndentedFromTheArmLine(): void
    {
        $this->assertPipe([], "\$r = match (\$k) {\n    1 => \$s\n        |> trim(...),\n    default => \$s,\n};");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = match (\$k) {\n    1 => \$s\n    |> trim(...),\n    default => \$s,\n};");
        $this->assertPipe([], "\$r = match (\$k) {\n    1, 2 => \$s\n        |> trim(...)\n        |> strtoupper(...),\n    default => \$s,\n};");
    }

    public function testAPipeInAnArrowFunctionBodyIsIndentedFromTheLineOfItsBody(): void
    {
        $this->assertPipe([], "\$f = fn(string \$s) => \$s\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$f = fn(string \$s) => \$s\n        |> trim(...);");
        $this->assertPipe([], "\$r = array_map(\n    fn(string \$s) => \$s\n        |> trim(...),\n    \$items,\n);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = array_map(\n    fn(string \$s) => \$s\n    |> trim(...),\n    \$items,\n);");
    }

    public function testAFlatStatementIsContinuedFromItsOwnStartWhateverItsOperators(): void
    {
        $this->assertPipe([], "\$ok = \$first\n    === \$other\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$ok = \$first\n    === \$other\n        |> trim(...);");
        $this->assertPipe([], "\$a = \$b\n    . ' suffix'\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$a = \$b\n    . ' suffix'\n        |> trim(...);");
        $this->assertPipe([], "\$value = \$condition\n    ? \$first |> trim(...)\n    : \$second\n    |> trim(...)\n    |> strtoupper(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT', 'V:PIPE_CONTINUATION_INDENT'], "\$value = \$condition\n    ? \$first |> trim(...)\n    : \$second\n        |> trim(...)\n        |> strtoupper(...);");
        $this->assertPipe([], "\$value = \$first |> trim(...)\n    ?? \$second\n    |> trim(...)\n    |> strtoupper(...);");
        $this->assertPipe([], "\$value = \$a\n    && \$b\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$value = \$a\n    && \$b\n        |> trim(...);");
        $this->assertPipe([], "return \$a\n    === \$b\n    |> trim(...);");
        $this->assertPipe([], "\$r = \$a ?: \$b\n    |> trim(...);");
    }

    public function testASubExpressionInsideANestedContextIsContinuedFromThatContext(): void
    {
        $this->assertPipe([], "\$r = foo(\n    \$a\n        === \$b\n        |> trim(...),\n);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = foo(\n    \$a\n        === \$b\n    |> trim(...),\n);");
        $this->assertPipe([], "\$r = [\n    'k' => \$a\n        ?? \$b\n        |> trim(...),\n];");
        $this->assertPipe([], "\$r = foo(\n    flag: \$a\n        ? \$b\n        : \$c\n        |> trim(...),\n);");
        $this->assertPipe([], "switch (\$x) {\n    case \$a ? 1 : 2:\n        \$r = \$s\n            === \$t\n            |> trim(...);\n        break;\n}");
    }

    public function testEveryOperatorOfAFlatStatementKeepsTheStatementReference(): void
    {
        $this->assertPipe([], "\$r =\n    \$provider\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r =\n    \$provider\n        |> trim(...);");
        $this->assertPipe([], "\$r = [\n    'k' =>\n        \$v\n            |> trim(...),\n];");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = [\n    'k' =>\n        \$v\n        |> trim(...),\n];");
        $this->assertPipe([], "foo(\$a,\n    \$b\n        |> trim(...));");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "foo(\$a,\n    \$b\n    |> trim(...));");
        $this->assertPipe([], "if (\$x) {\n        foo();\n    \$s\n        |> trim(...);\n}");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "if (\$x) {\n        foo();\n    \$s\n    |> trim(...);\n}");
        foreach (['|', '^', '&', '<', '>', '<=', '>=', '==', '!=', '!==', '<=>', '&&', '||', '??', 'and', 'or', 'xor', '+=', '.=', '??='] as $operator) {
            $this->assertPipe([], "\$r = \$a\n    $operator \$b\n    |> trim(...);");
            $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = \$a\n    $operator \$b\n        |> trim(...);");
        }
        foreach (['+', '-', '*', '/', '.', '<<', '>>', 'instanceof'] as $operator) {
            $this->assertPipe([], "\$r = \$a\n    $operator \$b\n    |> trim(...);");
            $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$r = \$a\n    $operator \$b\n        |> trim(...);");
        }
    }

    public function testStatementKeywordsAndBracelessBodiesBeginTheExpression(): void
    {
        $this->assertPipe([], "function f(string \$s): string\n{\n    return \$s\n        |> trim(...);\n}");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "function f(string \$s): string\n{\n    return \$s\n    |> trim(...);\n}");
        $this->assertPipe([], "echo \$s\n    |> trim(...);");
        $this->assertPipe([], "if (\$x)\n    \$r = \$s\n        |> trim(...);");
        $this->assertPipe([], "if (\$x)\n    foo(\$s)\n        |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "if (\$x)\n    foo(\$s)\n    |> trim(...);");
        $this->assertPipe([], "foreach (\$items as \$item)\n    echo \$item\n        |> trim(...);");
        $this->assertPipe([], "if (\$x) {\n    foo();\n} else\n    foo(\$s)\n        |> trim(...);");
    }

    public function testTheFirstStatementOfARegionIsAReferenceWithoutAnyHeaderBlock(): void
    {
        $this->assertPipeSource([], "<?php\n\n\$result = \$source\n    |> trim(...);\n");
        $this->assertPipeSource(['V:PIPE_CONTINUATION_INDENT'], "<?php\n\n\$result = \$source\n        |> trim(...);\n");
        $this->assertPipeSource([], "<?php\n\$result = \$source\n    === \$other\n    |> trim(...);\n");
        $this->assertPipeSource([], "<?php\n\n\$result = \$input\n    |> trim(...)\n    |> strtoupper(...);\n");
        $this->assertPipeSource([], "<?php\n\ndeclare(strict_types=1);\n\n\$result = \$source\n    |> trim(...);\n");
        $this->assertPipeSource(['V:PIPE_CONTINUATION_INDENT'], "<?php\n\ndeclare(strict_types=1);\n\n\$result = \$source\n        |> trim(...);\n");
        $this->assertPipeSource([], "<?php\n    \$deep = 1;\n?>\n<p>text</p>\n<?php\n\$result = \$source\n    |> trim(...);\n");
        $this->assertPipeSource(['V:PIPE_CONTINUATION_INDENT'], "<?php\n    \$deep = 1;\n?>\n<p>text</p>\n<?php\n\$result = \$source\n        |> trim(...);\n");
        $this->assertPipeSource([], "<?= \$source\n    |> trim(...) ?>\n");
        $this->assertPipeSource([], "<?php\n\n\$result = \$provider\n    ->value()\n    |> trim(...);\n");
        $this->assertPipeSource(['V:PIPE_CONTINUATION_INDENT'], "<?php\n\n\$result = \$provider\n    ->value()\n        |> trim(...);\n");
        $this->assertPipeSource([], "<?php\n\n\$result = \$source /* Normalize the value.\n    End of note. */\n    |> trim(...);\n");
        $this->assertPipeSource(['V:PIPE_LEADING_PLACEMENT'], "<?php\n\n\$result = \$source /* Normalize the value.\n    End of note. */ |> trim(...);\n");
    }

    public function testAnExpressionBraceFollowedByAnOperatorStaysInTheFlatStatement(): void
    {
        $match = "\$result = match (\$x) {\n    default => 'a',\n}";
        $this->assertPipe([], $match . "\n    . 'b'\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], $match . "\n    . 'b'\n        |> trim(...);");
        $this->assertPipe([], $match . "\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], $match . "\n        |> trim(...);");
        $closure = "\$result = function (): string {\n    return 'a';\n}";
        $this->assertPipe([], $closure . "\n    . 'b'\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], $closure . "\n    . 'b'\n        |> trim(...);");
        $withUse = "\$result = static function () use (\$a): ?string {\n    return \$a;\n}";
        $this->assertPipe([], $withUse . "\n    ?? 'b'\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], $withUse . "\n    ?? 'b'\n        |> trim(...);");
        $this->assertPipe([], "\$result = foo(\n    match (\$x) {\n        default => 'a',\n    }\n        . 'b'\n        |> trim(...),\n);");
    }

    public function testAnArrowFunctionInTheTrueBranchOfATernaryDoesNotEndTheTernary(): void
    {
        $this->assertPipe([], "\$result = \$cond\n    ? fn () => 'a'\n    : \$source\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$result = \$cond\n    ? fn () => 'a'\n    : \$source\n        |> trim(...);");
        $this->assertPipe([], "\$result = foo(\n    \$cond\n        ? fn () => 'a'\n        : \$source\n        |> trim(...),\n);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$result = foo(\n    \$cond\n        ? fn () => 'a'\n        : \$source\n            |> trim(...),\n);");
        $this->assertPipe([], "\$result = \$cond\n    ? fn (): string => 'a'\n    : \$source\n    |> trim(...);");
        $this->assertPipe([], "\$result = \$cond\n    ? static fn (int \$n): (A&B)|null => null\n    : \$source\n    |> trim(...);");
        $this->assertPipe([], "\$result = \$cond\n    ? fn () => fn () => 'a'\n    : \$source\n    |> trim(...);");
        $this->assertPipe([], "\$result = \$cond\n    ? fn () => \$a ? 1 : 2\n    : \$source\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "\$result = \$cond\n    ? fn () => \$a ? 1 : 2\n    : \$source\n        |> trim(...);");
        // The pipe inside the arrow body keeps the reference of that body, and the other arrow boundaries are kept.
        $this->assertPipe([], "\$result = \$cond\n    ? \$other\n    : fn () => \$source\n        |> trim(...);");
        $this->assertPipe([], "\$result = \$cond\n    ? (fn () => 'a')\n    : \$source\n    |> trim(...);");
        $this->assertPipe([], "\$result = \$cond\n    ? function () {\n        return 'a';\n    }\n    : \$source\n    |> trim(...);");
        $this->assertPipe([], "\$result = \$cond\n    ? match (\$k) {\n        1 => 'a',\n        default => 'b',\n    }\n    : \$source\n    |> trim(...);");
        $this->assertPipe([], "\$result = [\n    'k' => \$cond\n        ? fn () => 'a'\n        : \$source\n        |> trim(...),\n];");
        $this->assertPipe([], "\$result = foo(\n    name: \$source\n        |> trim(...),\n);");
        $this->assertPipe([], "switch (\$x) {\n    case \$a ? fn () => 1 : 2:\n        \$r = \$s\n            |> trim(...);\n        break;\n}");
    }

    public function testANullableTypeQuestionMarkIsNeverTheQuestionMarkOfATernary(): void
    {
        $closures = [
            'nullable return type' => "function (): ?string {\n        return null;\n    }",
            'non-nullable return type' => "function (): string {\n        return '';\n    }",
            'nullable by reference' => "function &(): ?array {\n        return \$x;\n    }",
            'nullable with use' => "function () use (\$a): ?string {\n        return null;\n    }",
            'static nullable' => "static function (): ?string {\n        return null;\n    }",
            'nullable qualified' => "function (): ?\\Foo\\Bar {\n        return null;\n    }",
            'nullable parameter' => "function (?string \$p): ?string {\n        return \$p;\n    }",
            'nullable arrow' => "fn (?int \$p): ?int => \$p",
        ];
        foreach ($closures as $label => $closure) {
            $flat = "\$result = \$cond\n    ? fn () => \$a ? $closure : 'x'\n    : \$source\n    |> trim(...);";
            $this->assertPipe([], $flat);
            $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], str_replace("\n    |> trim", "\n        |> trim", $flat));
            $nested = "\$result = foo(\n    \$cond\n        ? fn () => \$a ? " . str_replace("\n    ", "\n        ", $closure) . " : 'x'\n        : \$source\n        |> trim(...),\n);";
            $this->assertPipe([], $nested);
            $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], str_replace("\n        |> trim", "\n            |> trim", $nested));
        }
        // A ternary question mark right before a name is still a ternary.
        $this->assertPipe([], "\$result = \$cond\n    ? fn () => \$a ? FOO : 'x'\n    : \$source\n    |> trim(...);");
        $this->assertPipe([], "\$result = \$cond\n    ? fn () => \$a ?: 'x'\n    : \$source\n    |> trim(...);");
    }

    public function testADeclarationThatBeginsInsideACommentIsUndecidedNeverAProvenIndentViolation(): void
    {
        // The `class` keyword follows a multi-line comment on the line where that comment ends: the physical line begins inside the comment.
        $this->assertAnonymous(['U:ANONYMOUS_CLASS_DECLARATION_INDENT_UNDECIDED'], "\$x = new\n    #[A]\n    /* comment\n     */ class {};");
        $this->assertAnonymous(['U:ANONYMOUS_CLASS_DECLARATION_INDENT_UNDECIDED'], "\$x = new\n    #[A]\n    /* comment\n     */ readonly class {};");
        // An independently provable finding is kept beside the undecided one.
        $this->assertAnonymous(['U:ANONYMOUS_CLASS_DECLARATION_INDENT_UNDECIDED', 'V:ANONYMOUS_CLASS_ATTRIBUTE_BLANK_LINE'], "\$x = new\n    #[A]\n\n    /* comment\n     */ class {};");
        // A comment that ends on an earlier line, or an ordinary one-line comment, leaves the line decided.
        $this->assertAnonymous([], "\$x = new\n    #[A]\n    /* comment\n     */\n    class {};");
        $this->assertAnonymous([], "\$x = new\n    #[A]\n    /* note */ class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_DECLARATION_INDENT'], "\$x = new\n    #[A]\n        class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_DECLARATION_INDENT'], "\$x = new\n    #[A]\nclass {};");
    }

    public function testTheOpeningBracketOfAMultiLineArrayIsNeverMovedOffTheLineOfItsOperator(): void
    {
        $own = ['V:ARRAY_OPENER_OWN_LINE'];
        // Every previous token that binds the array as its operand: the bracket on the next line is the breach, the same
        // array with its bracket on the line of the operator is not.
        $forms = [
            'assignment' => ['$x =', '$x = ['],
            'compound assignment' => ['$x .=', '$x .= ['],
            'fat arrow' => ["\$x = [\n    'k' =>", "\$x = [\n    'k' => ["],
            'return' => ["function f(): array\n{\n    return", "function f(): array\n{\n    return ["],
            'echo' => ['echo', 'echo ['],
            'print' => ['print', 'print ['],
            'yield' => ["function g(): Generator\n{\n    yield", "function g(): Generator\n{\n    yield ["],
            'array cast' => ['$x = (array)', '$x = (array) ['],
            'object cast' => ['$x = (object)', '$x = (object) ['],
            'logical not' => ['$x = !', '$x = ! ['],
            'silence' => ['$x = @', '$x = @ ['],
            'unary minus' => ['$x = -', '$x = - ['],
            'bitwise not' => ['$x = ~', '$x = ~ ['],
            'array union' => ['$x = $a +', '$x = $a + ['],
            'coalesce' => ['$x = $a ??', '$x = $a ?? ['],
            'comparison' => ['$x = $a ===', '$x = $a === ['],
            'unpacked argument' => ["foo(\n    ...", "foo(\n    ... ["],
            'unpacked element' => ["\$x = [\n    ...", "\$x = [\n    ... ["],
        ];
        foreach ($forms as $label => [$head, $inline]) {
            // Inside an array element, an argument or a function body the lines of the array are indented once more.
            $indent = str_starts_with($head, 'function') || str_starts_with($head, "\$x = [") || str_starts_with($head, 'foo(') ? '    ' : '';
            $tail = match (true) {
                str_starts_with($head, 'function') => ";\n}",
                str_starts_with($head, "\$x = [") => ",\n];",
                str_starts_with($head, 'foo(') => ",\n);",
                str_starts_with($head, 'foreach') => ") {\n}",
                default => ';',
            };
            $values = "\n" . $indent . "    1,\n" . $indent . "    2,\n" . $indent . ']' . $tail;
            $moved = $head . "\n" . $indent . '[' . $values;
            $kept = $inline . $values;
            $this->assertSame($own, $this->codes($this->diagnose($moved)), $label . ' moved: ' . $moved);
            $this->assertSame([], $this->codes($this->diagnose($kept)), $label . ' kept: ' . $kept);
        }
    }

    public function testTheOpeningBracketAfterTheQuestionMarkOfATernaryIsOwnLineButTheColonIsNotExamined(): void
    {
        $this->assertSame(['V:ARRAY_OPENER_OWN_LINE'], $this->codes($this->diagnose("\$x = \$c ?\n[\n    1,\n] : [];")));
        $this->assertSame([], $this->codes($this->diagnose("\$x = \$c ? [\n    1,\n] : [];")));
        $this->assertSame([], $this->codes($this->diagnose("\$x = \$c\n    ? [\n        1,\n    ]\n    : [];")));
        $this->assertSame([], $this->codes($this->diagnose("\$x = \$c ? [] :\n[\n    1,\n];")), 'the colon is not examined by this check (the preset reports it)');
    }

    public function testAnArrayBracketThatBeginsItsLineAsAnArgumentElementOrStatementIsNotMoved(): void
    {
        $shapes = [
            'argument' => "foo(\n    [\n        1,\n        2,\n    ],\n);",
            'element' => "\$x = [\n    [\n        1,\n    ],\n];",
            'statement destructuring' => "[\n    \$a,\n    \$b,\n] = foo();",
            'after a brace' => "if (\$x) {\n    foo();\n}\n[\n    \$a,\n    \$b,\n] = foo();",
            'index access' => "\$x = \$a\n    [0];",
            'index access of a call' => "\$x = foo()\n    [0];",
            'a single-line array on a later line' => "\$x =\n    [1, 2];",
            'foreach destructuring' => "foreach (\$rows as\n[\n    \$first,\n    \$second,\n]) {\n}",
            'foreach key and destructuring' => "foreach (\$rows as \$key =>\n[\n    \$first,\n    \$second,\n]) {\n}",
            'keyed assignment destructuring' => "[\n    'key' =>\n    [\n        \$first,\n        \$second,\n    ],\n] = \$values;",
            'keyed nested foreach destructuring' => "foreach (\$rows as\n[\n    'key' =>\n    [\n        \$first,\n        \$second,\n    ],\n]) {\n}",
            'nested element of a destructuring pattern' => "[\n    \$a,\n    [\n        \$b,\n        \$c,\n    ],\n] = \$values;",
            'a bracket after a comment on its line' => "\$x = /* note */ [\n    1,\n];",
        ];
        foreach ($shapes as $label => $shape) {
            $this->assertSame([], $this->codes($this->diagnose($shape)), $label);
        }
    }

    public function testTheFirstValueOneValuePerLineAndTheClosingBracketOfAMultiLineArray(): void
    {
        $this->assertSame(['V:ARRAY_FIRST_VALUE_SAME_LINE'], $this->codes($this->diagnose("\$x = [1,\n    2,\n];")));
        $this->assertSame([], $this->codes($this->diagnose("\$x = [\n    1,\n    2,\n];")));
        $this->assertSame([], $this->codes($this->diagnose("\$x = [ // note\n    1,\n    2,\n];")));
        $this->assertSame(['V:ARRAY_MULTIPLE_VALUES_ON_LINE'], $this->codes($this->diagnose("\$x = [\n    1, 2,\n    3,\n];")));
        $this->assertSame(['V:ARRAY_MULTIPLE_VALUES_ON_LINE'], $this->codes($this->diagnose("\$x = [\n    'a' => 1, 'b' => 2,\n];")));
        $this->assertSame([], $this->codes($this->diagnose("\$x = [\n    'a' => [1, 2],\n    'b' => foo(1, 2),\n];")));
        $this->assertSame([], $this->codes($this->diagnose("\$x = [\n    'a' => [\n        1,\n        2,\n    ],\n    'b' => 3,\n];")));
        $this->assertSame(['V:ARRAY_CLOSER_NOT_ON_NEXT_LINE'], $this->codes($this->diagnose("\$x = [\n    1,\n    2];")));
        $this->assertSame(['V:ARRAY_CLOSER_NOT_ON_NEXT_LINE'], $this->codes($this->diagnose("\$x = [\n    1,\n    2,];")));
        $this->assertSame(['V:ARRAY_CLOSER_NOT_ON_NEXT_LINE'], $this->codes($this->diagnose("\$x = [\n    'a' => [\n        1,\n    ]];")));
        $this->assertSame([], $this->codes($this->diagnose("\$x = [\n    1,\n    2\n];")));
        $this->assertSame([], $this->codes($this->diagnose("\$x = [\n    // only a comment\n];")));
        $this->assertSame([], $this->codes($this->diagnose("\$x = [1, 2, 3];")));
        $this->assertSame([], $this->codes($this->diagnose("\$x = [];")));
        $this->assertSame([], $this->codes($this->diagnose("\$x = [\n    <<<TXT\n        a\n        TXT,\n    2,\n];")));
        $this->assertSame([], $this->codes($this->diagnose("\$x = [\n    'a' =>\n        1,\n    'b' => 2,\n];")));
    }

    public function testNoEnumMemberIsProtected(): void
    {
        $this->assertSame(['V:ENUM_PROTECTED_MEMBER'], $this->codes($this->diagnose("enum E\n{\n    case A;\n\n    protected const X = 1;\n}")));
        $this->assertSame(['V:ENUM_PROTECTED_MEMBER'], $this->codes($this->diagnose("enum E: string\n{\n    case A = 'a';\n\n    protected function f(): void\n    {\n        return;\n    }\n}")));
        $this->assertSame(['V:ENUM_PROTECTED_MEMBER'], $this->codes($this->diagnose("enum E implements Marker\n{\n    case A;\n\n    protected static function f(): void\n    {\n        return;\n    }\n}")));
        $this->assertSame(['V:ENUM_PROTECTED_MEMBER', 'V:ENUM_PROTECTED_MEMBER'], $this->codes($this->diagnose("enum E\n{\n    case A;\n\n    protected const X = 1;\n    protected const Y = 2;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("enum E\n{\n    case A;\n\n    private const X = 1;\n    public const Y = 2;\n    const Z = 3;\n}")));
        // A protected member of something that sits inside the enum is not a member of the enum.
        $this->assertSame([], $this->codes($this->diagnose("enum E\n{\n    case A;\n\n    public function f(): object\n    {\n        return new class {\n            protected int \$v = 1;\n        };\n    }\n}")));
        // A class is not an enum, and a later class after an enum keeps its own members.
        $this->assertSame([], $this->codes($this->diagnose("class C\n{\n    protected const X = 1;\n}")));
        $this->assertSame(['V:ENUM_PROTECTED_MEMBER'], $this->codes($this->diagnose("class C\n{\n    protected const X = 1;\n}\n\nenum E\n{\n    case A;\n\n    protected const Y = 1;\n}\n\nclass D\n{\n    protected const Z = 1;\n}")));
        // A property or constant named like the keyword is not an enum.
        $this->assertSame([], $this->codes($this->diagnose("\$enum = 1;\nclass C\n{\n    protected int \$enum = 1;\n}")));
    }

    public function testAnAttributeWithoutArgumentsOmitsItsParentheses(): void
    {
        $this->assertSame(['V:ATTRIBUTE_EMPTY_PARENTHESES'], $this->codes($this->diagnose("#[A()]\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame(['V:ATTRIBUTE_EMPTY_PARENTHESES'], $this->codes($this->diagnose("class C\n{\n    #[A()]\n    public int \$p = 1;\n}")));
        $this->assertSame(['V:ATTRIBUTE_EMPTY_PARENTHESES'], $this->codes($this->diagnose("#[A(\n)]\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame(['V:ATTRIBUTE_EMPTY_PARENTHESES'], $this->codes($this->diagnose("#[Foo\\Bar()]\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame(['V:ATTRIBUTE_EMPTY_PARENTHESES'], $this->codes($this->diagnose("#[A, B()]\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame(['V:ATTRIBUTE_EMPTY_PARENTHESES'], $this->codes($this->diagnose("function f(#[A()] int \$a): void\n{\n    return;\n}")));
        $this->assertSame(['V:ATTRIBUTE_EMPTY_PARENTHESES'], $this->codes($this->diagnose("\$o = new\n    #[A()]\n    class {};")));
        $this->assertSame([], $this->codes($this->diagnose("#[A]\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("#[A(1)]\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("#[A(name: 'x')]\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("#[A(foo())]\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("#[A(/* note */ 1)]\nclass C\n{\n    public int \$p = 1;\n}")));
    }

    public function testAnAttributeOfAStructureIsOnItsOwnLineWithoutBlankLinesAndAfterItsDocblock(): void
    {
        $own = ['V:ATTRIBUTE_NOT_OWN_LINE'];
        $class = "{\n    public int \$p = 1;\n}";
        foreach (['class C', 'final class C', 'interface I', 'trait T', 'abstract class C'] as $head) {
            $body = str_starts_with($head, 'interface') ? "{\n    public function f(): void;\n}" : $class;
            $this->assertSame([], $this->codes($this->diagnose("#[A]\n$head\n$body")), $head);
            $this->assertSame($own, $this->codes($this->diagnose("#[A] $head\n$body")), $head . ' on the attribute line');
        }
        $this->assertSame([], $this->codes($this->diagnose("#[A]\nfunction f(): void\n{\n    return;\n}")));
        $this->assertSame($own, $this->codes($this->diagnose("#[A] function f(): void\n{\n    return;\n}")));
        $this->assertSame($own, $this->codes($this->diagnose("class C\n{\n    #[A] public function f(): void\n    {\n        return;\n    }\n}")));
        $this->assertSame($own, $this->codes($this->diagnose("class C\n{\n    #[A] public int \$p = 1;\n}")));
        $this->assertSame($own, $this->codes($this->diagnose("class C\n{\n    #[A] public const X = 1;\n}")));
        $this->assertSame($own, $this->codes($this->diagnose("enum E\n{\n    #[A] case X;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("enum E\n{\n    #[A]\n    case X;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("class C\n{\n    #[A]\n    public int \$p = 1;\n\n    #[B]\n    public const X = 1;\n}")));
        // A comment on the line of a block is not the block's own line either.
        $this->assertSame($own, $this->codes($this->diagnose("/* note */ #[A]\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame($own, $this->codes($this->diagnose("#[A] // note\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("// note\n#[A]\nclass C\n{\n    public int \$p = 1;\n}")));
        // Blank lines.
        $this->assertSame(['V:ATTRIBUTE_BLANK_LINE'], $this->codes($this->diagnose("#[A]\n\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame(['V:ATTRIBUTE_BLANK_LINE'], $this->codes($this->diagnose("#[A]\n\n#[B]\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("#[A]\n#[B]\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame([...$own, ...$own], $this->codes($this->diagnose("#[A] #[B]\nclass C\n{\n    public int \$p = 1;\n}")), 'two blocks on one line, each shares it');
        // Docblock first, directly before the attributes, none after them.
        $this->assertSame([], $this->codes($this->diagnose("/** Doc. */\n#[A]\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame(['V:ATTRIBUTE_BLANK_LINE'], $this->codes($this->diagnose("/** Doc. */\n\n#[A]\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame(['V:ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE'], $this->codes($this->diagnose("#[A]\n/** Doc. */\nclass C\n{\n    public int \$p = 1;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("class C\n{\n    /**\n     * Doc.\n     */\n    #[A]\n    public function f(): void\n    {\n        return;\n    }\n}")));
        $this->assertSame(['V:ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE'], $this->codes($this->diagnose("class C\n{\n    #[A]\n    /** Doc. */\n    public function f(): void\n    {\n        return;\n    }\n}")));
    }

    public function testADocblockBetweenTwoAttributeBlocksIsAViolationLikeOneAfterTheLastBlock(): void
    {
        $after = ['V:ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE'];
        $body = "{\n    public int \$p = 1;\n}";
        // Before all blocks: accepted. Between two blocks: violation. After all blocks: violation. Both: one finding each.
        $this->assertSame([], $this->codes($this->diagnose("/** Doc. */\n#[A]\n#[B]\nclass C\n$body")));
        $this->assertSame($after, $this->codes($this->diagnose("#[A]\n/** Doc. */\n#[B]\nclass C\n$body")));
        $this->assertSame($after, $this->codes($this->diagnose("#[A]\n#[B]\n/** Doc. */\nclass C\n$body")));
        $this->assertSame([...$after, ...$after], $this->codes($this->diagnose("#[A]\n/** One. */\n#[B]\n/** Two. */\nclass C\n$body")));
        $this->assertSame($after, $this->codes($this->diagnose("/** Doc. */\n#[A]\n/** Again. */\n#[B]\n#[C]\nclass C\n$body")), 'a docblock before all blocks does not excuse a second one');
        $this->assertSame($after, $this->codes($this->diagnose("#[A]\n#[B]\n/** Doc. */\n#[C]\nclass C\n$body")), 'between the second and the third block');
        // An ordinary comment between two blocks is not a docblock.
        $this->assertSame([], $this->codes($this->diagnose("#[A]\n// note\n#[B]\nclass C\n$body")));
        $this->assertSame([], $this->codes($this->diagnose("#[A]\n/* note */\n#[B]\nclass C\n$body")));
        // Named structures and functions.
        $this->assertSame($after, $this->codes($this->diagnose("#[A]\n/** Doc. */\n#[B]\nfunction f(): void\n{\n    return;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("/** Doc. */\n#[A]\n#[B]\nfunction f(): void\n{\n    return;\n}")));
        $this->assertSame($after, $this->codes($this->diagnose("class C\n{\n    #[A]\n    /** Doc. */\n    #[B]\n    public function f(): void\n    {\n        return;\n    }\n}")));
        $this->assertSame([], $this->codes($this->diagnose("class C\n{\n    /** Doc. */\n    #[A]\n    #[B]\n    public function f(): void\n    {\n        return;\n    }\n}")));
        $this->assertSame($after, $this->codes($this->diagnose("class C\n{\n    #[A]\n    /** Doc. */\n    #[B]\n    public int \$p = 1;\n}")));
        // A closure is a function: the same rule, in the parenthesized layout that conforms.
        $this->assertSame($after, $this->codes($this->diagnose("\$f = (\n    #[A]\n    /** Doc. */\n    #[B]\n    function (): void {\n    }\n);")));
        $this->assertSame([], $this->codes($this->diagnose("\$f = (\n    /** Doc. */\n    #[A]\n    #[B]\n    function (): void {\n    }\n);")));
        // An anonymous class owns the docblock that PHP attaches to it (ReflectionClass::getDocComment returns a docblock found
        // before the first block, between two blocks or after the last one). Section 8 applies section 12 to its attributes, and
        // section 12.2 puts the docblock first: a docblock after the first block is a violation here as for any structure.
        $anonymous = static fn(string $chain): string => "\$o = new\n$chain    class {\n    };";
        $this->assertSame($after, $this->codes($this->diagnose($anonymous("    #[A]\n    /** Doc. */\n    #[B]\n"))), 'between two blocks');
        $this->assertSame($after, $this->codes($this->diagnose($anonymous("    #[A]\n    /** Doc. */\n"))), 'after the only block');
        $this->assertSame($after, $this->codes($this->diagnose($anonymous("    #[A]\n    #[B]\n    /** Doc. */\n"))), 'after the last block');
        $this->assertSame([...$after, ...$after], $this->codes($this->diagnose($anonymous("    #[A]\n    /** One. */\n    #[B]\n    /** Two. */\n"))));
        // Before the first block and after `new`: the order is right (section 12.2), but section 8 wants the first block on the
        // line after `new`, which the docblock occupies, so the anonymous-class check reports that, and not an order violation.
        $this->assertSame(['V:ANONYMOUS_CLASS_ATTRIBUTE_NOT_NEXT_LINE'], $this->codes($this->diagnose($anonymous("    /** Doc. */\n    #[A]\n    #[B]\n"))), 'before the first block');
        $this->assertSame([], $this->codes($this->diagnose($anonymous("    #[A]\n    // note\n    #[B]\n"))), 'an ordinary comment');
        $this->assertSame([], $this->codes($this->diagnose($anonymous("    #[A]\n    /* note */\n    #[B]\n"))), 'an ordinary block comment');
        $this->assertSame([], $this->codes($this->diagnose("/** Doc. */\n\$o = new\n    #[A]\n    #[B]\n    class {\n    };")), 'before the assignment');
        $this->assertSame([], $this->codes($this->diagnose("\$o = /** Doc. */ new\n    #[A]\n    class {\n    };")), 'before `new`');
        $this->assertSame($after, $this->codes($this->diagnose("\$o = new\n    #[A]\n    /** Doc. */\n    readonly class {\n    };")), 'a readonly anonymous class');
    }

    public function testABlankLineBetweenTheDocblockOfAnAnonymousClassAndItsAttributesIsAViolation(): void
    {
        // PHP attaches the docblock that stands directly before the expression holding `new` to the anonymous class
        // (ReflectionClass::getDocComment, with or without a blank line). Section 8 applies section 12.2 to its attributes: no
        // blank line between the docblock and the attributes.
        $blank = ['V:ATTRIBUTE_BLANK_LINE'];
        $after = ['V:ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE'];
        $class = "new\n    #[A]\n    class {\n    };";
        $this->assertSame([], $this->codes($this->diagnose("/** Attached. */\n\$o = $class")), 'no blank line');
        $this->assertSame($blank, $this->codes($this->diagnose("/** Attached. */\n\n\$o = $class")), 'a blank line');
        $this->assertSame($blank, $this->codes($this->diagnose("/** Attached. */\n\n\$o = new\n    #[A]\n    #[B]\n    class {\n    };")), 'two blocks');
        $this->assertSame($blank, $this->codes($this->diagnose("/** Attached. */\n\n\$o = new\n    #[A]\n    readonly class {\n    };")), 'a readonly anonymous class');
        $this->assertSame($blank, $this->codes($this->diagnose("function f(): object\n{\n    /** Attached. */\n\n    return new\n        #[A]\n        class {};\n}")), 'after return');
        $this->assertSame($blank, $this->codes($this->diagnose("foo(\n    /** Attached. */\n\n    new\n        #[A]\n        class {},\n);")), 'an argument');
        // Not attributed: an ordinary comment, an inline variable annotation, a docblock of another declaration or statement.
        $this->assertSame([], $this->codes($this->diagnose("/* Not a docblock. */\n\n\$o = $class")), 'an ordinary block comment');
        $this->assertSame([], $this->codes($this->diagnose("// Not a docblock.\n\n\$o = $class")), 'a line comment');
        $this->assertSame([], $this->codes($this->diagnose("/** @var object \$o */\n\n\$o = $class")), 'an inline variable annotation');
        $this->assertSame([], $this->codes($this->diagnose("/** Class doc. */\nclass K\n{\n}\n\n\$o = $class")), 'the docblock of another declaration');
        $this->assertSame([], $this->codes($this->diagnose("/** Statement doc. */\n\$x = 1;\n\n\$o = $class")), 'the docblock of an earlier statement');
        // An ordinary comment does not detach the docblock: PHP still attaches it, so the blank line is judged.
        $this->assertSame($blank, $this->codes($this->diagnose("/** Attached. */\n// note\n\n\$o = $class")), 'an ordinary comment between the docblock and the statement');
        $this->assertSame($blank, $this->codes($this->diagnose("/** Attached. */\n/* note */\n\n\$o = $class")), 'an ordinary block comment between them');
        $this->assertSame([], $this->codes($this->diagnose("/** Attached. */\n// note\n\$o = $class")), 'the same without a blank line');
        // A docblock directly before `new` inside the expression is the owner too.
        $this->assertSame($blank, $this->codes($this->diagnose("\$a = /** Direct. */\n\nnew\n    #[A]\n    class {\n    };")), 'directly before new, blank line');
        $this->assertSame([], $this->codes($this->diagnose("\$a = /** Direct. */ new\n    #[A]\n    class {\n    };")), 'directly before new, no blank line');
        // The owner is the nearest docblock, not an earlier one.
        $this->assertSame([], $this->codes($this->diagnose("/** Far. */\n\n\$a = 1;\n\n/** Near. */\n\$o = $class")), 'a nearer docblock without a blank line');
        $this->assertSame($blank, $this->codes($this->diagnose("/** Far. */\n\$a = 1;\n\n/** Near. */\n\n\$o = $class")), 'a nearer docblock with a blank line');
        // One docblock, two anonymous classes in one flat expression: the first class owns it, the second has none.
        $this->assertSame($blank, $this->codes($this->diagnose("function choose(bool \$flag): object\n{\n    /** Attached to first. */\n\n    return \$flag\n        ? new\n            #[A]\n            class {}\n        : new\n            #[B]\n            class {};\n}")), 'one finding for two classes');
        $this->assertSame([], $this->codes($this->diagnose("function choose(bool \$flag): object\n{\n    /** Attached to first. */\n    return \$flag\n        ? new\n            #[A]\n            class {}\n        : new\n            #[B]\n            class {};\n}")), 'no blank line, no finding for either class');
        // An anonymous class created in the constructor arguments of another reaches its body first and takes the docblock: the
        // outer class has none (ReflectionClass::getDocComment: the inner class owns it), so there is one finding, for the inner one.
        $nested = static fn(string $doc): string => $doc . "\$o = new\n    #[A]\n    class(\n        new\n            #[B]\n            class {},\n    ) {\n    };";
        $this->assertSame($blank, $this->codes($this->diagnose($nested("/** Outer expression. */\n\n"))), 'nested: one finding, not two');
        $this->assertSame([], $this->codes($this->diagnose($nested("/** Outer expression. */\n"))), 'nested, no blank line: none');
        $two = "\$o = new\n    #[A]\n    class(\n        new\n            #[B]\n            class {},\n        new\n            #[B]\n            class {},\n    ) {\n    };";
        $this->assertSame($blank, $this->codes($this->diagnose("/** Outer expression. */\n\n$two")), 'two inner classes: the first one owns the docblock');
        // What stands between `class` and the body decides whether the outer class still has the pending docblock.
        $argument = static fn(string $argument): string => "/** Doc. */\n\n\$o = new\n    #[A]\n    class($argument) {\n    };";
        foreach (['new Plain(1)', '[1, 2]', 'Plain::class', '1'] as $kept) {
            $this->assertSame($blank, $this->codes($this->diagnose($argument($kept))), $kept . ' leaves the docblock pending');
        }
        foreach (['fn(): int => 1', 'static fn(): int => 1', 'function (): int { return 1; }', 'match (1) { default => 2 }', '"{$x}"'] as $taken) {
            $this->assertSame([], $this->codes($this->diagnose($argument($taken))), $taken . ' takes or replaces the docblock before the body');
        }
        // A docblock in the constructor arguments replaces the pending one and is the one PHP attaches to the class
        // (ReflectionClass::getDocComment returns it), but it is not necessarily the class's documentation: Unresolved, and the
        // replaced docblock before the class is not judged (it is discarded).
        $this->assertSame(['U:ATTRIBUTE_UNSUPPORTED'], $this->codes($this->diagnose($argument('/** Own. */ 1'))), 'a docblock in the arguments');
        $this->assertSame([], $this->codes($this->diagnose($argument('/** @var int $x */ 1'))), 'an inline variable annotation in the arguments');
        $this->assertSame($blank, $this->codes($this->diagnose($argument('/* note */ 1'))), 'an ordinary comment in the arguments leaves the docblock pending');
        // A docblock in the chain of an outer class that an inner class takes belongs to the inner class: not an order violation of
        // the outer one (ReflectionClass::getDocComment: the outer class has none, the inner class has it).
        $this->assertSame([], $this->codes($this->diagnose("/** A. */\n\n\$o = new\n    #[A]\n    /** B. */\n    class(new\n        #[B]\n        class {}) {\n    };")), 'a docblock of the outer chain taken by the inner class');
        // (The blank line before `class` is also reported by the anonymous-class check, once; the finding of this rule is one.)
        $this->assertSame(['V:ANONYMOUS_CLASS_ATTRIBUTE_BLANK_LINE', ...$blank], $this->codes($this->diagnose("\$o = new\n    #[A]\n    /** B. */\n\n    class(new\n        #[B]\n        class {}) {\n    };")), 'the inner class owns it and a blank line follows it');
        // Two docblocks pending for one class: each one in the chain is an order violation, only the last one is the owner.
        $this->assertSame([...$after, ...$after], $this->codes($this->diagnose("/** Far. */\n\n\$o = new\n    #[A]\n    /** One. */\n    #[B]\n    /** Two. */\n    class {\n    };")), 'a replaced docblock is not judged for adjacency');
        // A deliberate limit: the walk starts after a `;` or a `{`, so a docblock before an enclosing statement is not attributed.
        $this->assertSame([], $this->codes($this->diagnose("/** Doc. */\n\nif (\$x) {\n    \$o = new\n        #[A]\n        class {};\n}")), 'a docblock before the enclosing statement');
        // A closure or an arrow function takes the docblock for itself.
        $this->assertSame([], $this->codes($this->diagnose("/** Function doc. */\n\n\$f = fn(): object => new\n    #[A]\n    class {};")), 'an arrow function');
        $this->assertSame([], $this->codes($this->diagnose("/** Function doc. */\n\n\$f = function (): object {\n    return new\n        #[A]\n        class {};\n};")), 'a closure (its braces also end the attachment)');
        // A docblock between `new` and the class keyword replaces an earlier one: it is judged by the order rule, the outer one is not.
        $this->assertSame($after, $this->codes($this->diagnose("/** Outer. */\n\n\$o = new\n    #[A]\n    /** Inner. */\n    class {\n    };")), 'a docblock inside the chain replaces the outer one');
        // Another anonymous class of the same file is judged on its own.
        $this->assertSame($blank, $this->codes($this->diagnose("\$a = $class\n\n/** Attached. */\n\n\$b = $class")));
    }

    public function testAnAttributeOfAClosureOrArrowFunctionIsPlacedLikeThatOfAnyFunctionInEveryContext(): void
    {
        // PER-CS 3.1 section 12.2 names "functions": a closure and an arrow function are functions, so their attribute block is on
        // its own line immediately before the function, whatever the context. No context is exempt. The parenthesized form keeps
        // the block on its own line where an operator precedes the closure (the real preset leaves it as it is).
        $accepted = [
            'argument' => "foo(\n    #[A]\n    fn(): int => 1,\n);",
            'static argument' => "foo(\n    #[A]\n    static fn(): int => 1,\n);",
            'second argument' => "foo(\n    1,\n    #[A]\n    fn(): int => 1,\n);",
            'array element' => "\$xs = [\n    #[A]\n    fn(): int => 1,\n];",
            'statement start' => "#[A]\nstatic function (): void {\n    return;\n};",
            'new argument' => "\$o = new Foo(\n    #[Param]\n    fn() => 1,\n);",
            'assignment, parenthesized' => "\$f = (\n    #[A]\n    function (): void {\n        return;\n    }\n);",
            'assignment, arrow, parenthesized' => "\$f = (\n    #[A]\n    fn() => 1\n);",
            'return, parenthesized' => "function g(): callable\n{\n    return (\n        #[A]\n        fn() => 1\n    );\n}",
            'null coalescing, parenthesized' => "\$f = \$a ?? (\n    #[A]\n    fn() => 1\n);",
            'ternary branches, parenthesized' => "\$f = \$c ? (\n    #[A]\n    fn() => 1\n) : (\n    #[B]\n    fn() => 2\n);",
            'attribute argument' => "#[A(1)]\nclass C\n{\n    public int \$p = 1;\n}",
        ];
        foreach ($accepted as $label => $shape) {
            $this->assertSame([], $this->codes($this->diagnose($shape)), $label);
        }
        $inline = [
            'argument of a call' => "foo(#[A] fn(): int => 1);",
            'static argument' => "foo(#[A] static fn(): int => 1);",
            'second argument' => "foo(1, #[A] fn(): int => 1);",
            'array element' => "\$xs = [\n    #[A] fn(): int => 1,\n];",
            'argument of new' => "\$o = new Foo(#[Param] fn() => 1);",
            'argument of an anonymous class' => "\$o = new class (#[Param] fn() => 1) {};",
            'argument with a line break only before the function' => "foo(#[A]\n    fn(): int => 1);",
            'assignment, inline' => "\$f = #[A] function (): void {\n    return;\n};",
            'assignment, arrow, inline' => "\$f = #[A] fn(): int => 1;",
            'assignment, line break before the function' => "\$f = #[A]\n    function (): void {\n        return;\n    };",
            'return' => "function g(): callable\n{\n    return #[A] fn() => 1;\n}",
            'null coalescing' => "\$f = \$a ?? #[A] fn() => 1;",
            'ternary branch' => "\$f = \$c ? #[A] fn() => 1 : #[B] fn() => 2;",
        ];
        foreach ($inline as $label => $shape) {
            $this->assertSame($label === 'ternary branch' ? ['V:ATTRIBUTE_NOT_OWN_LINE', 'V:ATTRIBUTE_NOT_OWN_LINE'] : ['V:ATTRIBUTE_NOT_OWN_LINE'], $this->codes($this->diagnose($shape)), $label);
        }
        // The adjacency rules apply in every context.
        $this->assertSame(['V:ATTRIBUTE_BLANK_LINE'], $this->codes($this->diagnose("foo(\n    #[A]\n\n    fn(): int => 1,\n);")));
        $this->assertSame(['V:ATTRIBUTE_BLANK_LINE'], $this->codes($this->diagnose("\$f = (\n    #[A]\n\n    fn(): int => 1\n);")), 'parenthesized');
        $this->assertSame(['V:ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE'], $this->codes($this->diagnose("foo(\n    #[A]\n    /** d */\n    fn(): int => 1,\n);")));
        $this->assertSame(['V:ATTRIBUTE_BLANK_LINE'], $this->codes($this->diagnose("foo(\n    #[A]\n\n    #[B]\n    fn(): int => 1,\n);")));
    }

    public function testTheParameterListOfAReferenceReturningFunctionIsRecognisedWhateverItsForm(): void
    {
        // The engine's own token for a return-by-reference mark before `(` is not the plain `&`; the owner of the list is found
        // structurally (function or fn, past the mark and the name), so a parameter attribute is judged in every form.
        $forms = [
            'anonymous function' => "\$f = function &(#[A]  \$x) {\n    return \$x;\n};",
            'arrow function' => "\$f = fn&(#[A]  \$x) => \$x;",
            'named function' => "function &f(#[A]  \$x)\n{\n    return \$x;\n}",
            'method' => "class C\n{\n    public function &m(#[A]  \$x)\n    {\n        return \$x;\n    }\n}",
            'static closure' => "\$f = static function &(#[A]  \$x) {\n    return \$x;\n};",
            'plain function' => "function f(#[A]  \$x)\n{\n    return \$x;\n}",
        ];
        foreach ($forms as $label => $shape) {
            $this->assertSame(['V:ATTRIBUTE_PARAMETER_INLINE_SPACING'], $this->codes($this->diagnose($shape)), $label);
        }
        $this->assertSame([], $this->codes($this->diagnose("\$f = function &(#[A] \$x) {\n    return \$x;\n};")));
        $this->assertSame([], $this->codes($this->diagnose("\$f = fn&(#[A] \$x) => \$x;")));
        $split = "\$f = function &(\n    #[A] \$x,\n) {\n    return \$x;\n};";
        $this->assertSame(['V:ATTRIBUTE_PARAMETER_NOT_OWN_LINE'], $this->codes($this->diagnose($split)));
        // A call is not a parameter list: the argument closure's own-line attribute is judged as a function attribute instead.
        $this->assertSame([], $this->codes($this->diagnose("foo(\n    #[A]\n    fn (\$x) => \$x,\n);")));
    }

    public function testEveryBlockOfASplitParameterIsJudgedNotOnlyTheFirst(): void
    {
        $list = static fn(string $body): string => "function f(\n$body): void\n{\n    return;\n}";
        $this->assertSame([], $this->codes($this->diagnose($list("    #[A]\n    #[B]\n    int \$a,\n"))));
        $this->assertSame([], $this->codes($this->diagnose($list("    int \$a,\n\n    #[A]\n    #[B]\n    int \$b,\n"))), 'a blank line before the first block is allowed');
        $this->assertSame(['V:ATTRIBUTE_BLANK_LINE'], $this->codes($this->diagnose($list("    #[A]\n\n    #[B]\n    int \$a,\n"))), 'blank line between two blocks');
        $this->assertSame(['V:ATTRIBUTE_BLANK_LINE'], $this->codes($this->diagnose($list("    #[A]\n    #[B]\n\n    int \$a,\n"))), 'blank line between the last block and the parameter');
        $this->assertSame(['V:ATTRIBUTE_BLANK_LINE'], $this->codes($this->diagnose($list("    #[A]\n\n    int \$a,\n"))), 'one block, blank line before the parameter');
        $second = $this->diagnose($list("    #[A]\n        #[B]\n    int \$a,\n"));
        $this->assertSame(['V:ATTRIBUTE_PARAMETER_INDENT'], $this->codes($second), 'the second block has another indentation');
        $this->assertSame(7, $second[0]->line);
        $first = $this->diagnose($list("        #[A]\n    #[B]\n    int \$a,\n"));
        $this->assertSame(['V:ATTRIBUTE_PARAMETER_INDENT'], $this->codes($first), 'the first block has another indentation than the parameter');
        $this->assertSame([], $this->codes($this->diagnose($list("    #[A]\n    int \$a,\n\n    #[B]\n    int \$b,\n"))), 'a blank line between two parameters stays allowed');
    }

    public function testAnAttributeOfAParameterIsInlineInASingleLineListAndOnItsOwnLineInASplitList(): void
    {
        $this->assertSame([], $this->codes($this->diagnose("function f(#[A] int \$a, #[B] int \$b): void\n{\n    return;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("function f(#[A] #[B] int \$a): void\n{\n    return;\n}")));
        $this->assertSame(['V:ATTRIBUTE_PARAMETER_INLINE_SPACING'], $this->codes($this->diagnose("function f(#[A]  int \$a): void\n{\n    return;\n}")));
        $this->assertSame(['V:ATTRIBUTE_PARAMETER_INLINE_SPACING'], $this->codes($this->diagnose("function f(#[A]int \$a): void\n{\n    return;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("function f(\n    #[A]\n    int \$a,\n    #[B]\n    int \$b,\n): void\n{\n    return;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("class C\n{\n    public function __construct(\n        #[A]\n        private readonly int \$a,\n\n        #[B]\n        private readonly int \$b,\n    ) {}\n}")));
        $this->assertSame(['V:ATTRIBUTE_PARAMETER_NOT_OWN_LINE'], $this->codes($this->diagnose("function f(\n    #[A] int \$a,\n    int \$b,\n): void\n{\n    return;\n}")));
        $this->assertSame(['V:ATTRIBUTE_PARAMETER_NOT_OWN_LINE'], $this->codes($this->diagnose("function f(#[A]\n    int \$a): void\n{\n    return;\n}")));
        $this->assertSame(['V:ATTRIBUTE_PARAMETER_INDENT'], $this->codes($this->diagnose("function f(\n    #[A]\n        int \$a,\n): void\n{\n    return;\n}")));
        $this->assertSame([], $this->codes($this->diagnose("\$f = function (\n    #[A]\n    int \$a,\n): void {\n    return;\n};")));
        $this->assertSame([], $this->codes($this->diagnose("\$f = fn (#[A] int \$a): int => \$a;")));
        $this->assertSame(['U:ATTRIBUTE_INDENT_UNDECIDED'], $this->codes($this->diagnose("function f(\n    #[A]\n    /* a\n b */ int \$a,\n): void\n{\n    return;\n}")));
    }

    public function testSeveralAttributesOfOneBlockAreSeparatedByACommaAndOneSpaceAndNeverSplitAcrossLines(): void
    {
        $tail = "\nclass C\n{\n    public int \$p = 1;\n}";
        $this->assertSame([], $this->codes($this->diagnose("#[A, B]" . $tail)));
        $this->assertSame([], $this->codes($this->diagnose("#[A(1), B(2)]" . $tail)));
        $this->assertSame(['V:ATTRIBUTE_COMMA_SPACING'], $this->codes($this->diagnose("#[A,B]" . $tail)));
        $this->assertSame(['V:ATTRIBUTE_COMMA_SPACING'], $this->codes($this->diagnose("#[A , B]" . $tail)));
        $this->assertSame(['V:ATTRIBUTE_COMMA_SPACING'], $this->codes($this->diagnose("#[A,  B]" . $tail)));
        $this->assertSame(['V:ATTRIBUTE_LIST_SPLIT_IN_BLOCK'], $this->codes($this->diagnose("#[A,\n    B]" . $tail)));
        $this->assertSame([], $this->codes($this->diagnose("#[A]\n#[B]" . $tail)));
        $this->assertSame([], $this->codes($this->diagnose("#[A,]" . $tail)));
        $this->assertSame([], $this->codes($this->diagnose("#[A(\n    1,\n    2,\n)]" . $tail)));
        $this->assertSame(['V:ATTRIBUTE_LIST_SPLIT_IN_BLOCK', 'V:ATTRIBUTE_SPLIT_ARGUMENTS_NOT_ALONE'], $this->codes($this->diagnose("#[A(\n    1,\n    2,\n), B]" . $tail)));
        $this->assertSame(['V:ATTRIBUTE_SPLIT_ARGUMENTS_NOT_ALONE'], $this->codes($this->diagnose("#[B, A(\n    1,\n    2,\n)]" . $tail)));
    }

    public function testEveryBraceThatIsAnOperandKeepsTheFlatStatementAndNoOtherDoes(): void
    {
        $operands = [
            'dynamic property' => "\$result = \$object->{\$name}",
            'nullsafe dynamic property' => "\$result = \$object?->{\$name}",
            'variable variable' => "\$result = \${'name'}",
            'anonymous class' => "\$result = new class {}",
            'anonymous class with arguments and a parent' => "\$result = new class(1) extends Base implements Marker {\n    public int \$v = 1;\n}",
            'readonly anonymous class' => "\$result = new readonly class {}",
            'attributed anonymous class' => "\$result = new\n    #[Marker]\n    class {}",
            'closure with a DNF return type' => "\$result = function (): A|(B&C) {\n    throw new RuntimeException();\n}",
            'closure with a nullable return type' => "\$result = function (): ?string {\n    return null;\n}",
            'static closure returning by reference' => "\$result = static function &(): array {\n    return [];\n}",
            'closure with use and a DNF return type' => "\$result = function () use (\$a): (A&B)|null {\n    return null;\n}",
            'match' => "\$result = match (\$x) {\n    default => 'a',\n}",
        ];
        foreach ($operands as $label => $operand) {
            foreach (['. \'b\'', '=== $other', '?? $other'] as $operator) {
                $this->assertPipe([], "$operand\n    $operator\n    |> trim(...);");
                $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "$operand\n    $operator\n        |> trim(...);");
            }
            $this->assertPipe([], "$operand\n    |> trim(...);");
            $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "$operand\n        |> trim(...);");
        }
    }

    public function testEveryBlockOfAStatementEndsItWhateverOperatorFollowsTheNextStatementStart(): void
    {
        $blocks = [
            'if' => "if (\$x) {\n    foo();\n}",
            'if else' => "if (\$x) {\n    foo();\n} else {\n    bar();\n}",
            'while' => "while (\$x) {\n    foo();\n}",
            'for' => "for (\$i = 0; \$i < 3; \$i++) {\n    foo();\n}",
            'switch' => "switch (\$x) {\n    default:\n        break;\n}",
            'try catch finally' => "try {\n    foo();\n} catch (RuntimeException \$e) {\n    bar();\n} finally {\n    baz();\n}",
            'named function' => "function named(): A|(B&C)\n{\n    throw new RuntimeException();\n}",
            'named class' => "final class Named extends Base implements Marker\n{\n}",
            'interface' => "interface Named\n{\n}",
            'trait' => "trait Named\n{\n}",
            'enum' => "enum Named: string\n{\n    case A = 'a';\n}",
            'bare block' => "{\n    foo();\n}",
            'declare block' => "declare(ticks=1) {\n    foo();\n}",
        ];
        foreach ($blocks as $label => $block) {
            $this->assertPipe([], "$block\n\$r = \$s\n    . 'b'\n    |> trim(...);");
            $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "$block\n\$r = \$s\n    . 'b'\n        |> trim(...);");
        }
        $this->assertPipeSource([], "<?php\n\nnamespace App {\n    final class A\n    {\n    }\n}\n\nnamespace Other {\n    \$r = \$s\n        . 'b'\n        |> trim(...);\n}\n");
    }

    public function testABlockOfAStatementStillEndsTheStatementBeforeIt(): void
    {
        $this->assertPipe([], "if (\$x) {\n    \$y = 1;\n}\n\$r = \$s\n    . 'b'\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "if (\$x) {\n    \$y = 1;\n}\n\$r = \$s\n    . 'b'\n        |> trim(...);");
        $this->assertPipe([], "function named(): string\n{\n    return 'a';\n}\n\$r = \$s\n    . 'b'\n    |> trim(...);");
        $this->assertPipe([], "foreach (\$items as \$item) {\n    foo(\$item);\n}\n\$r = \$s\n    . 'b'\n    |> trim(...);");
        $this->assertPipe(['V:PIPE_CONTINUATION_INDENT'], "foreach (\$items as \$item) {\n    foo(\$item);\n}\n\$r = \$s\n    . 'b'\n        |> trim(...);");
    }

    public function testALineThatBeginsInsideACommentLeavesTheIndentUndecided(): void
    {
        $this->assertPipe(['U:PIPE_INDENT_UNDECIDED'], "/* a\n */ \$r = \$s\n    |> trim(...);");
        $this->assertPipe([], "/* a\n */ \$r = \$s |> trim(...);");
    }

    public function testInlinePipesInsideSubExpressionsNeedNoIndentDecision(): void
    {
        $this->assertPipe([], "\$r = foo(\$a |> trim(...), \$b);");
        $this->assertPipe([], "\$r = [\$a |> trim(...), \$b |> strtoupper(...)];");
        $this->assertPipe([], "\$r = match (\$k) {\n    1 => \$s |> trim(...),\n    default => \$s,\n};");
        $this->assertPipe([], "\$f = fn(string \$s) => \$s |> trim(...);");
        $this->assertPipe([], "\$f = static function (string \$s): string {\n    return \$s |> trim(...);\n};");
    }

    // ---- pipe: boundaries ----

    public function testPipeCharactersInsideStringsCommentsAndHeredocsAreNotPipes(): void
    {
        $this->assertSame([], $this->codes($this->diagnose("\$a = 'x|>y';\n\$b = \"x|>y {\$a}\";\n// x|>y\n/* x |>\n y */\n\$c = <<<TXT\n    a|>b\n    TXT;")));
    }

    public function testBitwiseOrAndLogicalOrAreNotPipes(): void
    {
        $this->assertSame([], $this->codes($this->diagnose("\$x = \$a | \$b || \$c;\n\$y = f(\$a|\$b, \$c||\$d);\n\$z = \$a > \$b | \$c;")));
        $this->assertPipe([], "\$r = f(\$a | \$b, g(\$c |> h(...), \$d || \$e));");
    }

    public function testAValidAndAnInvalidChainInOneFileAreTold(): void
    {
        $source = "\$ok = \$s\n    |> trim(...)\n    |> strtoupper(...);\n\n\$bad = \$s\n        |> trim(...);\n\n\$also = \$s |> trim(...);";
        $found = $this->diagnose($source);
        $this->assertPipeLines(['V:PIPE_CONTINUATION_INDENT'], [10], $found);
    }

    public function testAnUnbalancedStreamIsUnresolvedNeverAccepted(): void
    {
        $host = $this->hostParsesPipes();
        $source = "<?php\n\$r = \$a\n    )\n    |> f(...);\n";
        $this->assertSame($host ? ['U:PIPE_UNBALANCED_STRUCTURE'] : [], $this->codes(SupplementalChecker::check($this->unparsed($source))));
        $inline = "<?php\n\$r = \$a\n)\n |> f(...);\n";
        $this->assertSame($host ? ['U:PIPE_UNBALANCED_STRUCTURE'] : [], $this->codes(SupplementalChecker::check($this->unparsed($inline))));
        $this->assertSame([], $this->codes(SupplementalChecker::check($this->unparsed("<?php\n\$r = \$a |> f(...);\n"))));
        $unowned = "<?php\nuse A {\n    x as y;\n}\n\$r = \$a\n    . 'b'\n    |> f(...);\n";
        $this->assertSame($host ? ['U:PIPE_UNBALANCED_STRUCTURE'] : [], $this->codes(SupplementalChecker::check($this->unparsed($unowned))), 'a brace whose owner is not established is undecided, never a guessed reference');
        $enclosed = "<?php\nif (\n    A {\n        x\n    }\n        . 'b'\n        |> f(...)\n) {\n}\n";
        $this->assertSame($host ? ['U:PIPE_UNBALANCED_STRUCTURE'] : [], $this->codes(SupplementalChecker::check($this->unparsed($enclosed))), 'an owner search that reaches the enclosing group is undecided too');
    }

    public function testAPipeSourceThatThisHostCannotParseIsNeverAccepted(): void
    {
        $outcome = SourceTokenizer::parseContents('pipe.php', self::HEADER . "\$r = \$s |> trim(...);\n");
        if ($this->hostParsesPipes()) {
            $this->assertNotNull($outcome->source, 'PHP 8.5 parses a pipe');

            return;
        }
        $this->assertSame(null, $outcome->source);
        $this->assertNotNull($outcome->diagnostic);
        $this->assertSame('PARSE_FAILURE', $outcome->diagnostic->code);
        $this->assertTrue(str_contains($outcome->diagnostic->message, PHP_VERSION), 'the error names the running PHP version');
    }

    // ---- anonymous class attributes (8, 12.2) ----

    public function testAnAttributeOnTheLineOfNewIsAViolation(): void
    {
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE', 'V:ANONYMOUS_CLASS_DECLARATION_SAME_LINE'], "\$o = new #[Marker] class {\n    public int \$value = 1;\n};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE', 'V:ANONYMOUS_CLASS_DECLARATION_SAME_LINE'], "\$o = new #[Marker] readonly class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE', 'V:ANONYMOUS_CLASS_DECLARATION_SAME_LINE'], "\$o = new /* c */ #[Marker] class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE'], "\$o = new #[Marker(\n    name: 'value',\n)]\n    class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE', 'V:ANONYMOUS_CLASS_DECLARATION_SAME_LINE'], "\$o = new#[Marker] class {};");
    }

    public function testOnlyTheGroupOnTheNewLineIsReported(): void
    {
        $found = $this->diagnose("\$o = new #[A]\n    #[B]\n    class {};");
        $this->assertSame(['V:ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE'], $this->codes($found));
        $this->assertSame(5, $found[0]->line);
    }

    public function testTheFirstAttributeMustStartOnTheLineImmediatelyAfterNew(): void
    {
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_NOT_NEXT_LINE'], "\$o = new\n\n    #[Marker]\n    class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_NOT_NEXT_LINE'], "\$o = new\n    // note\n    #[Marker]\n    class {};");
        $this->assertAnonymous([], "\$o = new\n    #[Marker]\n    class {};");
    }

    public function testAttributesAreIndentedOnceRelativeToTheLineOfNew(): void
    {
        $this->assertAnonymous([], "\$o = new\n    #[Marker]\n    class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT'], "\$o = new\n#[Marker]\nclass {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT'], "\$o = new\n  #[Marker]\n  class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT'], "\$o = new\n        #[Marker]\n        class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT'], "\$o = new\n\t#[Marker]\n\tclass {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT', 'V:ANONYMOUS_CLASS_DECLARATION_INDENT'], "\$o = new\n    #[A]\n  #[B]\n    class {};");
        $this->assertAnonymous([], "foo(\n    new\n        #[Marker]\n        class {},\n);");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT'], "foo(\n    new\n    #[Marker]\n    class {},\n);");
    }

    public function testTheDeclarationStartsOnANewLineAndKeepsTheAttributeIndentation(): void
    {
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_DECLARATION_SAME_LINE'], "\$o = new\n    #[Marker] class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_DECLARATION_SAME_LINE'], "\$o = new\n    #[Marker]\n    #[Other] class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_DECLARATION_SAME_LINE'], "\$o = new\n    #[Marker(\n        name: 'x',\n    )] class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_DECLARATION_INDENT'], "\$o = new\n    #[Marker]\n  class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_DECLARATION_INDENT'], "\$o = new\n    #[Marker]\n        class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_DECLARATION_INDENT'], "\$o = new\n    #[Marker]\n\tclass {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_DECLARATION_INDENT'], "\$o = new\n    #[Marker]\n  readonly class {};");
        $this->assertAnonymous([], "\$o = new\n    #[Marker]\n    readonly class {};");
        $this->assertAnonymous([], "\$o = new\n    #[Marker]\n    class (1, 2) extends \\Foo implements \\Countable {};");
    }

    public function testACommentOnTheSameLineDoesNotExcuseTheIndentationOrPlacementOfAnAttribute(): void
    {
        // A comment that shares the line of a block is also a breach of section 12.2 (the block must be on its own line).
        $own = 'V:ATTRIBUTE_NOT_OWN_LINE';
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT', $own], "\$o = new\n/* note */ #[A]\nclass {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT', 'V:ANONYMOUS_CLASS_DECLARATION_INDENT', $own], "\$o = new\n/* note */ #[A]\n    class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT', $own], "\$o = new\n        /* note */ #[A]\n        class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_DECLARATION_INDENT'], "\$o = new\n    #[A]\n/* note */ class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT', 'V:ANONYMOUS_CLASS_DECLARATION_INDENT', $own], "\$o = new\n    #[A]\n/* note */ #[B]\n    class {};");
        $this->assertAnonymous([$own], "\$o = new\n    /* note */ #[A]\n    class {};");
        $this->assertAnonymous([$own], "\$o = new\n    #[A] // note\n    class {};");
        $this->assertAnonymous([$own], "\$o = new\n    #[A] /* note */\n    class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_NOT_NEXT_LINE'], "\$o = new\n    // note\n    #[A]\n    class {};");
        $this->assertAnonymous([], "\$o = new\n    #[A]\n    // another\n    #[B]\n    class {};");
        $this->assertAnonymous(['U:ANONYMOUS_CLASS_ATTRIBUTE_INDENT_UNDECIDED', $own], "\$o = new\n    #[A]\n    /* a\n b */ #[B]\n    class {};");
    }

    public function testSeparateAttributeBlocksAreOnSeparateLinesWithoutBlankLines(): void
    {
        $this->assertAnonymous([], "\$o = new\n    #[A]\n    #[B]\n    class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_SHARED_LINE'], "\$o = new\n    #[A] #[B]\n    class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_SHARED_LINE'], "\$o = new\n    #[A]#[B]\n    class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_SHARED_LINE'], "\$o = new\n    #[A(\n        1,\n    )] #[B]\n    class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_BLANK_LINE'], "\$o = new\n    #[A]\n\n    #[B]\n    class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_BLANK_LINE'], "\$o = new\n    #[A]\n\n    class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_BLANK_LINE'], "\$o = new\n    #[A]\n    // note\n\n    #[B]\n    class {};");
        $this->assertAnonymous([], "\$o = new\n    #[A]\n    // note\n    #[B]\n    class {};");
        $this->assertAnonymous([], "\$o = new\n    #[A, B]\n    class {};");
        $this->assertAnonymous([], "\$o = new\n    #[Marker(\n        name: 'value',\n    )]\n    #[Other]\n    class {\n        public int \$value = 1;\n    };");
    }

    public function testAttributesOfNestedAnonymousClassesAreEachMeasuredFromTheirOwnNew(): void
    {
        $nested = "\$o = new\n    #[Outer]\n    class {\n        public function make(): object\n        {\n            return new\n                #[Inner]\n                class {};\n        }\n    };";
        $this->assertAnonymous([], $nested);
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT'], str_replace("\n                #[Inner]\n                class", "\n            #[Inner]\n            class", $nested));
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT'], str_replace("\n    #[Outer]\n    class", "\n#[Outer]\nclass", $nested));
    }

    public function testAnonymousClassesWithoutAttributesAreNotExamined(): void
    {
        $shapes = [
            "\$o = new class {};",
            "\$o = new class (1, 2) {\n    public function __construct(public int \$a, public int \$b) {}\n};",
            "\$o = new readonly class {};",
            "\$o = new Foo();\n#[Marker]\nfinal class Named {}",
            "\$s = 'new #[Marker] class {}';\n// new #[Marker] class {}\n\$h = <<<TXT\n    new #[Marker] class {}\n    TXT;",
        ];
        foreach ($shapes as $shape) {
            $this->assertSame([], $this->codes($this->diagnose($shape)), $shape);
        }
    }

    public function testTheSameConstructTwiceWithOnlyOneWrongIsReportedOnce(): void
    {
        $found = $this->diagnose("\$a = new\n    #[Marker]\n    class {};\n\$b = new\n#[Marker]\nclass {};");
        $this->assertSame(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT'], $this->codes($found));
        $this->assertSame(9, $found[0]->line);
        $same = $this->diagnose("\$a = new\n    #[Marker]\n    class {};\n\$b = new #[Marker] class {};");
        $this->assertSame(['V:ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE', 'V:ANONYMOUS_CLASS_DECLARATION_SAME_LINE'], $this->codes($same));
        $this->assertSame([8, 8], array_map(static fn(Diagnostic $diagnostic): int => $diagnostic->line, $same));
    }

    public function testALineOfNewThatBeginsInsideACommentLeavesTheIndentUndecidedButNotTheLineRules(): void
    {
        $found = $this->diagnose("/* a\n */ \$o = new\n#[Marker]\nclass {};");
        $this->assertSame(['U:ANONYMOUS_CLASS_ATTRIBUTE_INDENT_UNDECIDED'], $this->codes($found));
        $line = $this->diagnose("/* a\n */ \$o = new #[Marker]\n    class {};");
        $this->assertSame(['U:ANONYMOUS_CLASS_ATTRIBUTE_INDENT_UNDECIDED', 'V:ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE'], $this->codes($line));
    }

    public function testAnUnclosedOrDanglingAttributeAfterNewIsUnresolved(): void
    {
        $unclosed = SupplementalChecker::check($this->unparsed("<?php\n\$o = new\n    #[Marker\n    class {};\n"));
        $this->assertSame(['U:ANONYMOUS_CLASS_ATTRIBUTE_UNSUPPORTED'], $this->codes($unclosed));
        $dangling = SupplementalChecker::check($this->unparsed("<?php\n\$o = new\n    #[Marker]\n    Foo;\n"));
        $this->assertSame(['U:ANONYMOUS_CLASS_ATTRIBUTE_UNSUPPORTED'], $this->codes($dangling));
        $atEnd = SupplementalChecker::check($this->unparsed("<?php\n\$o = new\n    #[Marker]"));
        $this->assertSame(['U:ANONYMOUS_CLASS_ATTRIBUTE_UNSUPPORTED'], $this->codes($atEnd));
    }

    public function testAViolationAndAnUnresolvedShapeAreBothKept(): void
    {
        $found = SupplementalChecker::check($this->unparsed("<?php\n\$o = new #[Marker\n    class {};\n"));
        $this->assertSame(['U:ANONYMOUS_CLASS_ATTRIBUTE_UNSUPPORTED', 'V:ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE'], $this->codes($found));
    }

    // ---- yield from arrays (11) ----

    public function testTheOpeningBracketOfAMultiLineArrayMustNotBeOnItsOwnLine(): void
    {
        $own = 'V:YIELD_FROM_ARRAY_OPENER_OWN_LINE';
        $this->assertSame([$own], $this->codes($this->diagnose("function g(): Generator\n{\n    yield from\n        [\n            1,\n            2,\n        ];\n}")));
        $this->assertSame([$own], $this->codes($this->diagnose("function g(): Generator\n{\n    yield from\n        array(\n            1,\n        );\n}")));
        $this->assertSame([$own], $this->codes($this->diagnose("function g(): Generator\n{\n    \$x = yield from // note\n        [\n            1,\n        ];\n}")));
        $this->assertSame([$own], $this->codes($this->diagnose("function g(): Generator\n{\n    yield from /* c */\n        [\n            1,\n        ];\n}")));
        $this->assertSame([$own], $this->codes($this->diagnose("function g(): Generator\n{\n    yield from\n    [\n        1,\n    ];\n}")));
        // A first value on the line of the bracket is a separate breach of section 11 (ArrayLayoutChecker), kept beside it.
        $this->assertSame(['V:ARRAY_FIRST_VALUE_SAME_LINE', $own], $this->codes($this->diagnose("function g(): Generator\n{\n    yield from\n        [1,\n            2,\n        ];\n}")));
        $this->assertSame([$own], $this->codes($this->diagnose("function g(): Generator\n{\n    yield\n        from\n        [\n            1,\n        ];\n}")));
    }

    public function testABracketAfterAClosingGroupIsJudgedByTheOwnerOfThatGroup(): void
    {
        $breaches = ['V:ARRAY_CLOSER_NOT_ON_NEXT_LINE', 'V:ARRAY_FIRST_VALUE_SAME_LINE'];
        $literal = "[1,\n    2];";
        // After a statement block or a control header the bracket begins a statement: its array is an array declaration.
        $statements = [
            'after an if block' => "if (\$x) {\n    \$y = 1;\n}\n$literal",
            'after an else block' => "if (\$x) {\n    \$y = 1;\n} else {\n    \$y = 2;\n}\n$literal",
            'after a while block' => "while (\$x) {\n    break;\n}\n$literal",
            'after a foreach block' => "foreach (\$xs as \$x) {\n    echo \$x;\n}\n$literal",
            'after a named function' => "function f(): void\n{\n    return;\n}\n$literal",
            'after a class' => "final class C\n{\n    public int \$p = 1;\n}\n$literal",
            'after a bare block' => "{\n    \$y = 1;\n}\n$literal",
            'after a brace-less if header' => "if (\$x) $literal",
            'after a brace-less while header' => "while (\$x) $literal",
            'after a brace-less foreach header' => "foreach (\$xs as \$x) $literal",
            'after try catch' => "try {\n    \$y = 1;\n} catch (Exception \$e) {\n    \$y = 2;\n}\n$literal",
        ];
        foreach ($statements as $label => $shape) {
            $this->assertSame($breaches, $this->codes($this->diagnose($shape)), $label);
        }
        // After an operand the bracket is an index access, never an array declaration.
        $accesses = [
            'after a call' => "foo()[\n    0\n];",
            'after a parenthesized expression' => "\$x = (\$a ?? \$b)[\n    0];",
            'after a closure call' => "\$x = (function () {\n    return [1];\n})()[\n    0];",
            'after a parenthesized match' => "\$x = (match (\$a) {\n    1 => [1],\n    default => [2],\n})[\n    0];",
            'after a member name' => "\$x = \$o->{\$name}[\n    0];",
            'after an interpolated string' => "\$x = \"\$s\"[\n    0];",
            'after a braced interpolated string' => "\$x = \"{\$s}\"[\n    0];",
            'after a variable' => "\$x = \$a[\n    0];",
            'after a constant' => "\$x = FOO[\n    0];",
            'after an index' => "\$x = \$a[0][\n    1];",
        ];
        foreach ($accesses as $label => $shape) {
            $this->assertSame([], $this->codes($this->diagnose($shape)), $label);
        }
        // A brace whose owner the structure does not establish is neither a violation nor an accept.
        $this->assertSame(['U:ARRAY_UNSUPPORTED'], $this->codes(SupplementalChecker::check($this->unparsed("<?php\n\$x = 1 {\n}\n[1,\n    2];\n"))));
        $this->assertSame([], $this->codes(SupplementalChecker::check($this->unparsed("<?php\n\$x = 1 {\n}\n[1, 2];\n"))), 'a one-line group has no layout rule to decide');
    }

    public function testAnArrayThatOpensOnTheLineOfYieldFromIsValid(): void
    {
        $shapes = [
            "function g(): Generator\n{\n    yield from [\n        1,\n        2,\n    ];\n}",
            "function g(): Generator\n{\n    yield from [1, 2];\n}",
            "function g(): Generator\n{\n    yield from array(\n        1,\n    );\n}",
            "function g(): Generator\n{\n    yield from /* c */ [\n        1,\n    ];\n}",
            "function g(): Generator\n{\n    yield from /* a\n    b */ [\n        1,\n    ];\n}",
            "function g(): Generator\n{\n    \$x = yield from [\n        1,\n    ];\n}",
            "function g(): Generator\n{\n    yield\n        from [\n            1,\n        ];\n}",
            "function g(): Generator\n{\n    yield from [\n        [\n            1,\n        ],\n        [2],\n    ];\n}",
        ];
        foreach ($shapes as $shape) {
            $this->assertSame([], $this->codes($this->diagnose($shape)), $shape);
        }
    }

    public function testAnArrayOnALaterLineThatIsNotSplitAcrossLinesIsNotApplicable(): void
    {
        $this->assertSame([], $this->codes($this->diagnose("function g(): Generator\n{\n    yield from\n        [1, 2];\n}")));
        $this->assertSame([], $this->codes($this->diagnose("function g(): Generator\n{\n    yield from /* c */\n        [1, 2];\n}")));
        $this->assertSame([], $this->codes($this->diagnose("function g(): Generator\n{\n    yield from\n        array(1, 2);\n}")));
        // Not applicable to `yield from`; the general array layout check judges this shape on its own (first value and closing bracket).
        $this->assertSame(['V:ARRAY_CLOSER_NOT_ON_NEXT_LINE', 'V:ARRAY_FIRST_VALUE_SAME_LINE'], $this->codes($this->diagnose("function g(): Generator\n{\n    yield from [1,\n        2];\n}")));
    }

    public function testOperandsThatAreNotArrayLiteralsAreNotExamined(): void
    {
        $shapes = [
            "function g(): Generator\n{\n    yield from foo();\n}",
            "function g(): Generator\n{\n    yield from\n        foo();\n}",
            "function g(): Generator\n{\n    yield from \$items;\n}",
            "function g(): Generator\n{\n    yield from\n        \$items;\n}",
            "function g(): Generator\n{\n    yield from (\n        [\n            1,\n        ]\n    );\n}",
            "function g(): Generator\n{\n    yield 1;\n    yield [\n        1,\n    ];\n}",
            "\$s = 'yield from\n[1,\n2]';\n// yield from\n// [1,\n// 2]\n\$h = <<<TXT\n    yield from\n    [1,\n    2]\n    TXT;",
        ];
        foreach ($shapes as $shape) {
            $this->assertSame([], $this->codes($this->diagnose($shape)), $shape);
        }
    }

    public function testTwoYieldsWithOnlyOneWrongAreReportedOnce(): void
    {
        $found = $this->diagnose("function g(): Generator\n{\n    yield from [\n        1,\n    ];\n    yield from\n        [\n            2,\n        ];\n}");
        $this->assertSame(['V:YIELD_FROM_ARRAY_OPENER_OWN_LINE'], $this->codes($found));
        $this->assertSame(11, $found[0]->line);
    }

    public function testAnIncompleteYieldFromIsUnresolved(): void
    {
        $this->assertSame(['U:YIELD_FROM_UNSUPPORTED'], $this->codes(SupplementalChecker::check($this->unparsed("<?php\nyield from"))));
        $this->assertSame(['U:YIELD_FROM_UNSUPPORTED'], $this->codes(SupplementalChecker::check($this->unparsed("<?php\nyield from [\n    1,\n"))));
        $this->assertSame(['U:YIELD_FROM_UNSUPPORTED'], $this->codes(SupplementalChecker::check($this->unparsed("<?php\nyield from array(\n    1,\n"))));
        $this->assertSame([], $this->codes(SupplementalChecker::check($this->unparsed("<?php\nyield from array"))));
    }

    // ---- composition ----

    public function testALaterFileWithAViolationIsReportedAfterACleanFile(): void
    {
        $clean = $this->parse('clean.php', "function g(): Generator\n{\n    yield from [\n        1,\n    ];\n}\n\$o = new\n    #[Marker]\n    class {};");
        $dirty = $this->parse('dirty.php', "\$o = new #[Marker] class {};");
        $found = SupplementalChecker::verify([$clean, $dirty]);
        $this->assertSame(['V:ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE', 'V:ANONYMOUS_CLASS_DECLARATION_SAME_LINE'], $this->codes($found));
        $this->assertSame('dirty.php', $found[0]->path);
        $this->assertSame([], SupplementalChecker::verify([$clean, $clean]));
    }

    public function testEveryObligationIsReportedTogetherFromOneFile(): void
    {
        $body = "\$o = new #[Marker] class {};\nfunction g(): Generator\n{\n    yield from\n        [\n            1,\n        ];\n}";
        $this->assertSame(
            ['V:ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE', 'V:ANONYMOUS_CLASS_DECLARATION_SAME_LINE', 'V:YIELD_FROM_ARRAY_OPENER_OWN_LINE'],
            $this->codes($this->diagnose($body)),
        );
        $both = $this->hostParsesPipes() ? ["\$r = \$s|>f(...);\n" . $body, ['V:ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE', 'V:ANONYMOUS_CLASS_DECLARATION_SAME_LINE', 'V:PIPE_SPACING', 'V:YIELD_FROM_ARRAY_OPENER_OWN_LINE']] : null;
        if ($both !== null) {
            $this->assertSame($both[1], $this->codes($this->diagnose($both[0])));
        }
    }

    // ---- helpers ----

    /**
     * Asserts the verdict of a pipe source: the real codes on a host that parses pipes, otherwise the explicit tokenizer
     * error that a host older than the syntax produces (the source is never accepted).
     *
     * @param list<string> $expected
     */
    private function assertPipe(array $expected, string $body): void
    {
        $this->assertSame($this->hostParsesPipes() ? $expected : ['E:PARSE_FAILURE'], $this->codes($this->diagnose($body)), $body);
    }

    /**
     * Asserts the codes of a complete source, without the standard file header.
     *
     * @param list<string> $expected
     */
    private function assertPipeSource(array $expected, string $source): void
    {
        $outcome = SourceTokenizer::parseContents('s.php', $source);
        $found = $outcome->source === null ? ($outcome->diagnostic === null ? [] : [$outcome->diagnostic]) : SupplementalChecker::check($outcome->source);
        $this->assertSame($this->hostParsesPipes() ? $expected : ['E:PARSE_FAILURE'], $this->codes($found), $source);
    }

    /**
     * Asserts the codes of an anonymous class source inside the standard file header.
     *
     * @param list<string> $expected
     */
    private function assertAnonymous(array $expected, string $body): void
    {
        $this->assertSame($expected, $this->codes($this->diagnose($body)), $body);
    }

    /**
     * @param list<string> $codes
     * @param list<int> $lines
     * @param list<Diagnostic> $found
     */
    private function assertPipeLines(array $codes, array $lines, array $found): void
    {
        if (!$this->hostParsesPipes()) {
            $this->assertSame(['E:PARSE_FAILURE'], $this->codes($found));

            return;
        }
        $this->assertSame($codes, $this->codes($found));
        $this->assertSame($lines, array_map(static fn(Diagnostic $diagnostic): int => $diagnostic->line, $found));
    }

    private function hostParsesPipes(): bool
    {
        return version_compare((string) phpversion(), '8.5.0', '>=');
    }

    /**
     * Parses a body inside the standard file header and checks it; a source the host cannot parse yields the tokenizer error.
     *
     * @return list<Diagnostic>
     */
    private function diagnose(string $body): array
    {
        $outcome = SourceTokenizer::parseContents('s.php', self::HEADER . $body . "\n");
        if ($outcome->source === null) {
            return $outcome->diagnostic === null ? [] : [$outcome->diagnostic];
        }

        return SupplementalChecker::check($outcome->source);
    }

    private function parse(string $path, string $body): ParsedSource
    {
        $outcome = SourceTokenizer::parseContents($path, self::HEADER . $body . "\n");
        $this->assertNotNull($outcome->source, "$path must parse");

        return $outcome->source;
    }

    /**
     * Tokenizes without the engine's grammar parse, to reach shapes that a valid program can never contain.
     */
    private function unparsed(string $contents): ParsedSource
    {
        $tokens = [];
        foreach (\PhpToken::tokenize($contents) as $token) {
            $tokens[] = $token;
        }

        return new ParsedSource('u.php', $tokens);
    }

    /**
     * @param list<Diagnostic> $found
     *
     * @return list<string>
     */
    private function codes(array $found): array
    {
        $codes = [];
        foreach ($found as $diagnostic) {
            $codes[] = strtoupper($diagnostic->outcome->name[0]) . ':' . $diagnostic->code;
        }
        sort($codes, SORT_STRING);

        return $codes;
    }
}
