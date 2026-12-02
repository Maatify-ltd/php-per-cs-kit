<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\CaseFlow\SwitchLocator;
use Maatify\PerCsKit\CaseFlow\SwitchStatement;
use Maatify\PerCsKit\CaseFlow\TerminationAnalyzer;
use Maatify\PerCsKit\CaseFlow\TokenList;
use Maatify\PerCsKit\CaseFlow\Termination;
use Maatify\PerCsKit\CaseFlow\UnsupportedStructure;
use Maatify\PerCsKit\Tests\TestCase;
use Maatify\PerCsKit\Token\SourceTokenizer;

/**
 * Controls for the structural termination analysis of a case body.
 */
final class TerminationAnalyzerTest extends TestCase
{
    public function testJumpStatementsTerminate(): void
    {
        foreach (['break;', 'break 2;', 'continue;', 'continue 2;', 'return;', 'return $x + 1;', "throw new \\Exception('x');", 'throw $e;', 'exit;', 'exit(1);', "die('x');", 'goto done;'] as $statement) {
            $this->assertSame(Termination::Terminates, $this->analyze("echo 1;\n$statement"), $statement);
        }
    }

    public function testOrdinaryStatementsAndExpressionsFallThrough(): void
    {
        foreach (["echo 'one';", '$a = foo();', '$a ?? exit;', '$x or die();', '$f = function () { return 1; };', 'foo(fn() => throw new \Exception());', ';', 'static $n = 0;', 'class Local {}'] as $statement) {
            $this->assertSame(Termination::FallsThrough, $this->analyze($statement), $statement);
        }
    }

    public function testNestedTerminatorsAreNotCountedForTheOuterList(): void
    {
        $this->assertSame(Termination::Unknown, $this->analyze("while (\$x) {\n    break;\n}"));
        $this->assertSame(Termination::Unknown, $this->analyze("foreach (\$xs as \$x) {\n    return;\n}"));
        $this->assertSame(Termination::Unknown, $this->analyze("switch (\$y) {\n    case 1:\n        return;\n}"));
        $this->assertSame(Termination::FallsThrough, $this->analyze("if (\$x) {\n    return;\n}"));
        $this->assertSame(Termination::FallsThrough, $this->analyze("if (\$x) {\n    return;\n} elseif (\$y) {\n    return;\n}"));
        $this->assertSame(Termination::FallsThrough, $this->analyze("if (\$x) {\n    return;\n} else {\n    echo 1;\n}"));
    }

    public function testIfChainsTerminateOnlyWhenEveryBranchDoes(): void
    {
        $this->assertSame(Termination::Terminates, $this->analyze("if (\$x) {\n    return 1;\n} else {\n    return 2;\n}"));
        $this->assertSame(Termination::Terminates, $this->analyze("if (\$x) {\n    return 1;\n} elseif (\$y) {\n    break;\n} else {\n    throw \$e;\n}"));
        $this->assertSame(Termination::Terminates, $this->analyze("if (\$x) return 1; else return 2;"));
        $this->assertSame(Termination::Terminates, $this->analyze("if (\$x) {\n    return 1;\n} else if (\$y) {\n    return 2;\n} else {\n    return 3;\n}"));
        $this->assertSame(Termination::Terminates, $this->analyze("if (\$x):\n    return 1;\nelseif (\$y):\n    return 2;\nelse:\n    return 3;\nendif;"));
        $this->assertSame(Termination::FallsThrough, $this->analyze("if (\$x):\n    return 1;\nelse:\n    echo 2;\nendif;"));
    }

    public function testTryCatchFinally(): void
    {
        $this->assertSame(Termination::Terminates, $this->analyze("try {\n    return 1;\n} catch (\\Exception \$e) {\n    throw \$e;\n}"));
        $this->assertSame(Termination::FallsThrough, $this->analyze("try {\n    return 1;\n} catch (\\Exception \$e) {\n    echo 2;\n}"));
        $this->assertSame(Termination::Terminates, $this->analyze("try {\n    echo 1;\n} finally {\n    return 2;\n}"));
        $this->assertSame(Termination::FallsThrough, $this->analyze("try {\n    echo 1;\n} finally {\n    echo 2;\n}"));
    }

    public function testBlocksAndSequences(): void
    {
        $this->assertSame(Termination::Terminates, $this->analyze("{\n    echo 1;\n    break;\n}"));
        $this->assertSame(Termination::FallsThrough, $this->analyze("{\n    echo 1;\n}"));
        $this->assertSame(Termination::FallsThrough, $this->analyze(''));
        $this->assertSame(Termination::Unreachable, $this->analyze("break;\necho 'unreachable';"), 'a terminator followed by code is neither a fall-through nor a clean ending');
        $this->assertSame(Termination::Terminates, $this->analyze("break;;"), 'an empty statement after the terminator is not code');
        $this->assertSame(Termination::Unreachable, $this->analyze("if (\$a) {\n    return;\n} else {\n    return;\n}\necho 'unreachable';"), 'code after a fully terminating if chain');
        $this->assertSame(Termination::Terminates, $this->analyze("echo 1;\n// done\nbreak; // end"));
    }

    public function testUnmodelledShapesAreRefusedNotGuessed(): void
    {
        foreach (["?>\nhtml\n<?php\nbreak;", 'LABEL: echo 1;'] as $source) {
            $refused = false;
            try {
                $this->analyze($source);
            } catch (UnsupportedStructure) {
                $refused = true;
            }
            $this->assertTrue($refused, $source);
        }
    }

    private function analyze(string $body): Termination
    {
        $outcome = SourceTokenizer::parseContents('t.php', "<?php\nswitch (\$v) {\n    case 1:\n$body\n}\n");
        $this->assertNotNull($outcome->source, 'the snippet must parse inside a case body');
        $tokens = new TokenList($outcome->source->tokens);
        $switch = SwitchLocator::locate($tokens)[0] ?? null;
        $this->assertTrue($switch instanceof SwitchStatement, 'the wrapper switch must be located');
        if (!$switch instanceof SwitchStatement) {
            throw new \LogicException('unreachable');
        }
        $label = $switch->labels[0];

        return TerminationAnalyzer::analyze($tokens, $label->bodyStart(), $label->bodyEnd);
    }
}
