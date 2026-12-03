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
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT'], "\$o = new\n/* note */ #[A]\nclass {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT', 'V:ANONYMOUS_CLASS_DECLARATION_INDENT'], "\$o = new\n/* note */ #[A]\n    class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT'], "\$o = new\n        /* note */ #[A]\n        class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_DECLARATION_INDENT'], "\$o = new\n    #[A]\n/* note */ class {};");
        $this->assertAnonymous(['V:ANONYMOUS_CLASS_ATTRIBUTE_INDENT', 'V:ANONYMOUS_CLASS_DECLARATION_INDENT'], "\$o = new\n    #[A]\n/* note */ #[B]\n    class {};");
        $this->assertAnonymous([], "\$o = new\n    /* note */ #[A]\n    class {};");
        $this->assertAnonymous([], "\$o = new\n    #[A]\n    // another\n    #[B]\n    class {};");
        $this->assertAnonymous(['U:ANONYMOUS_CLASS_ATTRIBUTE_INDENT_UNDECIDED'], "\$o = new\n    #[A]\n    /* a\n b */ #[B]\n    class {};");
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
            "\$o = new Foo(#[Param] fn() => 1);",
            "\$o = new class (#[Param] fn() => 1) {};",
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
        $this->assertSame([$own], $this->codes($this->diagnose("function g(): Generator\n{\n    yield from\n        [1,\n            2,\n        ];\n}")));
        $this->assertSame([$own], $this->codes($this->diagnose("function g(): Generator\n{\n    yield\n        from\n        [\n            1,\n        ];\n}")));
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
        $this->assertSame([], $this->codes($this->diagnose("function g(): Generator\n{\n    yield from [1,\n        2];\n}")));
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
        return new ParsedSource('u.php', array_values(\PhpToken::tokenize($contents)));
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
