<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Report\OneLine;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * Text is made safe for one line without damaging valid text: only what ends or hides a line and what is not valid UTF-8 changes.
 */
final class OneLineTest extends TestCase
{
    public function testOrdinaryAndValidTextIsKeptExactly(): void
    {
        foreach (['', 'src/a.php', "caf\xc3\xa9 \xe2\x82\xac \xf0\x9f\x98\x80", 'back\\slash \\RuntimeException', '[31m'] as $text) {
            $this->assertSame($text, OneLine::escape($text));
        }
    }

    public function testControlCharactersAreEscapedAsBytes(): void
    {
        $this->assertSame('a\\x0Ab\\x0Dc\\x09d\\x00e\\x1Bf\\x7Fg', OneLine::escape("a\nb\rc\td\x00e\x1bf\x7fg"));
    }

    public function testC1ControlsAndTheUnicodeSeparatorsAreEscapedAsCodePoints(): void
    {
        $this->assertSame('a\\u{85}b\\u{2028}c\\u{2029}d\\u{9F}e', OneLine::escape("a\xc2\x85b\xe2\x80\xa8c\xe2\x80\xa9d\xc2\x9fe"));
    }

    public function testEveryByteThatIsNotValidUtf8IsEscapedAndValidTextAroundItIsKept(): void
    {
        $this->assertSame("caf\xc3\xa9 \\xFF \xc3\xa9", OneLine::escape("caf\xc3\xa9 \xff \xc3\xa9"));
        $this->assertSame('\\xC3', OneLine::escape("\xc3"));
        $this->assertSame('\\xED\\xA0\\x80', OneLine::escape("\xed\xa0\x80"), 'a surrogate is not valid');
        $this->assertSame('\\xC0\\xAF', OneLine::escape("\xc0\xaf"), 'an overlong form is not valid');
        $this->assertSame('\\xF5\\x80\\x80\\x80', OneLine::escape("\xf5\x80\x80\x80"), 'beyond U+10FFFF is not valid');
    }

    public function testTheResultIsAlwaysOneValidLine(): void
    {
        for ($seed = 0; $seed < 200; $seed++) {
            $bytes = '';
            for ($i = 0; $i < 40; $i++) {
                $bytes .= chr(($seed * 31 + $i * 17 + ($i % 7) * 59) % 256);
            }
            $escaped = OneLine::escape($bytes);
            $this->assertSame(1, preg_match('//u', $escaped), 'valid UTF-8, seed ' . $seed);
            $this->assertSame(0, preg_match('/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]|\xE2\x80[\xA8\xA9]/', $escaped), 'no line-ending character, seed ' . $seed);
        }
    }

    public function testALiteralEscapeIntroducerCannotLookLikeAnActualEscape(): void
    {
        $this->assertSame('view\\x5CxFF.phtml', OneLine::escape('view\\xFF.phtml'));
        $this->assertSame('view\\xFF.phtml', OneLine::escape("view\xff.phtml"));
        $this->assertSame('a\\x5Cx0Ab', OneLine::escape('a\\x0Ab'));
        $this->assertSame('a\\x0Ab', OneLine::escape("a\nb"));
        $this->assertSame('a\\x5Cu{2028}b', OneLine::escape('a\\u{2028}b'));
        $this->assertSame('a\\u{2028}b', OneLine::escape("a\xe2\x80\xa8b"));
        $this->assertSame('\\x5Cx5Cx5C', OneLine::escape('\\x5Cx5C'), 'an escaped introducer is itself escaped');
    }

    public function testOtherBackslashesAndLowerCaseTextStayAsTheyAre(): void
    {
        foreach (['a\\b', 'a\\n', 'a\\xZZ', 'a\\x0a', 'a\\x0', 'a\\u{zz}', 'a\\u2028', 'trailing\\', 'App\\Service'] as $text) {
            $this->assertSame($text, OneLine::escape($text));
        }
    }

    public function testDifferentInputsNeverGiveTheSameResult(): void
    {
        $inputs = ['\\xFF', "\xff", '\\x5CxFF', '\\x5C', '\\', "\n", '\\x0A', '\\x5Cx0A', "\xe2\x80\xa8", '\\u{2028}', '\\u{85}', "\xc2\x85", '\\x', 'x5C'];
        $seen = [];
        foreach ($inputs as $input) {
            $result = OneLine::escape($input);
            $this->assertSame(false, isset($seen[$result]), 'two inputs collide: ' . $result);
            $seen[$result] = true;
        }
    }
}
