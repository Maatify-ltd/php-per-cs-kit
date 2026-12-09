<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\CaseFlow\RecordLedger;
use Maatify\PerCsKit\CaseFlow\SwitchChecker;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Tests\TestCase;
use Maatify\PerCsKit\Token\SourceTokenizer;

/**
 * Regression inputs adapted from php-persistence at 670df1f651ac216070d1e18b2b62facac8d915a4,
 * tests/Regression/PerCodingStyleDeltaCheckTest.php (switch and case entries of its valid and invalid providers),
 * recorded with provenance. Only the source snippets are reused; expectations are decided by the DEC-009 contract (carried forward from DEC-008) and
 * PER-CS 3.1 section 5.2, not by that repository's policy. No donor file, namespace or dependency is used.
 */
final class PersistenceSwitchInputsTest extends TestCase
{
    public function testSnippetsThatTheContractAccepts(): void
    {
        $valid = [
            'every case ends with a terminator' => "switch (\$a) {\n    case 1:\n        return 1;\n    case 2:\n    case 3:\n        \$b = 2;\n        break;\n    default:\n        throw new Exception('x');\n}\n",
            'terminator after an if block' => "switch (\$a) {\n    case 1:\n        if (\$b) {\n            \$c = 1;\n        }\n        break;\n}\n",
            'terminator with a match expression' => "switch (\$a) {\n    case 1:\n        return match (\$b) {\n            1 => 'a',\n            default => 'b',\n        };\n}\n",
            'multi-line condition in parentheses' => "switch (\$a) {\n    case (\n        \$b\n        || \$c\n    ):\n        break;\n}\n",
            'fall-through marked with a comment' => "switch (\$a) {\n    case 1:\n        \$b = 1;\n        // No break\n    case 2:\n        break;\n}\n",
            'trailing block comment' => "switch (\$a) {\n    case 1:\n        \$b = 1; /* Deliberate fall-through */\n    default:\n        break;\n}\n",
            'ternary inside a case label' => "switch (\$a) {\n    case \$b ? 1 : 2:\n        break;\n}\n",
        ];
        foreach ($valid as $name => $source) {
            $this->assertSame([], $this->codes("<?php\n$source"), $name);
        }
    }

    public function testSnippetsThatTheContractRejectsAsProvenViolations(): void
    {
        $invalid = [
            'last case without terminator' => ["switch (\$a) {\n    case 1:\n        \$b = 1;\n}\n", 'V:SWITCH_FINAL_CASE_UNTERMINATED'],
            'middle case without terminator' => ["switch (\$a) {\n    case 1:\n        \$b = 1;\n    case 2:\n        break;\n}\n", 'V:SWITCH_FALLTHROUGH_UNDOCUMENTED'],
            'case ending with an if block' => ["switch (\$a) {\n    case 1:\n        if (\$b) {\n            return 1;\n        }\n}\n", 'V:SWITCH_FINAL_CASE_UNTERMINATED'],
            'multi-line condition without parentheses' => ["switch (\$a) {\n    case \$b\n        || \$c:\n        break;\n}\n", 'V:SWITCH_CASE_CONDITION_MULTILINE'],
            'claim on the last case does not excuse it' => ["switch (\$a) {\n    case 1:\n        break;\n    default:\n        \$b = 1;\n        // No break\n}\n", 'V:SWITCH_FINAL_CASE_UNTERMINATED'],
            'an unrelated comment does not excuse a fall-through' => ["switch (\$a) {\n    case 1:\n        \$b = 1;\n        // set b\n    case 2:\n        break;\n}\n", 'V:SWITCH_FALLTHROUGH_UNDOCUMENTED'],
        ];
        foreach ($invalid as $name => [$source, $code]) {
            $this->assertTrue(in_array($code, $this->codes("<?php\n$source"), true), $name);
        }
    }

    public function testRepositoryPoliciesThatAreNotPerCsRequirementsStayDocumentedDifferences(): void
    {
        // php-persistence also rejects these. They are that repository's conventions, not section 5.2 obligations of
        // PER-CS 3.1, so strategy A does not report them. They are pinned here so a change is noticed.
        $this->assertSame([], $this->codes("<?php\nswitch (\$a) {\n    case 1: {\n        break;\n    }\n}\n"), 'a case body wrapped in braces');
        $this->assertSame([], $this->codes("<?php\nswitch (\$a):\n    case 1:\n        break;\nendswitch;\n"), 'the alternative syntax');
        $this->assertSame([], $this->codes("<?php\nswitch (\$a) {\n    case (\n        \$b\n        || \$c):\n        break;\n}\n"), 'a closing parenthesis that does not stand alone is a layout rule');
    }

    /**
     * @return list<string>
     */
    private function codes(string $source): array
    {
        $outcome = SourceTokenizer::parseContents('p.php', $source);
        $this->assertNotNull($outcome->source, 'the snippet must parse');
        $codes = array_map(
            static fn(Diagnostic $d): string => ($d->outcome === Outcome::Violation ? 'V:' : 'U:') . $d->code,
            SwitchChecker::verify([$outcome->source], RecordLedger::none()),
        );
        sort($codes, SORT_STRING);

        return $codes;
    }
}
