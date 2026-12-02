<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\CaseFlow\SwitchLocator;
use Maatify\PerCsKit\CaseFlow\SwitchStatement;
use Maatify\PerCsKit\CaseFlow\TokenList;
use Maatify\PerCsKit\CaseFlow\UnsupportedStructure;
use Maatify\PerCsKit\Tests\TestCase;
use Maatify\PerCsKit\Token\SourceTokenizer;

/**
 * Controls for switch ownership and label detection from real tokens.
 */
final class SwitchLocatorTest extends TestCase
{
    public function testLabelsOfBraceAndAlternativeSyntax(): void
    {
        $brace = $this->located("<?php\nswitch (\$v) {\n    case 1:\n        break;\n    default:\n        break;\n}\n");
        $this->assertSame(['case 1:', 'default:'], $this->texts($brace[0]));
        $alternative = $this->located("<?php\nswitch (\$v):\n    case 1:\n        break;\n    case 2;\n        break;\nendswitch;\n");
        $this->assertSame(['case 1:', 'case 2;'], $this->texts($alternative[0]));
    }

    public function testLabelsBelongToTheInnermostSwitch(): void
    {
        $source = "<?php\nswitch (\$a) {\n    case 1:\n        switch (\$b) {\n            case 'x':\n                break;\n            default:\n                break;\n        }\n        break;\n    case 2:\n        break;\n}\n";
        $switches = $this->located($source);
        $this->assertSame(2, count($switches));
        $this->assertSame(['case 1:', 'case 2:'], $this->texts($switches[0]));
        $this->assertSame(["case 'x':", 'default:'], $this->texts($switches[1]));
    }

    public function testNestedAlternativeSwitchInsideABraceSwitch(): void
    {
        $source = "<?php\nswitch (\$a) {\n    case 1:\n        switch (\$b):\n            case 2:\n                break;\n        endswitch;\n        break;\n    case 3:\n        break;\n}\n";
        $switches = $this->located($source);
        $this->assertSame(['case 1:', 'case 3:'], $this->texts($switches[0]));
        $this->assertSame(['case 2:'], $this->texts($switches[1]));
    }

    public function testTernaryInsideTheConditionDoesNotEndTheLabel(): void
    {
        $switches = $this->located("<?php\nswitch (true) {\n    case \$a ? 1 : 2:\n        break;\n    case \$a ? (\$b ? 1 : 2) : 3:\n        break;\n    case \$a ?: 4:\n        break;\n}\n");
        $this->assertSame(['case $a ? 1 : 2:', 'case $a ? ($b ? 1 : 2) : 3:', 'case $a ?: 4:'], $this->texts($switches[0]));
    }

    public function testOtherConstructsAndTextsAreNeverLabels(): void
    {
        $source = <<<'PHP'
            <?php
            switch ($v) {
                case 1:
                    $x = match ($v) {
                        1 => 'case 2:',
                        default => 'default:',
                    };
                    enum Suit {
                        case Hearts;
                    }
                    // case 3:
                    echo <<<TXT
                    case 4:
                    TXT;
                    break;
            }
            PHP;
        $switches = $this->located($source . "\n");
        $this->assertSame(['case 1:'], $this->texts($switches[0]));
    }

    public function testMalformedSwitchesAreReportedNotGuessed(): void
    {
        foreach (["<?php\nswitch (\$v):\n    case 1:\n        break;\n", "<?php\nswitch (\$v) {\n    case 1\n}\n", "<?php\nswitch \$v {\n}\n"] as $source) {
            $outcome = SourceTokenizer::parseContents('m.php', $source);
            if ($outcome->source === null) {
                continue; // the engine parser already refuses it
            }
            $found = SwitchLocator::locate(new TokenList($outcome->source->tokens));
            $this->assertTrue($found[0] instanceof UnsupportedStructure, 'an undelimitable switch is an UnsupportedStructure');
        }
        $tokens = new TokenList([]);
        $this->assertSame([], SwitchLocator::locate($tokens));
    }

    /**
     * @return list<SwitchStatement>
     */
    private function located(string $source): array
    {
        $outcome = SourceTokenizer::parseContents('l.php', $source);
        $this->assertNotNull($outcome->source);
        $result = [];
        foreach (SwitchLocator::locate(new TokenList($outcome->source->tokens)) as $found) {
            $this->assertTrue($found instanceof SwitchStatement, 'switch must be delimited');
            if ($found instanceof SwitchStatement) {
                $result[] = $found;
            }
        }

        return $result;
    }

    /**
     * @return list<string>
     */
    private function texts(SwitchStatement $switch): array
    {
        return array_map(static fn($label): string => $label->text, $switch->labels);
    }
}
