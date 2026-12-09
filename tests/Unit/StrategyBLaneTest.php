<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Report\RequiredChecks;
use Maatify\PerCsKit\Source\SourceFile;
use Maatify\PerCsKit\StrategyB\FixerLane;
use Maatify\PerCsKit\StrategyB\FixerRunResult;
use Maatify\PerCsKit\StrategyB\LaneResult;
use Maatify\PerCsKit\StrategyB\StrategyBLane;
use Maatify\PerCsKit\Tests\Fake\FakeFixerRunner;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * Strategy B accounting with a scripted tool: every change must be attributed to one permitted pattern, and anything
 * else is a violation or an error, never an accept.
 */
final class StrategyBLaneTest extends TestCase
{
    private const string ANON = "<?php\n\$o = new #[Marker(\n    name: 1,\n)] class {};\n";
    private const string ANON_JOINED = "<?php\n\$o = new #[Marker(name: 1, )] class {};\n";
    private const string PARAMS = "<?php\nfunction f(\n    int \$a,\n\n    #[M(2)] int \$b,\n): void {}\n";
    private const string PARAMS_FIXED = "<?php\nfunction f(\n    int \$a,\n    #[M(2)] int \$b,\n): void {}\n";

    /**
     * @return list<string>
     */
    private function codes(LaneResult $result): array
    {
        return array_map(static fn(Diagnostic $d): string => ($d->outcome === Outcome::Violation ? 'V:' : ($d->outcome === Outcome::Error ? 'E:' : 'U:')) . $d->code, $result->diagnostics);
    }

    /**
     * @param array<string, array{string, string}> $rewrites
     * @param array<string, string> $sources
     */
    private function lane(FixerLane $lane, array $sources, array $rewrites): LaneResult
    {
        $files = [];
        foreach ($sources as $path => $contents) {
            $files[] = new SourceFile($path, $contents);
        }

        return (new StrategyBLane(FakeFixerRunner::rewriting($rewrites)))->verify($lane, $files);
    }

    public function testATreeThatTheToolLeavesUnchangedIsAccepted(): void
    {
        foreach (FixerLane::cases() as $lane) {
            $result = $this->lane($lane, ['a.php' => self::ANON], []);
            $this->assertSame([], $this->codes($result), $lane->value);
            $this->assertSame(Outcome::Accepted, $result->outcome());
            $this->assertSame([1, 0, 0], [$result->examined, $result->changedFiles, $result->acceptedEdits]);
        }
    }

    public function testNoSourceIsNeverAnAccept(): void
    {
        $result = (new StrategyBLane(FakeFixerRunner::rewriting([])))->verify(FixerLane::ClassDefinition, []);
        $this->assertSame(['U:STRATEGY_B_NO_SOURCE'], $this->codes($result));
        $this->assertSame(Outcome::Unresolved, $result->outcome());
    }

