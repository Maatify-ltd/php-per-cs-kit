<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Supplemental\SupplementalChecker;
use Maatify\PerCsKit\Tests\AssertionFailed;
use Maatify\PerCsKit\Tests\TestCase;
use Maatify\PerCsKit\Token\SourceTokenizer;

/**
 * Runs the supplemental-gap fixtures of the shared PER-CS conformance suite 2.0.0 (copied under
 * docs/evidence/phase-3/suite) through the supplemental checker.
 *
 * This is a SCOPED result: 13 of the suite's 28 fixtures (eight pipe fixtures, three anonymous class attribute fixtures and
 * two `yield from` fixtures), through this one check. The parameter attribute fixtures of section 12.2 belong to the
 * argument and attribute strategy and are not run here.
 *
 * A fixture that needs a newer PHP than the host (the pipe fixtures need 8.5) is never skipped and never accepted: on an older host
 * the tokenizer's PARSE_FAILURE error, naming the running version, is the asserted outcome.
 */
final class SupplementalSuiteFixturesTest extends TestCase
{
    /** Expected violation codes of every failing fixture that this checker owns. */
    private const array VIOLATIONS = [
        'pipe-missing-spaces' => ['PIPE_SPACING'],
        'pipe-trailing-placement' => ['PIPE_TRAILING_PLACEMENT'],
        'pipe-comment-line-break-trailing' => ['PIPE_LEADING_PLACEMENT'],
        'pipe-multiline-operand-overindent' => ['PIPE_CONTINUATION_INDENT'],
        'anonymous-class-attribute-same-line' => ['ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE', 'ANONYMOUS_CLASS_DECLARATION_SAME_LINE'],
        'array-yield-from-invalid' => ['YIELD_FROM_ARRAY_OPENER_OWN_LINE'],
    ];

    /** Passing fixtures that this checker owns. */
    private const array PASSES = [
        'pipe-leading-placement',
        'pipe-single-line-spacing',
        'pipe-comment-line-break-leading',
        'pipe-multiline-operand-indent',
        'anonymous-class-attribute',
        'anonymous-class-multiline-attribute',
        'array-yield-from-valid',
    ];

    public function testEveryOwnedFixtureGetsTheSpecifiedResult(): void
    {
        $covered = 0;
        foreach ($this->fixtures() as $name => $fixture) {
            if (!array_key_exists($name, self::VIOLATIONS) && !in_array($name, self::PASSES, true)) {
                continue;
            }
            $covered++;
            $outcome = SourceTokenizer::parseContents("$name.php", $fixture['source']);
            if ($outcome->source === null) {
                $this->assertTrue(version_compare((string) phpversion(), $fixture['requires'], '<'), "$name must parse on a host that meets its requirement");
                $this->assertNotNull($outcome->diagnostic, "$name needs an explicit outcome");
                $this->assertSame(Outcome::Error, $outcome->diagnostic->outcome);
                $this->assertSame('PARSE_FAILURE', $outcome->diagnostic->code);
                $this->assertTrue(str_contains($outcome->diagnostic->message, PHP_VERSION), "$name names the running PHP version");
                continue;
            }
            $found = SupplementalChecker::verify([$outcome->source]);
            $codes = array_map(static fn(Diagnostic $diagnostic): string => $diagnostic->outcome->name . ':' . $diagnostic->code, $found);
            if ($fixture['passes']) {
                $this->assertSame([], $codes, "$name must be accepted");
                continue;
            }
            $expected = array_map(static fn(string $code): string => 'Violation:' . $code, self::VIOLATIONS[$name] ?? []);
            sort($codes, SORT_STRING);
            $this->assertSame($expected, $codes, "$name must be exactly the proven violations");
        }
        $this->assertSame(13, $covered, 'the owned fixtures of the suite are 13');
    }

    public function testTheOwnedFixtureListsMatchTheSuitePassFlags(): void
    {
        foreach ($this->fixtures() as $name => $fixture) {
            if (array_key_exists($name, self::VIOLATIONS)) {
                $this->assertSame(false, $fixture['passes'], "$name is a failing fixture");
            } elseif (in_array($name, self::PASSES, true)) {
                $this->assertSame(true, $fixture['passes'], "$name is a passing fixture");
            }
        }
    }

    /**
     * Loads and shape-checks the copied suite fixtures.
     *
     * @return array<string, array{source: string, passes: bool, requires: string}>
     */
    private function fixtures(): array
    {
        $file = dirname(__DIR__, 2) . '/docs/evidence/phase-3/suite/fixtures.php';
        $this->assertTrue(is_file($file), 'the copied suite fixtures must be present');
        $raw = require $file;
        if (!is_array($raw)) {
            throw new AssertionFailed('the suite must return an array');
        }
        $fixtures = [];
        foreach ($raw as $name => $fixture) {
            if (!is_string($name) || !is_array($fixture)) {
                throw new AssertionFailed('a fixture is an array named by a string');
            }
            $source = $fixture['source'] ?? null;
            $passes = $fixture['passes'] ?? null;
            $requires = $fixture['requires'] ?? '8.0.0';
            if (!is_string($source) || !is_bool($passes) || !is_string($requires)) {
                throw new AssertionFailed("$name has not the documented shape");
            }
            $fixtures[$name] = ['source' => $source, 'passes' => $passes, 'requires' => $requires];
        }

        return $fixtures;
    }
}
