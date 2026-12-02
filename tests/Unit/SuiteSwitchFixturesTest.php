<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\CaseFlow\RecordLedger;
use Maatify\PerCsKit\CaseFlow\SwitchChecker;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Tests\TestCase;
use Maatify\PerCsKit\Token\SourceTokenizer;

/**
 * Runs the section 5.2 fixtures of the shared PER-CS conformance suite 2.0.0 (central 028ae94, copied under
 * docs/evidence/phase-3/suite) through the new checker.
 *
 * This is a SCOPED result: it covers the `rule: 5.2` fixtures that concern switch and case (13 of the suite's 28),
 * through this one check and no other. It is not the suite's FULL 28 of 28, which only the composed command can
 * qualify in Phase 5, and it does not cover the remaining baseline gaps (pipes, attributes, `yield from`).
 */
final class SuiteSwitchFixturesTest extends TestCase
{
    public function testEveryFixtureOfRuleFiveTwoGetsTheSpecifiedResult(): void
    {
        $file = dirname(__DIR__, 2) . '/docs/evidence/phase-3/suite/fixtures.php';
        $this->assertTrue(is_file($file), 'the copied suite fixtures must be present');
        /** @var array<string, array{source: string, passes: bool, rule: string, review?: array{line: int, case: string, comment: string}}> $fixtures */
        $fixtures = require $file;

        $covered = 0;
        foreach ($fixtures as $name => $fixture) {
            if ($fixture['rule'] !== '5.2') {
                continue;
            }
            $covered++;
            $outcome = SourceTokenizer::parseContents("$name.php", $fixture['source']);
            $this->assertNotNull($outcome->source, "$name must parse");
            $records = '';
            if (isset($fixture['review'])) {
                $review = $fixture['review'];
                $records = "$name.php\t{$review['line']}\t{$review['case']}\t{$review['comment']}\n";
            }
            [$ledger, $errors] = RecordLedger::parse($records);
            $this->assertSame([], $errors);
            $found = SwitchChecker::verify([$outcome->source], $ledger);

            if ($fixture['passes']) {
                $this->assertSame([], array_map(static fn($d): string => $d->code, $found), "$name must be accepted");
                continue;
            }
            $violations = array_filter($found, static fn($d): bool => $d->outcome === Outcome::Violation);
            $this->assertTrue($violations !== [], "$name must be a proven violation, got " . json_encode(array_map(static fn($d): string => $d->code, $found)));
        }
        $this->assertSame(13, $covered, 'the suite carries 13 fixtures for rule 5.2');
    }
}
