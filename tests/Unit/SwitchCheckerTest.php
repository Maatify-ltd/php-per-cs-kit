<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\CaseFlow\RecordLedger;
use Maatify\PerCsKit\CaseFlow\SwitchChecker;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Tests\SkippedTest;
use Maatify\PerCsKit\Tests\TestCase;
use Maatify\PerCsKit\Token\SourceTokenizer;

/**
 * Behavior of the mechanical part of strategy A for PER-CS 3.1 section 5.2 under the DEC-009 contract (carried forward from DEC-008 and DEC-006). Each case states the expected
 * diagnostics as `V:` (violation, exit 8), `U:` (unresolved, exit 3) or nothing (accepted by this check).
 */
final class SwitchCheckerTest extends TestCase
{
    public function testTerminatedCasesAreAcceptedAndStackedLabelsAreNotFallThroughs(): void
    {
        $this->assertSame([], $this->run("    case 1:\n    case 2:\n        echo 'x';\n        break;\n    default:\n        return;\n"));
        $this->assertSame([], $this->run("    case 1:\n        echo 'x';\n        break;\n    default:\n        throw new Exception();\n"));
        $this->assertSame([], $this->run("    case 1:\n        echo 'x';\n        break;\n    default:\n"), 'an empty final label is not a non-empty final case');
    }

