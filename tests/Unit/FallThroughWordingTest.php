<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\CaseFlow\FallThroughWording;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * Pins the closed wording grammar: each test is one fixed decision of FallThroughWording, never a growing list.
 */
final class FallThroughWordingTest extends TestCase
{
    public function testCommentTextRemovesOnlyTheMarker(): void
    {
        $this->assertSame('no break', FallThroughWording::commentText('// no break'));
        $this->assertSame('no break', FallThroughWording::commentText('# no break'));
        $this->assertSame('no break', FallThroughWording::commentText('/* no break */'));
        $this->assertSame('no break', FallThroughWording::commentText('/** no break */'));
        $this->assertSame('keep // inside', FallThroughWording::commentText('//keep // inside'));
    }

    public function testClearIsExactlyTheNormativePattern(): void
    {
        foreach ([
            'no break',
            'No break',
            'NO BREAK.',
            'Deliberate fall-through',
            'deliberate fallthrough!',
            'Intentional fall through',
            'intentionally falls through',
            'Falling through.',
            'Falls through intentionally.',
            'fall-through on purpose',
            'fallthrough',
        ] as $text) {
            $this->assertTrue(FallThroughWording::isClear($text), $text);
        }
        foreach ([
            'No break: continue to the next case.',
            'no break here',
            'we fall through',
            'falls through to default',
            'Deliberate fall-through of the first case',
            'break',
            'no  break',
            'nobreak',
            'fall-through?',
            '',
        ] as $text) {
            $this->assertTrue(!FallThroughWording::isClear($text), $text);
        }
    }

    public function testUncertaintyIsAQuestionOutsideQuotesALeadingQuoteOrAClosedMarker(): void
    {
        foreach ([
            'no break?',
            'No break maybe',
            'perhaps fall-through',
            'fall through, todo',
            'FIXME fall-through',
            'fall through؟',
            'fall through？',
            '"Does this case continue?"',
            "'no break'",
            '“no break”',
            'do not fall through',
            "don't fall through",
            'never falls through',
            'unintentional fall-through',
            'ربما نتجاوز break',
            'غير متأكد',
        ] as $text) {
            $this->assertTrue(FallThroughWording::isUncertain($text), $text);
        }
        foreach ([
            'no break',
            'Deliberate fall-through.',
            'The break is left out on purpose so the next case handles the “?” token.',
            'نتعمّد تجاوز break حتى تكمل الحالة التالية.',
            'The value is "a?b" here, fall through',
        ] as $text) {
            $this->assertTrue(!FallThroughWording::isUncertain($text), $text);
        }
    }

    public function testOppositionIsTheClosedVocabularyAndTheNoBreakIdiomIsNotOpposition(): void
    {
        foreach ([
            'We intentionally omit the break so the next case is skipped.',
            'stop here',
            'return early',
            'exit now',
            'do not enter',
            "don't enter",
            'prevent the next case',
            'this will not run',
            'no fall-through',
            'not a fall-through',
            'but stop',
            'without falling through',
        ] as $text) {
            $this->assertTrue(FallThroughWording::opposes($text), $text);
        }
        foreach (['no break', 'No break: the next case handles the result.', 'Deliberate fall-through.', 'The break is left out on purpose so the next case handles it.'] as $text) {
            $this->assertTrue(!FallThroughWording::opposes($text), $text);
        }
    }

    public function testBreakAndCaseVocabularyAreSeparateTiers(): void
    {
        $this->assertTrue(FallThroughWording::namesBreak('Break here.'));
        $this->assertTrue(FallThroughWording::namesBreak('this falls through'));
        $this->assertTrue(!FallThroughWording::namesBreak('Return home immediately.'));
        $this->assertTrue(!FallThroughWording::namesBreak('What data does the next case need?'));
        $this->assertTrue(FallThroughWording::namesCaseOrSwitch('What data does the next case need?'));
        $this->assertTrue(!FallThroughWording::namesCaseOrSwitch('showcase'));
        $this->assertTrue(FallThroughWording::declaresBreak('Break here.'));
        $this->assertTrue(!FallThroughWording::declaresBreak('no break'));
        $this->assertTrue(!FallThroughWording::declaresBreak('A breakdown of the data.'));
    }

    public function testOnlyQuotesEqualToTheCasesOwnLiteralsAreRemoved(): void
    {
        $literals = ["Do not enter the next case.", 'red'];
        $this->assertSame('Output: ', FallThroughWording::withoutOwnLiterals('Output: "Do not enter the next case."', $literals));
        $this->assertSame('Output: ', FallThroughWording::withoutOwnLiterals('Output: “Do not enter the next case.”', $literals));
        $this->assertSame('Output: "Never stop."', FallThroughWording::withoutOwnLiterals('Output: "Never stop."', $literals));
        $this->assertSame('"red"', FallThroughWording::withoutOwnLiterals('"red"', $literals), 'a comment that is only a quotation is judged as written');
        $this->assertSame('Do not enter the next case.', FallThroughWording::withoutOwnLiterals('Do not enter the next case.', $literals), 'an unquoted copy is not attribution');
        $this->assertSame('text', FallThroughWording::withoutOwnLiterals('text', []));
    }
}