    public function testTheAnonymousClassAttributeJoinIsTheOnlyPermittedClassDefinitionEdit(): void
    {
        $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => self::ANON], ['a.php' => [self::ANON, self::ANON_JOINED]]);
        $this->assertSame([], $this->codes($result));
        $this->assertSame(Outcome::Accepted, $result->outcome());
        $this->assertSame([1, 2], [$result->changedFiles, $result->acceptedEdits], 'both line breaks of the attribute are accounted');
    }

    public function testTheParameterAttributeBlankLineDeletionIsTheOnlyPermittedMethodArgumentEdit(): void
    {
        $result = $this->lane(FixerLane::MethodArgumentSpace, ['a.php' => self::PARAMS], ['a.php' => [self::PARAMS, self::PARAMS_FIXED]]);
        $this->assertSame([], $this->codes($result));
        $this->assertSame([1, 1], [$result->changedFiles, $result->acceptedEdits]);
    }

    public function testEachRulesPatternIsRejectedInTheOtherLane(): void
    {
        $join = $this->lane(FixerLane::MethodArgumentSpace, ['a.php' => self::ANON], ['a.php' => [self::ANON, self::ANON_JOINED]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT', 'V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($join));
        $blank = $this->lane(FixerLane::ClassDefinition, ['a.php' => self::PARAMS], ['a.php' => [self::PARAMS, self::PARAMS_FIXED]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($blank));
    }

    public function testAnExtraEditInTheSameFileOrConstructStaysAViolation(): void
    {
        $source = "<?php\n\$o = new #[Marker(\n    name: 1,\n)] class {};\n\$x = foo(1,   2);\n";
        $fixed = "<?php\n\$o = new #[Marker(name: 1, )] class {};\n\$x = foo(1, 2);\n";
        $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => $source], ['a.php' => [$source, $fixed]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($result), 'the unrelated spacing edit is not excused by the join');
        $this->assertSame(2, $result->acceptedEdits);
        $this->assertSame(5, $result->diagnostics[0]->line);

        $sameConstruct = "<?php\n\$o = new #[Marker(\n    name: 1,\n)] class {};\n";
        $widened = "<?php\n\$o = new #[Marker(name: 1, )]  class {};\n";
        $second = $this->lane(FixerLane::ClassDefinition, ['a.php' => $sameConstruct], ['a.php' => [$sameConstruct, $widened]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($second), 'an extra edit beside the attribute');
    }

    public function testTheBlankLineDeletionIsNotExcusedByAnExtraEditNextToIt(): void
    {
        $source = "<?php\nfunction f(\n    int \$a,\n\n    #[M(2)] int \$b,\n): void {}\nfunction g(int   \$a): void {}\n";
        $fixed = "<?php\nfunction f(\n    int \$a,\n    #[M(2)] int \$b,\n): void {}\nfunction g(int \$a): void {}\n";
        $result = $this->lane(FixerLane::MethodArgumentSpace, ['a.php' => $source], ['a.php' => [$source, $fixed]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($result));
        $this->assertSame(1, $result->acceptedEdits);
    }

    public function testIdenticalLookingConstructsAreJudgedByTheirOwnContext(): void
    {
        $inParameters = "function f(\n    int \$a,\n\n    #[M(2)] int \$b,\n): void {}\n";
        $inCall = "\$r = g(\n    1,\n\n    #[M(2)] fn() => 1,\n);\n";
        $source = "<?php\n" . $inParameters . $inCall . $inParameters;
        $both = str_replace(",\n\n    #[M(2)]", ",\n    #[M(2)]", $source);
        $result = $this->lane(FixerLane::MethodArgumentSpace, ['a.php' => $source], ['a.php' => [$source, $both]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($result), 'only the call argument is outside a parameter list');
        $this->assertSame(10, $result->diagnostics[0]->line);
        $this->assertSame(2, $result->acceptedEdits, 'the two parameter lists are accepted');
    }

    public function testNestedAttributesAndArgumentsAreAttributedToTheirOwnContext(): void
    {
        $source = "<?php\n\$o = new #[Outer(\n    items: [1,\n        2],\n    child: new Inner(\n        1,\n    ),\n)] class {};\n";
        $fixed = "<?php\n\$o = new #[Outer(items: [1, 2], child: new Inner(1, ), )] class {};\n";
        $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => $source], ['a.php' => [$source, $fixed]]);
        $this->assertSame([], $this->codes($result), 'every line break inside the anonymous-class attribute, at any depth');
        $this->assertSame(Outcome::Accepted, $result->outcome());

        $named = "<?php\n#[Outer(\n    items: 1,\n)]\nclass Named {}\n";
        $joined = "<?php\n#[Outer(items: 1, )]\nclass Named {}\n";
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT', 'V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($this->lane(FixerLane::ClassDefinition, ['a.php' => $named], ['a.php' => [$named, $joined]])), 'an attribute of a named class is not the permitted context');
    }

    public function testUnrelatedDeclarationAndCallContextsAreViolations(): void
    {
        $cases = [
            'array' => ["<?php\n\$a = [\n    1,\n\n    #[M] fn() => 1,\n];\n", "<?php\n\$a = [\n    1,\n    #[M] fn() => 1,\n];\n"],
            'call' => ["<?php\nfoo(\n    1,\n\n    #[M] fn() => 1,\n);\n", "<?php\nfoo(\n    1,\n    #[M] fn() => 1,\n);\n"],
            'not an attribute' => ["<?php\nfunction f(\n    int \$a,\n\n    int \$b,\n): void {}\n", "<?php\nfunction f(\n    int \$a,\n    int \$b,\n): void {}\n"],
            'comment between' => ["<?php\nfunction f(\n    int \$a, // keep\n\n    #[M] int \$b,\n): void {}\n", "<?php\nfunction f(\n    int \$a, // keep\n    #[M] int \$b,\n): void {}\n"],
            'two blank lines removed' => ["<?php\nfunction f(\n    int \$a,\n\n\n    #[M] int \$b,\n): void {}\n", "<?php\nfunction f(\n    int \$a,\n    #[M] int \$b,\n): void {}\n"],
            'attribute not first on its line' => ["<?php\nfunction f(int \$a,\n\n    #[M] int \$b): void {}\n", "<?php\nfunction f(int \$a,\n    #[M] int \$b): void {}\n"],
        ];
        $expected = ['array' => 1, 'call' => 1, 'not an attribute' => 1, 'comment between' => 1, 'two blank lines removed' => 1, 'attribute not first on its line' => 0];
        foreach ($cases as $name => [$source, $fixed]) {
            $result = $this->lane(FixerLane::MethodArgumentSpace, ['a.php' => $source], ['a.php' => [$source, $fixed]]);
            $this->assertSame($expected[$name] === 1 ? ['V:STRATEGY_B_UNCLASSIFIED_EDIT'] : [], $this->codes($result), $name);
        }
    }

    public function testALaterFilesViolationIsNotHiddenByAnEarlierAcceptedFile(): void
    {
        $result = $this->lane(
            FixerLane::ClassDefinition,
            ['a.php' => self::ANON, 'b.php' => self::ANON, 'c.php' => self::PARAMS],
            ['a.php' => [self::ANON, self::ANON_JOINED], 'c.php' => [self::PARAMS, self::PARAMS_FIXED]],
        );
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($result));
        $this->assertSame('c.php', $result->diagnostics[0]->path);
        $this->assertSame([3, 2, 2], [$result->examined, $result->changedFiles, $result->acceptedEdits]);
        $this->assertSame(Outcome::Violation, $result->outcome());
    }

    public function testAJoinInsideAMultiLineStringInAnAttributeIsATokenDifference(): void
    {
        $source = "<?php\n\$o = new #[Marker('a\nb')] class {};\n";
        $joined = "<?php\n\$o = new #[Marker('a b')] class {};\n";
        $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => $source], ['a.php' => [$source, $joined]]);
        $this->assertSame(['V:STRATEGY_B_TOKEN_DIFFERENCE'], $this->codes($result), 'witness 1: a string literal is not whitespace');
        $this->assertSame(2, $result->diagnostics[0]->line);
    }

    public function testAJoinThatMovesCodeIntoACommentOrFusesTokensIsATokenDifference(): void
    {
        $comment = "<?php\n\$o = new #[Marker( // why\n    1,\n)] class {};\n";
        $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => $comment], ['a.php' => [$comment, "<?php\n\$o = new #[Marker( // why 1, )] class {};\n"]]);
        $this->assertSame(['E:STRATEGY_B_REWRITE_UNPARSABLE'], $this->codes($result));
        $fuse = "<?php\n\$x = 1 .\n 2;\n";
        $this->assertSame(['V:STRATEGY_B_TOKEN_DIFFERENCE'], $this->codes($this->lane(FixerLane::ClassDefinition, ['a.php' => $fuse], ['a.php' => [$fuse, "<?php\n\$x = 1.2;\n"]])));
    }

    public function testAnyChangeFromTheBaseComponentIsAViolation(): void
    {
        $source = "<?php\n\$x = foo(1,   2);\n";
        $result = $this->lane(FixerLane::OtherRules, ['a.php' => $source], ['a.php' => [$source, "<?php\n\$x = foo(1, 2);\n"]]);
        $this->assertSame(['V:STRATEGY_B_BASE_RULE_DIFFERENCE'], $this->codes($result));
        $joined = $this->lane(FixerLane::OtherRules, ['a.php' => self::ANON], ['a.php' => [self::ANON, self::ANON_JOINED]]);
        $this->assertSame(['V:STRATEGY_B_BASE_RULE_DIFFERENCE'], $this->codes($joined), 'the base component permits no pattern');
        $this->assertSame(0, $joined->acceptedEdits);
    }

    public function testAToolFailureAnAddedOrRemovedFileOrAnUnparsableRewriteIsAnError(): void
    {
        $files = [new SourceFile('a.php', self::ANON), new SourceFile('b.php', self::ANON)];
        $failure = new Diagnostic(Outcome::Error, 'STRATEGY_B_TOOL_FAILED', '', 0, 'exit 64');
        $failed = (new StrategyBLane(new FakeFixerRunner(static fn(): FixerRunResult => FixerRunResult::failed($failure))))->verify(FixerLane::ClassDefinition, $files);
        $this->assertSame(['E:STRATEGY_B_TOOL_FAILED'], $this->codes($failed));

        $added = (new StrategyBLane(new FakeFixerRunner(static fn(): FixerRunResult => FixerRunResult::completed(['a.php' => self::ANON, 'b.php' => self::ANON, 'c.php' => '<?php']))))->verify(FixerLane::ClassDefinition, $files);
        $this->assertSame(['E:STRATEGY_B_TREE_CHANGED'], $this->codes($added));
        $removed = (new StrategyBLane(new FakeFixerRunner(static fn(): FixerRunResult => FixerRunResult::completed(['a.php' => self::ANON]))))->verify(FixerLane::ClassDefinition, $files);
        $this->assertSame(['E:STRATEGY_B_TREE_CHANGED'], $this->codes($removed));
        $renamed = (new StrategyBLane(new FakeFixerRunner(static fn(): FixerRunResult => FixerRunResult::completed(['a.php' => self::ANON, 'x.php' => self::ANON]))))->verify(FixerLane::ClassDefinition, $files);
        $this->assertSame(['E:STRATEGY_B_TREE_CHANGED'], $this->codes($renamed));

        $broken = $this->lane(FixerLane::ClassDefinition, ['a.php' => self::ANON], ['a.php' => [self::ANON, "<?php\n\$o = new #[Marker(  class {};\n"]]);
        $this->assertSame(['E:STRATEGY_B_REWRITE_UNPARSABLE'], $this->codes($broken));
        foreach ([$failed, $added, $removed, $broken] as $result) {
            $this->assertSame(Outcome::Error, $result->outcome());
        }
    }

    public function testOnlyAFindingThatPreventsTheJudgementMakesALaneIncomplete(): void
    {
        // An unparsable rewrite cannot establish a token comparison: the lane did not complete.
        $broken = $this->lane(FixerLane::ClassDefinition, ['a.php' => self::ANON], ['a.php' => [self::ANON, "<?php\n\$o = new #[Marker(  class {};\n"]]);
        $this->assertSame(['E:STRATEGY_B_REWRITE_UNPARSABLE'], $this->codes($broken));
        $this->assertTrue(!$broken->completed);
        // A valid negative judgement is a completed one.
        $unclassified = $this->lane(FixerLane::ClassDefinition, ['a.php' => self::PARAMS], ['a.php' => [self::PARAMS, self::PARAMS_FIXED]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($unclassified));
        $this->assertTrue($unclassified->completed);
        $fuse = "<?php\n\$x = 1 .\n 2;\n";
        $tokens = $this->lane(FixerLane::ClassDefinition, ['a.php' => $fuse], ['a.php' => [$fuse, "<?php\n\$x = 1.2;\n"]]);
        $this->assertSame(['V:STRATEGY_B_TOKEN_DIFFERENCE'], $this->codes($tokens));
        $this->assertTrue($tokens->completed);
        $base = $this->lane(FixerLane::OtherRules, ['a.php' => self::ANON], ['a.php' => [self::ANON, self::ANON_JOINED]]);
        $this->assertSame(['V:STRATEGY_B_BASE_RULE_DIFFERENCE'], $this->codes($base));
        $this->assertTrue($base->completed);
        // One unparsable file among accepted ones leaves the whole lane incomplete, and its violations stay reported.
        $mixed = $this->lane(
            FixerLane::ClassDefinition,
            ['a.php' => self::ANON, 'b.php' => self::PARAMS, 'c.php' => self::ANON],
            ['a.php' => [self::ANON, self::ANON_JOINED], 'b.php' => [self::PARAMS, self::PARAMS_FIXED], 'c.php' => [self::ANON, "<?php\n\$o = new #[Marker(  class {};\n"]],
        );
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT', 'E:STRATEGY_B_REWRITE_UNPARSABLE'], $this->codes($mixed));
        $this->assertTrue(!$mixed->completed);
        $this->assertSame(Outcome::Error, $mixed->outcome());
    }

    public function testAnUnparsableOriginalStopsTheLaneBeforeAnyRun(): void
    {
        $runner = FakeFixerRunner::rewriting([]);
        $result = (new StrategyBLane($runner))->verify(FixerLane::ClassDefinition, [new SourceFile('ok.php', self::ANON), new SourceFile('bad.php', "<?php\n\$x = (;\n")]);
        $this->assertSame(['E:PARSE_FAILURE'], $this->codes($result));
        $this->assertSame([], $runner->calls, 'the tool is not run when an original cannot be read');
    }

    public function testTheRunnerGetsTheOriginalBytesAndTheResultIsDeterministic(): void
    {
        $files = [new SourceFile('a.php', self::ANON), new SourceFile('b.php', self::PARAMS)];
        $runner = FakeFixerRunner::rewriting(['a.php' => [self::ANON, self::ANON_JOINED]]);
        $lane = new StrategyBLane($runner);
        $first = $lane->verify(FixerLane::ClassDefinition, $files);
        $second = $lane->verify(FixerLane::ClassDefinition, $files);
        $this->assertSame(Outcome::Accepted, $first->outcome());
        $this->assertSame($first->diagnostics, $second->diagnostics);
        $this->assertSame(2, count($runner->calls));
        $this->assertSame([self::ANON, self::PARAMS], array_map(static fn(SourceFile $file): string => $file->contents, $runner->calls[0][1]));
        $this->assertSame(['a.php', 'b.php'], array_map(static fn(SourceFile $file): string => $file->path, $runner->calls[1][1]));
    }

    public function testOnlyAJoinToNothingOrOneSpaceInsideTheAttributeIsPermitted(): void
    {
        $spacing = $this->lane(FixerLane::ClassDefinition, ['a.php' => self::ANON], ['a.php' => [self::ANON, "<?php\n\$o = new #[Marker(\n    name:  1,\n)] class {};\n"]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($spacing), 'a gap without a line break is not a join');
        $inline = "<?php\n\$o = new #[Marker(name: 1)] class {};\n";
        $tight = $this->lane(FixerLane::ClassDefinition, ['a.php' => $inline], ['a.php' => [$inline, "<?php\n\$o = new #[Marker(name:1)] class {};\n"]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($tight), 'removing a space that had no line break is not a join');
        $wide = $this->lane(FixerLane::ClassDefinition, ['a.php' => self::ANON], ['a.php' => [self::ANON, "<?php\n\$o = new #[Marker(  name: 1,\n)] class {};\n"]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($wide), 'a join that leaves two spaces is not the permitted result');
        $kept = $this->lane(FixerLane::ClassDefinition, ['a.php' => self::ANON], ['a.php' => [self::ANON, "<?php\n\$o = new #[Marker(\n  name: 1,\n)] class {};\n"]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($kept), 'a re-indentation keeps its line break and is not a join');
    }

    public function testAnAttributeOnACallArgumentInsideANewExpressionIsNotAnAnonymousClassChain(): void
    {
        $source = "<?php\n\$o = new Foo(#[A(\n    1,\n)] fn() => 1);\n";
        $fixed = "<?php\n\$o = new Foo(#[A(1, )] fn() => 1);\n";
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT', 'V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($this->lane(FixerLane::ClassDefinition, ['a.php' => $source], ['a.php' => [$source, $fixed]])));
    }

    public function testOnlyTheCompleteJoinOfAnAttributeIsTheApprovedEdit(): void
    {
        $source = "<?php\n\$o = new\n    #[Outer(\n        items: [\n            1,\n            2,\n        ],\n    )]\n    class {};\n";
        $nestedOnly = $this->lane(FixerLane::ClassDefinition, ['a.php' => $source], ['a.php' => [$source, str_replace("1,\n            2,", '1, 2,', $source)]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($nestedOnly), 'a nested list joined while the attribute stays multi-line is not the approved join');
        $this->assertSame(0, $nestedOnly->acceptedEdits);

        $partial = $this->lane(FixerLane::ClassDefinition, ['a.php' => $source], ['a.php' => [$source, str_replace("(\n        items", '(items', $source)]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($partial), 'a partial join leaves the attribute multi-line');

        $whole = str_replace(["(\n        items: [\n            1,\n            2,\n        ],\n    )]"], ['(items: [1, 2, ], )]'], $source);
        $complete = $this->lane(FixerLane::ClassDefinition, ['a.php' => $source], ['a.php' => [$source, $whole]]);
        $this->assertSame([], $this->codes($complete), 'the complete join is accepted');
        $this->assertSame(5, $complete->acceptedEdits);

        $mixed = $this->lane(FixerLane::ClassDefinition, ['a.php' => $source . "\$x = foo(1,   2);\n"], ['a.php' => [$source . "\$x = foo(1,   2);\n", $whole . "\$x = foo(1, 2);\n"]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($mixed), 'the complete join does not excuse an unrelated edit');
        $this->assertSame(5, $mixed->acceptedEdits);
    }

    public function testAGroupWithALineBreakInsideAnyTokenIsNeverTheWholeJoin(): void
    {
        $string = "<?php\n\$o = new\n    #[A(\n        text: 'first\nsecond',\n    )]\n    class {};\n";
        $joined = "<?php\n\$o = new\n    #[A(text: 'first\nsecond', )]\n    class {};\n";
        $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => $string], ['a.php' => [$string, $joined]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT', 'V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($result), 'a multi-line string keeps the group on several physical lines');
        $this->assertSame(0, $result->acceptedEdits);

        $comment = "<?php\n\$o = new\n    #[A(\n        1, /* a\n b */\n    )]\n    class {};\n";
        $commentJoined = "<?php\n\$o = new\n    #[A(1, /* a\n b */ )]\n    class {};\n";
        $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => $comment], ['a.php' => [$comment, $commentJoined]]);
        $this->assertSame(0, $result->acceptedEdits, 'a multi-line comment keeps the group on several physical lines');
        $this->assertTrue($this->codes($result) !== [], 'the rewrite is a finding, not an accept');

        $heredoc = "<?php\n\$o = new\n    #[A(\n        <<<TXT\n        x\n        TXT,\n    )]\n    class {};\n";
        $heredocJoined = "<?php\n\$o = new\n    #[A(<<<TXT\n        x\n        TXT, )]\n    class {};\n";
        $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => $heredoc], ['a.php' => [$heredoc, $heredocJoined]]);
        $this->assertSame(0, $result->acceptedEdits, 'a heredoc keeps the group on several physical lines');
        $this->assertTrue($this->codes($result) !== [], 'the rewrite is a finding, not an accept');

        $plain = "<?php\n\$o = new\n    #[A(\n        1,\n    )]\n    class {};\n";
        $plainJoined = "<?php\n\$o = new\n    #[A(1, )]\n    class {};\n";
        $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => $plain], ['a.php' => [$plain, $plainJoined]]);
        $this->assertSame([], $this->codes($result), 'a group without a multi-line token is still joined whole');
    }

    public function testAJoinThatLeavesOtherWhitespaceIsNotTheApprovedEdit(): void
    {
        $source = "<?php\n\$a = new #[A(\n    1,\n)] class {};\n";
        foreach (['  ', "\t", ' ' . "\t"] as $gap) {
            $rewritten = "<?php\n\$a = new #[A($gap" . "1,\n)] class {};\n";
            $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => $source], ['a.php' => [$source, $rewritten]]);
            $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($result), 'a gap of ' . json_encode($gap) . ' is not an exact join');
        }
        $both = "<?php\n\$a = new #[A(1,  )] class {};\n";
        $spaced = $this->lane(FixerLane::ClassDefinition, ['a.php' => $source], ['a.php' => [$source, $both]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT', 'V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($spaced), 'a join whose later gap becomes two spaces');
        $this->assertSame(0, $spaced->acceptedEdits);
    }

    public function testEachAttributeIsJudgedAsItsOwnWholeJoin(): void
    {
        $two = "<?php\n\$a = new #[A(\n    1,\n)] class {};\n\$b = new #[B(\n    2,\n)] class {};\n";
        $firstOnly = "<?php\n\$a = new #[A(1, )] class {};\n\$b = new #[B(\n    2,\n)] class {};\n";
        $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => $two], ['a.php' => [$two, $firstOnly]]);
        $this->assertSame([], $this->codes($result), 'an untouched attribute is not an edit');
        $this->assertSame(2, $result->acceptedEdits);

        $partialSecond = "<?php\n\$a = new #[A(1, )] class {};\n\$b = new #[B(2,\n)] class {};\n";
        $mixed = $this->lane(FixerLane::ClassDefinition, ['a.php' => $two], ['a.php' => [$two, $partialSecond]]);
        $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->codes($mixed), 'the second attribute is only partly joined');
        $this->assertSame(2, $mixed->acceptedEdits, 'the first attribute is a complete join');

        $groups = "<?php\n\$o = new #[A(\n    1,\n)] #[B(\n    2,\n)] class {};\n";
        $oneGroup = "<?php\n\$o = new #[A(1, )] #[B(\n    2,\n)] class {};\n";
        $both = $this->lane(FixerLane::ClassDefinition, ['a.php' => $groups], ['a.php' => [$groups, $oneGroup]]);
        $this->assertSame([], $this->codes($both), 'each group of one chain is judged on its own');
        $this->assertSame(2, $both->acceptedEdits);
    }

    public function testTheLanesNameTheirRequiredChecks(): void
    {
        $this->assertSame(RequiredChecks::CLASS_DEFINITION_LANE, FixerLane::ClassDefinition->requiredCheck());
        $this->assertSame(RequiredChecks::METHOD_ARGUMENT_SPACE_LANE, FixerLane::MethodArgumentSpace->requiredCheck());
        $this->assertSame(null, FixerLane::OtherRules->requiredCheck(), 'the internal base component is not the public base-preset lane');
    }

    /**
     * @return list<string>
     */
    private function braceCodes(string $source, string $search, string $replace, FixerLane $lane = FixerLane::ClassDefinition): array
    {
        return $this->codes($this->lane($lane, ['a.php' => $source], ['a.php' => [$search, $replace]]));
    }

    public function testTheBraceOfANamedClassLikeWithAnEmptyBodyMayMoveToItsOwnLine(): void
    {
        // The isolated rule moves the brace; the unmodified preset keeps `{}` on the declaration line (single_line_empty_body,
        // verified by the base-preset lane), so this edit is accepted and counted.
        foreach (['class A {}', 'final class A extends \\RuntimeException {}', 'abstract class A implements \\Countable, \\Stringable {}', 'interface I extends \\Countable {}', 'trait T {}', 'enum E: string implements \\JsonSerializable {}', 'readonly class R {}', "#[\\Attribute]\nclass A {}"] as $declaration) {
            $source = "<?php\n\n" . $declaration . "\n";
            $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => $source], ['a.php' => [' {}', "\n{}"]]);
            $this->assertSame([], $this->codes($result), $declaration);
            $this->assertSame([1, 1, 1], [$result->examined, $result->changedFiles, $result->acceptedEdits], $declaration);
        }
    }

    public function testANamedDeclarationIsIdentifiedByWhereItStandsWhateverCommentsAndAttributesSurroundIt(): void
    {
        $forms = [
            '/* note */ class A {}',
            '#[Marker] /* note */ class A {}',
            '/* note */ #[Marker] final class A {}',
            "// note\nabstract /* note */ class A {}",
            'final readonly /* note */ class A {}',
            '#[A] /** doc */ #[B(1)] interface I {}',
            '/* note */ trait T {}',
            '#[A] /* note */ enum E: int {}',
        ];
        foreach ($forms as $declaration) {
            $source = "<?php\n\n" . $declaration . "\n";
            $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => $source], ['a.php' => [' {}', "\n{}"]]);
            $this->assertSame([], $this->codes($result), $declaration);
            $this->assertSame([1, 1, 1], [$result->examined, $result->changedFiles, $result->acceptedEdits], $declaration);
        }
        // Where a statement begins: after a statement end, a block boundary, a closing tag, inline HTML or a namespace block.
        foreach (["declare(strict_types=1);\n\nclass A {}", "namespace N;\n\nclass A {}", "namespace N {\n    class A {}\n}", "class B {}\n\nclass A {}", "function f() {\n    return 1;\n}\n\nclass A {}", "?>\n<p>x</p>\n<?php\n\nclass A {}"] as $before) {
            $source = "<?php\n\n" . $before . "\n";
            $search = str_contains($before, "class B {}") ? "class B {}\n\nclass A {}" : ' {}';
            $replace = str_contains($before, "class B {}") ? "class B {}\n\nclass A\n{}" : "\n{}";
            $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => $source], ['a.php' => [$search, $replace]]);
            $this->assertSame([], $this->codes($result), $before);
        }
    }

    public function testANamedDeclarationIsProvedByItsNameTokenInEveryStatementPosition(): void
    {
        $positions = [
            "if (true):\n    class A {}\nendif;",
            "switch (1) {\n    case 1:\n        class A {}\n        break;\n}",
            "start:\nclass A {}",
            "if (true) {\n} else {\n    class A {}\n}",
            'class /* note */ A {}',
            'class // note' . "\n" . 'A {}',
            'interface /** doc */ I {}',
            'enum /* note */ E: int {}',
        ];
        foreach ($positions as $declaration) {
            $source = "<?php\n\n" . $declaration . "\n";
            $result = $this->lane(FixerLane::ClassDefinition, ['a.php' => $source], ['a.php' => [' {}', "\n{}"]]);
            $this->assertSame([], $this->codes($result), $declaration);
            $this->assertSame([1, 1, 1], [$result->examined, $result->changedFiles, $result->acceptedEdits], $declaration);
        }
        // No name token after the keyword: an anonymous class is never claimed, comment after `class` included.
        foreach (['new class /* note */ {}', 'new /* a */ class /* b */ extends \\Exception {}', 'new #[A] class /* b */ implements \\Countable {}'] as $anonymous) {
            $source = "<?php\n\n\$o = " . $anonymous . ";\n";
            $this->assertSame(['V:STRATEGY_B_UNCLASSIFIED_EDIT'], $this->braceCodes($source, ' {}', "\n{}"), $anonymous);
        }
    }

    public function testTheEmptyBodyPatternIsExactAndClaimsNothingElse(): void
    {
        $unclaimed = ['V:STRATEGY_B_UNCLASSIFIED_EDIT'];
        // Anonymous classes are not named: never claimed, with or without attributes and `readonly`.
        $this->assertSame($unclaimed, $this->braceCodes("<?php\n\n\$o = new class {};\n", ' {}', "\n{}"));
        $this->assertSame($unclaimed, $this->braceCodes("<?php\n\n\$o = new #[A] class {};\n", ' {}', "\n{}"));
        $this->assertSame($unclaimed, $this->braceCodes("<?php\n\n\$o = new readonly class {};\n", ' {}', "\n{}"));
        $this->assertSame($unclaimed, $this->braceCodes("<?php\n\n\$o = new class extends \\Exception {};\n", ' {}', "\n{}"));
        // Comments between `new`, the attributes, `readonly` and `class` do not turn an anonymous class into a named declaration.
        foreach (['new /* note */ class {}', 'new /** note */ class {}', 'new // note' . "\n" . ' class {}', 'new #[A] /* note */ class {}', 'new /* note */ #[A] class {}', 'new #[A] /** doc */ #[B] class {}', 'new /* note */ readonly class {}', 'new readonly /* note */ class {}', 'new #[A] readonly /* note */ class {}', 'new /* note */ class extends \\Exception {}', 'new #[A(1)] /* note */ class implements \\Countable {}'] as $anonymous) {
            $source = "<?php\n\n\$o = " . $anonymous . ";\n";
            $this->assertSame($unclaimed, $this->braceCodes($source, ' {}', "\n{}"), $anonymous);
        }
        // A body that holds a member or a comment is not empty.
        $this->assertSame($unclaimed, $this->braceCodes("<?php\n\nclass A { public int \$x = 1; }\n", ' {', "\n{"));
        $this->assertSame($unclaimed, $this->braceCodes("<?php\n\nclass A { /* c */ }\n", ' {', "\n{"));
        // The rewrite must be exactly one line break and spaces; the original gap must hold no line break.
        $this->assertSame($unclaimed, $this->braceCodes("<?php\n\nclass A {}\n", ' {}', "\n\n{}"));
        $this->assertSame($unclaimed, $this->braceCodes("<?php\n\nclass A {}\n", ' {}', "\n\t{}"));
        $this->assertSame($unclaimed, $this->braceCodes("<?php\n\nclass A {}\n", ' {}', " \n{}"));
        $this->assertSame($unclaimed, $this->braceCodes("<?php\n\nclass A\n{}\n", "\n{}", "\n\n{}"));
        $this->assertSame($unclaimed, $this->braceCodes("<?php\n\nclass A\n  {}\n", "\n  {}", "\n{}"));
        // Another gap of the header is not the brace: with the brace edit only the brace is claimed.
        $this->assertSame($unclaimed, $this->braceCodes("<?php\n\nclass A extends B {}\n", 'A extends B {}', "A\n    extends B\n{}"));
        // A function or a method with an empty body is not a class-like declaration.
        $this->assertSame($unclaimed, $this->braceCodes("<?php\n\nfunction f() {}\n", ' {}', "\n{}"));
        // The pattern belongs to the class_definition lane only.
        $this->assertSame($unclaimed, $this->braceCodes("<?php\n\nclass A {}\n", ' {}', "\n{}", FixerLane::MethodArgumentSpace));
    }
}