    public function testUndocumentedFallThroughIsAViolationWithItsLine(): void
    {
        $found = $this->diagnostics("    case 1:\n        echo 'x';\n    case 2:\n        break;\n");
        $this->assertSame(['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $this->codes($found));
        $this->assertSame(4, $found[0]->line, 'the source line of the case label (the file starts with <?php and the switch)');
    }

    public function testClearClaimsAreAcceptedInEveryCommentForm(): void
    {
        foreach (['// no break', '# no break', '/* no break */', '// Deliberate fall-through.', '// Falls through intentionally.'] as $comment) {
            $this->assertSame([], $this->run("    case 1:\n        echo 'x';\n        $comment\n    case 2:\n        break;\n"), $comment);
        }
        $this->assertSame([], $this->run("    case 1:\n        echo 'x'; // no break\n    case 2:\n        break;\n"), 'a trailing comment after the last statement is in the boundary region');
        $this->assertSame([], $this->run("    case 1:\n        echo 'x';\n\n        // no break\n\n    case 2:\n        break;\n"), 'blank lines around the claim are part of the region');
    }

    public function testUncertainClaimsAreViolationsEvenWithARecord(): void
    {
        foreach (['// no break?', '// no break maybe', '# no break?', '// fall through؟', "// 'no break'", '// do not fall through'] as $comment) {
            $source = "    case 1:\n        echo 'x';\n        $comment\n    case 2:\n        break;\n";
            $this->assertSame(['V:SWITCH_CLAIM_NOT_CLEAR'], $this->codes($this->diagnostics($source)), $comment);
            $record = "s.php\t4\tcase 1:\t" . trim(substr($comment, 2)) . "\n";
            $this->assertSame(['U:RECORD_UNUSED', 'V:SWITCH_CLAIM_NOT_CLEAR'], $this->codes($this->diagnostics($source, $record)), $comment . ' with a record');
        }
    }

    public function testUnusualWordingNeedsAnExactRecordAndOnlyThatOccurrenceIsAuthorized(): void
    {
        $source = "    case 1:\n        echo 'x';\n        // The break is left out on purpose so the next case handles the “?” token.\n    case 2:\n        break;\n";
        $comment = 'The break is left out on purpose so the next case handles the “?” token.';
        $this->assertSame(['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $this->codes($this->diagnostics($source)), 'without a record the comment is not even a claim');
        $this->assertSame([], $this->run($source, "s.php\t4\tcase 1:\t$comment\n"));
        foreach (["s.php\t5\tcase 1:\t$comment\n", "s.php\t4\tcase 2:\t$comment\n", "t.php\t4\tcase 1:\t$comment\n"] as $wrong) {
            $this->assertSame(['U:RECORD_UNUSED', 'V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $this->codes($this->diagnostics($source, $wrong)), 'a record for another occurrence authorizes nothing');
        }
        $unusual = "    case 1:\n        echo 'x';\n        // Falls through to the next case.\n    case 2:\n        break;\n";
        $this->assertSame(['V:SWITCH_CLAIM_UNRECOGNIZED_WORDING'], $this->codes($this->diagnostics($unusual)), 'a fall-through form that is not the closed pattern is a claim that needs its record');
        $this->assertSame([], $this->run($unusual, "s.php\t4\tcase 1:\tFalls through to the next case.\n"));
    }

    public function testArabicWordingIsSupportedThroughARecordWithoutAnEnglishOnlyRule(): void
    {
        $comment = 'نتعمّد تجاوز break حتى تكمل الحالة التالية.';
        $source = "    case 1:\n        echo 'x';\n        // $comment\n    case 2:\n        break;\n";
        $this->assertSame([], $this->run($source, "s.php\t4\tcase 1:\t$comment\n"));
    }

    public function testWitnessTwoAContradictionIsNeverWaivedByAMatchingContextRecord(): void
    {
        $source = "    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // Break here.\n    case 2:\n        break;\n";
        $this->assertSame(['U:SWITCH_CLAIM_CONTRADICTED'], $this->codes($this->diagnostics($source)));
        $record = "s.php\t4\tcase 1:\tDeliberate fall-through.\tBreak here.\n";
        $this->assertSame(['U:RECORD_UNUSED', 'U:SWITCH_CLAIM_CONTRADICTED'], $this->codes($this->diagnostics($source, $record)));
        $reversed = "    case 1:\n        echo 'x';\n        // Break here.\n        // Deliberate fall-through.\n    case 2:\n        break;\n";
        $this->assertSame(['U:SWITCH_CLAIM_CONTRADICTED'], $this->codes($this->diagnostics($reversed)), 'either order');
        $blank = "    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n\n        // Do not enter the next case.\n    case 2:\n        break;\n";
        $this->assertSame(['U:SWITCH_CLAIM_CONTRADICTED'], $this->codes($this->diagnostics($blank)), 'behind a blank line');
    }

    public function testWitnessThreeAClaimThatOpposesTheNextCaseIsNotAttestedByItsOwnRecord(): void
    {
        $comment = 'We intentionally omit the break so the next case is skipped.';
        $source = "    case 1:\n        echo 'x';\n        // $comment\n    case 2:\n        break;\n";
        $this->assertSame(['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $this->codes($this->diagnostics($source)), 'without a record it is not a claim at all');
        $this->assertSame(['U:SWITCH_CLAIM_OPPOSES'], $this->codes($this->diagnostics($source, "s.php\t4\tcase 1:\t$comment\n")));
        $both = "s.php\t4\tcase 1:\t$comment\ns.php\t4\tcase 1:\t$comment\t$comment\n";
        $this->assertSame(['U:RECORD_UNUSED', 'U:SWITCH_CLAIM_OPPOSES'], $this->codes($this->diagnostics($source, $both)));
    }

    public function testWitnessFourAnUnrelatedFlowWordNeighborNeedsNoRecord(): void
    {
        foreach (['Return home immediately.', 'We must stop the download first.', 'What does the next case need?', 'Output: "red"'] as $neighbor) {
            $source = "    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // $neighbor\n    case 2:\n        break;\n";
            if ($neighbor === 'Output: "red"') {
                $source = str_replace("echo 'x'", "echo 'red'", $source);
            }
            $this->assertSame([], $this->run($source), $neighbor);
        }
    }

    public function testAContradictionWrappedAcrossCommentLinesIsReadWhole(): void
    {
        $wrapped = "    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // Do not enter\n        // the next case.\n    case 2:\n        break;\n";
        $this->assertSame(['U:SWITCH_CLAIM_CONTRADICTED'], $this->codes($this->diagnostics($wrapped)));
        $blank = "    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // Do not enter\n\n        // the next case.\n    case 2:\n        break;\n";
        $this->assertSame(['U:SWITCH_CLAIM_CONTRADICTED'], $this->codes($this->diagnostics($blank)), 'a blank line inside the wrapped statement');
        $benign = "    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // Handled by the caller\n        // when the input is empty.\n    case 2:\n        break;\n";
        $this->assertSame([], $this->run($benign), 'a wrapped ordinary comment stays ordinary');
    }

    public function testAQuestionAboutWhetherControlEntersTheNextCaseIsNotAnUnrelatedQuestion(): void
    {
        foreach (['Should we enter the next case?', 'Should the next case execute?', '"Does this case continue?"'] as $neighbor) {
            $source = "    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // $neighbor\n    case 2:\n        break;\n";
            $this->assertSame(['U:SWITCH_CLAIM_CONTRADICTED'], $this->codes($this->diagnostics($source)), $neighbor);
        }
        $unrelated = "    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // What data does the next case need?\n    case 2:\n        break;\n";
        $this->assertSame([], $this->run($unrelated));
    }

    public function testQuotingTheCasesOwnLiteralIsNotAttribution(): void
    {
        $source = "    case 1:\n        echo \"It\\047s fine. Do not enter the next case.\";\n        // Deliberate fall-through.\n        // Output: \"It's fine. Do not enter the next case.\"\n    case 2:\n        break;\n";
        $this->assertSame([], $this->run($source));
        $other = str_replace('It\\047s fine. Do not enter the next case.', 'something else', $source);
        $this->assertSame(['U:SWITCH_CLAIM_CONTRADICTED'], $this->codes($this->diagnostics($other)), 'a quote that is not the case\'s own literal is judged as written');
    }

    public function testANeighborThatStatesABreakIsAContradictionNoRecordCanOverride(): void
    {
        $source = "    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // Every other case has its own break.\n    case 2:\n        break;\n";
        $this->assertSame(['U:SWITCH_CLAIM_CONTRADICTED'], $this->codes($this->diagnostics($source)));
        $record = "s.php\t4\tcase 1:\tDeliberate fall-through.\tEvery other case has its own break.\n";
        $this->assertSame(['U:RECORD_UNUSED', 'U:SWITCH_CLAIM_CONTRADICTED'], $this->codes($this->diagnostics($source, $record)));
    }

    public function testACaseNeighborWithAnAvoidanceVerbNeedsAnExactContextRecordButANegationNeverPasses(): void
    {
        $verb = "    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // A helper can return here before the next case reads its data.\n    case 2:\n        break;\n";
        $this->assertSame(['U:SWITCH_CONTEXT_UNRESOLVED'], $this->codes($this->diagnostics($verb)));
        $record = "s.php\t4\tcase 1:\tDeliberate fall-through.\tA helper can return here before the next case reads its data.\n";
        $this->assertSame([], $this->run($verb, $record));
        $wrongPair = "s.php\t4\tcase 1:\tno break\tA helper can return here before the next case reads its data.\n";
        $this->assertSame(['U:RECORD_UNUSED', 'U:SWITCH_CONTEXT_UNRESOLVED'], $this->codes($this->diagnostics($verb, $wrongPair)));
        $negation = "    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // Do not enter the next case.\n    case 2:\n        break;\n";
        $this->assertSame(['U:SWITCH_CLAIM_CONTRADICTED'], $this->codes($this->diagnostics($negation)));
        $negationRecord = "s.php\t4\tcase 1:\tDeliberate fall-through.\tDo not enter the next case.\n";
        $this->assertSame(['U:RECORD_UNUSED', 'U:SWITCH_CLAIM_CONTRADICTED'], $this->codes($this->diagnostics($negation, $negationRecord)));
    }

    public function testAClaimInAMultiLineBlockCommentIsUnsupportedNotAViolation(): void
    {
        $found = $this->diagnostics("    case 1:\n        echo 'x';\n        /* The previous note.\n           Deliberate fall-through. */\n    case 2:\n        break;\n");
        $this->assertSame(['U:SWITCH_UNSUPPORTED_COMMENT_FORM'], $this->codes($found));
        $this->assertSame([], $this->run("    case 1:\n        echo 'x';\n        /* An ordinary note\n           over two lines. */\n        break;\n"));
    }

    public function testClaimsOnTheFinalCaseOrOutOfPositionAreViolationsEvenWithARecord(): void
    {
        $final = "    case 1:\n        break;\n    case 2:\n        echo 'x';\n        // no break\n";
        $this->assertSame(['V:SWITCH_CLAIM_ON_FINAL_CASE', 'V:SWITCH_FINAL_CASE_UNTERMINATED'], $this->codes($this->diagnostics($final)));
        $terminated = "    case 1:\n        break;\n    case 2:\n        echo 'x';\n        break;\n        // no break\n";
        $this->assertSame(['V:SWITCH_CLAIM_ON_FINAL_CASE'], $this->codes($this->diagnostics($terminated)));
        $early = "    case 1:\n        // no break\n        echo 'x';\n    case 2:\n        break;\n";
        $this->assertSame(['V:SWITCH_CLAIM_MISPLACED', 'V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $this->codes($this->diagnostics($early)));
        $nested = "    case 1:\n        if (\$a) {\n            // no break needed here\n            echo 'x';\n        }\n        break;\n";
        $this->assertSame([], $this->run($nested), 'a mention inside a nested block is not a claim');
    }

    public function testAClaimOnACaseThatAlwaysTerminatesIsUnresolved(): void
    {
        $source = "    case 1:\n        echo 'x';\n        break;\n        // no break\n    case 2:\n        break;\n";
        $this->assertSame(['U:SWITCH_CLAIM_ON_TERMINATING_CASE'], $this->codes($this->diagnostics($source)));
    }

    public function testFinalCaseMustTerminate(): void
    {
        $this->assertSame(['V:SWITCH_FINAL_CASE_UNTERMINATED'], $this->codes($this->diagnostics("    case 1:\n        break;\n    case 2:\n        echo 'x';\n")));
        $this->assertSame(['V:SWITCH_FINAL_CASE_UNTERMINATED'], $this->codes($this->diagnostics("    default:\n        if (\$a) {\n            return;\n        }\n")));
        $this->assertSame([], $this->run("    default:\n        if (\$a) {\n            return 1;\n        } else {\n            return 2;\n        }\n"));
        $this->assertSame(['U:SWITCH_TERMINATION_UNDECIDED'], $this->codes($this->diagnostics("    default:\n        while (\$a) {\n            break;\n        }\n")));
    }

    public function testNestedTerminatorsDoNotTerminateTheOuterCase(): void
    {
        $loop = "    case 1:\n        foreach (\$xs as \$x) {\n            break;\n        }\n    case 2:\n        break;\n";
        $this->assertSame(['U:SWITCH_TERMINATION_UNDECIDED'], $this->codes($this->diagnostics($loop)), 'unknown, never a clean termination');
        $branch = "    case 1:\n        if (\$a) {\n            return;\n        }\n    case 2:\n        break;\n";
        $this->assertSame(['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $this->codes($this->diagnostics($branch)));
        $documented = "    case 1:\n        foreach (\$xs as \$x) {\n            break;\n        }\n        // no break\n    case 2:\n        break;\n";
        $this->assertSame([], $this->run($documented), 'a valid claim documents the fall-through even where termination is unknown');
    }

    public function testNestedAndAlternativeSyntaxSwitchesAreVerifiedIndependently(): void
    {
        $source = "    case 1:\n        switch (\$b) {\n            case 'x':\n                echo 1;\n            case 'y':\n                break;\n        }\n        break;\n    case 2:\n        break;\n";
        $found = $this->diagnostics($source);
        $this->assertSame(['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $this->codes($found), 'only the inner switch is wrong, and it is reported once');
        $this->assertSame(6, $found[0]->line);
        $alternative = "<?php\nswitch (\$a):\n    case 1:\n        echo 'x';\n    case 2:\n        break;\nendswitch;\n";
        $this->assertSame(['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $this->codes($this->check($alternative)));
        $ok = "<?php\nswitch (\$a):\n    case 1:\n        echo 'x';\n        // no break\n    case 2:\n        break;\nendswitch;\n";
        $this->assertSame([], $this->check($ok));
    }

    public function testOtherConstructsAreNotSwitchLabels(): void
    {
        $source = <<<'PHP'
            <?php
            $x = match ($v) {
                1 => 'a',
                default => 'b',
            };
            enum Suit
            {
                case Hearts;
                case Spades;
            }
            // case 1: // no break?
            echo 'case 1:';
            PHP;
        $this->assertSame([], $this->check($source . "\n"));
    }

    public function testCaseConditionsThatSpanLinesNeedParentheses(): void
    {
        $this->assertSame(['V:SWITCH_CASE_CONDITION_MULTILINE'], $this->codes($this->diagnostics("    case \$a === 10\n        && \$b === 20:\n        break;\n")));
        $this->assertSame([], $this->run("    case (\n        \$a === 10\n        && \$b === 20\n    ):\n        break;\n"));
        $this->assertSame([], $this->run("    case \$a ? 1 : 2:\n        break;\n    case \$b ? (\$c ? 1 : 2) : 3:\n        break;\n"));
        $this->assertSame([], $this->run("    case 'a\nb':\n        break;\n"), 'a newline inside a string literal is not a line break of the condition');
        $this->assertSame([], $this->run("    case \"x\\{\$a}\nz\":\n        break;\n"), 'nor is a newline inside an interpolated string segment');
    }

    public function testMalformedSwitchIsUnresolvedAndDoesNotHideOthers(): void
    {
        $outcome = SourceTokenizer::parseContents('m.php', "<?php\nswitch (\$a):\n    case 1:\n        break;\n");
        if ($outcome->source !== null) {
            $found = SwitchChecker::check($outcome->source, RecordLedger::none());
            $this->assertSame(['U:SWITCH_UNSUPPORTED_SYNTAX'], $this->codes($found));
        }
        $this->assertSame([], $this->check("<?php\nfunction f()\n{\n    return 1;\n}\n"), 'a source without any switch has nothing to report');
    }

    public function testTheCheckIdIsTheSwitchCaseVerificationIdentifier(): void
    {
        $this->assertSame('switch-case-verification', SwitchChecker::CHECK_ID);
    }

    public function testAnUnwrappedMultilineConditionIsAViolationWhateverItsNestedGroupsLookLike(): void
    {
        $pairs = [
            ["    case foo(\n        1,\n        2,\n    ):\n        break;\n", true],
            ["    case (foo(\n        1,\n        2,\n    )):\n        break;\n", false],
            ["    case (\n        \$a\n    ) + (\n        \$b\n    ):\n        break;\n", true],
            ["    case (\n        (\n            \$a\n        ) + (\n            \$b\n        )\n    ):\n        break;\n", false],
            ["    case \$a\n        . 'b':\n        break;\n", true],
            ["    case (\n        \$a\n        . 'b'\n    ):\n        break;\n", false],
            ["    case \$a /* spans\n    lines */ + 1:\n        break;\n", true],
            ["    case foo(1, 2):\n        break;\n", false],
            ["    case 'a\nb':\n        break;\n", false],
            ["    case \"a\" . 'b\nc':\n        break;\n", false],
        ];
        foreach ($pairs as [$body, $violates]) {
            $this->assertSame($violates ? ['V:SWITCH_CASE_CONDITION_MULTILINE'] : [], $this->run($body), $body);
        }
    }

    public function testALiteralWithABraceOrSemicolonSegmentNeitherTruncatesTheSwitchNorHidesTheNextLabel(): void
    {
        foreach (['echo "{$x}}";', 'echo "$a:$b";', 'echo "$a;$b";', "echo <<<TXT\n{\$x}}\nTXT;"] as $statement) {
            $found = $this->run("    case 1:\n        $statement\n    case 2:\n        break;\n");
            $this->assertSame(['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $found, $statement . ' must not hide the undocumented fall-through into the next label');
        }
        $this->assertSame([], $this->run("    case 1:\n        echo \"{\$x}}\";\n        break;\n    case 2:\n        break;\n"));
        $this->assertSame([], $this->run("    case 1:\n        return \"\$a;\$b\";\n    case 2:\n        break;\n"), 'a semicolon segment of a string does not end the statement');
        $this->assertSame([], $this->run("    case \"x\$a:\$b\":\n        return 1;\n    case 2:\n        break;\n"), 'a colon segment of a string does not end the label');
    }

    public function testExitAsAFirstClassCallableDoesNotTerminate(): void
    {
        if (version_compare((string) phpversion(), '8.4.0', '<')) {
            throw new SkippedTest('exit(...) parses from PHP 8.4');
        }
        foreach (['exit(...);', 'die(...);'] as $statement) {
            $this->assertSame(['V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $this->run("    case 1:\n        $statement\n    case 2:\n        break;\n"), $statement . ' creates a closure and falls through');
            $this->assertSame(['V:SWITCH_FINAL_CASE_UNTERMINATED'], $this->run("    case 1:\n        break;\n    case 2:\n        $statement\n"), $statement . ' as the last statement of the final case');
            $this->assertSame([], $this->run("    case 1:\n        $statement\n        // no break\n    case 2:\n        break;\n"), 'a clear claim documents the real fall-through');
        }
        foreach (['exit;', 'exit();', 'exit(1);', "die('x');"] as $statement) {
            $this->assertSame([], $this->run("    case 1:\n        $statement\n    case 2:\n        break;\n"), $statement . ' really terminates');
        }
    }

    public function testAClaimNeverTurnsAnUnanalysedStructureIntoSuccess(): void
    {
        $label = "    case 1:\n        done:\n        echo 'x';\n        // Deliberate fall-through.\n    case 2:\n        break;\n";
        $this->assertSame(['U:SWITCH_UNSUPPORTED_SYNTAX'], $this->run($label), 'a goto label with a claim');
        $this->assertSame(['U:SWITCH_UNSUPPORTED_SYNTAX'], $this->run(str_replace("        // Deliberate fall-through.\n", '', $label)), 'a goto label without one');
        $html = "    case 1:\n        echo 'x';\n        ?>text<?php\n        // Deliberate fall-through.\n    case 2:\n        break;\n";
        $this->assertSame(['U:SWITCH_UNSUPPORTED_SYNTAX'], $this->run($html), 'inline HTML with a claim');
    }

    public function testACodeAfterAnUnconditionalTerminatorIsNotExcusedByAClaim(): void
    {
        $with = "    case 1:\n        return 1;\n        echo 'dead';\n        // Deliberate fall-through.\n    case 2:\n        break;\n";
        $this->assertSame(['U:SWITCH_UNREACHABLE_CODE'], $this->run($with));
        $without = "    case 1:\n        return 1;\n        echo 'dead';\n    case 2:\n        break;\n";
        $this->assertSame(['U:SWITCH_UNREACHABLE_CODE'], $this->run($without));
        $final = "    case 1:\n        break;\n    case 2:\n        return 1;\n        echo 'dead';\n";
        $this->assertSame(['U:SWITCH_UNREACHABLE_CODE'], $this->run($final));
        $legitimate = "    case 1:\n        foreach (\$xs as \$x) {\n            echo \$x;\n        }\n        // Deliberate fall-through.\n    case 2:\n        break;\n";
        $this->assertSame([], $this->run($legitimate), 'a conditional or loop ending stays accepted with a claim');
    }

    public function testAnExplicitAvoidanceOfTheNextCaseIsAContradictionNoRecordCanCure(): void
    {
        foreach (['Skip the next case.', 'We must skip the next case.', 'Stop before the next case.', 'Bypass the next case.', 'This keeps the next case from running.'] as $neighbor) {
            $source = "    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // $neighbor\n    case 2:\n        break;\n";
            $this->assertSame(['U:SWITCH_CLAIM_CONTRADICTED'], $this->run($source), $neighbor);
            $record = "s.php\t4\tcase 1:\tDeliberate fall-through.\t$neighbor\n";
            $this->assertSame(['U:RECORD_UNUSED', 'U:SWITCH_CLAIM_CONTRADICTED'], $this->run($source, $record), $neighbor . ' with a matching record');
        }
    }

    public function testARecordBindsOnlyTheExactLabelBytesIncludingLiteralWhitespace(): void
    {
        $unusual = 'Left out on purpose so the next case handles it.';
        $source = static fn(string $label): string => "    case $label:\n        echo 'x';\n        // $unusual\n    case 2:\n        break;\n";
        $this->assertSame([], $this->run($source("'a b'"), "s.php\t4\tcase 'a b':\t$unusual\n"));
        $this->assertSame(['U:RECORD_UNUSED', 'V:SWITCH_FALLTHROUGH_UNDOCUMENTED'], $this->run($source("'a  b'"), "s.php\t4\tcase 'a b':\t$unusual\n"), 'two spaces inside the literal are another occurrence');
        $this->assertSame([], $this->run($source("'a  b'"), "s.php\t4\tcase 'a  b':\t$unusual\n"));
    }

    public function testOneRecordCannotAuthorizeTwoDistinctOccurrencesOnOneLine(): void
    {
        $unusual = 'Left out on purpose so the next case handles it.';
        $both = "<?php\nswitch (\$a) { case 1: echo 'x'; /* $unusual */ case 2: break; } switch (\$b) { case 1: echo 'x'; /* $unusual */ case 2: break; }\n";
        $record = "s.php\t2\tcase 1:\t$unusual\n";
        $this->assertSame(['U:RECORD_AMBIGUOUS'], $this->codes($this->check($both, $record)), 'the single record cannot attest two occurrences');
        $one = "<?php\nswitch (\$a) { case 1: echo 'x'; /* $unusual */ case 2: break; }\n";
        $this->assertSame([], $this->codes($this->check($one, $record)), 'a record for one occurrence stays valid');
    }

    public function testARecordAttestsOneExactNeighborCommentNotAJoinedGroup(): void
    {
        $neighbor = 'A helper can return here before the next case reads its data.';
        $single = "    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // $neighbor\n    case 2:\n        break;\n";
        $this->assertSame([], $this->run($single, "s.php\t4\tcase 1:\tDeliberate fall-through.\t$neighbor\n"));
        $wrapped = "    case 1:\n        echo 'x';\n        // Deliberate fall-through.\n        // A helper can return here\n        // before the next case reads its data.\n    case 2:\n        break;\n";
        $this->assertSame(['U:RECORD_UNUSED', 'U:SWITCH_CONTEXT_UNRESOLVED'], $this->run($wrapped, "s.php\t4\tcase 1:\tDeliberate fall-through.\t$neighbor\n"), 'the joined text is not one exact comment');
        $this->assertSame(['U:RECORD_UNUSED', 'U:SWITCH_CONTEXT_UNRESOLVED'], $this->run($wrapped, "s.php\t4\tcase 1:\tDeliberate fall-through.\tA helper can return here\n"), 'one member of a wrapped neighbor does not attest the whole');
        $changedComment = str_replace('Deliberate fall-through.', 'No break.', $single);
        $this->assertSame(['U:RECORD_UNUSED', 'U:SWITCH_CONTEXT_UNRESOLVED'], $this->run($changedComment, "s.php\t4\tcase 1:\tDeliberate fall-through.\t$neighbor\n"), 'a changed claim comment');
        $changedNeighbor = str_replace('reads its data', 'reads its input', $single);
        $this->assertSame(['U:RECORD_UNUSED', 'U:SWITCH_CONTEXT_UNRESOLVED'], $this->run($changedNeighbor, "s.php\t4\tcase 1:\tDeliberate fall-through.\t$neighbor\n"), 'a changed neighbor');
    }

    /**
     * Returns the diagnostics of a switch body in the file layout that puts the first label on line 4.
     *
     * @return list<Diagnostic>
     */
    private function diagnostics(string $body, string $records = ''): array
    {
        return $this->check("<?php\n\nswitch (\$v) {\n$body}\n", $records);
    }

    /**
     * @return list<string>
     */
    private function run(string $body, string $records = ''): array
    {
        return $this->codes($this->diagnostics($body, $records));
    }

    /**
     * @return list<Diagnostic>
     */
    private function check(string $source, string $records = ''): array
    {
        $outcome = SourceTokenizer::parseContents('s.php', $source);
        $this->assertNotNull($outcome->source, 'the test source must parse');
        [$ledger, $errors] = RecordLedger::parse($records);
        $this->assertSame([], $errors, 'the test records must be well formed');

        return SwitchChecker::verify([$outcome->source], $ledger);
    }

    /**
     * @param list<Diagnostic>|list<string> $found
     *
     * @return list<string>
     */
    private function codes(array $found): array
    {
        if ($found === [] || is_string($found[0])) {
            return array_values(array_filter($found, 'is_string'));
        }
        $codes = [];
        foreach ($found as $diagnostic) {
            if ($diagnostic instanceof Diagnostic) {
                $codes[] = strtoupper($diagnostic->outcome->name[0]) . ':' . $diagnostic->code;
            }
        }
        sort($codes, SORT_STRING);

        return $codes;
    }
}
