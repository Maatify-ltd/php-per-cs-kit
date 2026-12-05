<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\CaseFlow\RecordLedger;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * Controls for review record parsing, exact matching, duplicates and stale records.
 */
final class RecordLedgerTest extends TestCase
{
    public function testFourAndFiveFieldRecordsMatchOnlyExactly(): void
    {
        [$ledger, $errors] = RecordLedger::parse("a.php\t6\tcase 1:\tLeft out on purpose.\na.php\t6\tcase 1:\tLeft out on purpose.\tWhat the next case needs.\n");
        $this->assertSame([], $errors);
        $this->assertTrue($ledger->hasClaim('a.php', 6, 'case 1:', 'Left out on purpose.', 10));
        $this->assertTrue($ledger->hasContext('a.php', 6, 'case 1:', 'Left out on purpose.', 'What the next case needs.', 10, 40));
        $this->assertSame([], $ledger->unused());
    }

    public function testAnyDifferenceInAnyFieldIsNoMatch(): void
    {
        [$ledger] = RecordLedger::parse("a.php\t6\tcase 1:\tLeft out on purpose.\n");
        $this->assertTrue(!$ledger->hasClaim('b.php', 6, 'case 1:', 'Left out on purpose.', 10));
        $this->assertTrue(!$ledger->hasClaim('a.php', 7, 'case 1:', 'Left out on purpose.', 10));
        $this->assertTrue(!$ledger->hasClaim('a.php', 6, 'case 2:', 'Left out on purpose.', 10));
        $this->assertTrue(!$ledger->hasClaim('a.php', 6, 'case 1:', 'left out on purpose.', 10));
        $this->assertTrue(!$ledger->hasClaim('a.php', 6, 'case 1:', 'Left out on purpose. ', 10));
        $this->assertTrue(!$ledger->hasContext('a.php', 6, 'case 1:', 'Left out on purpose.', 'a neighbor', 10, 40), 'a claim record is not a context record');
    }

    public function testMalformedAndDuplicateRecordsAreErrors(): void
    {
        foreach ([
            "a.php\t6\tcase 1:\n",
            "a.php\t6\tcase 1:\tx\ty\tz\n",
            "a.php\tsix\tcase 1:\tx\n",
            "a.php\t0\tcase 1:\tx\n",
            "\t6\tcase 1:\tx\n",
            "a.php\t6\t\tx\n",
            "/abs/a.php\t6\tcase 1:\tx\n",
            "../a.php\t6\tcase 1:\tx\n",
            "a.php\t6\tcase 1:\tx\t\n",
        ] as $contents) {
            [, $errors] = RecordLedger::parse($contents);
            $this->assertSame(['RECORD_MALFORMED'], array_map(static fn($d): string => $d->code, $errors), json_encode($contents) ?: '');
            $this->assertSame(Outcome::Error, $errors[0]->outcome);
        }
        [$ledger, $errors] = RecordLedger::parse("a.php\t6\tcase 1:\tx\n\na.php\t6\tcase 1:\tx\n");
        $this->assertSame(['RECORD_DUPLICATE'], array_map(static fn($d): string => $d->code, $errors));
        $this->assertSame(3, $errors[0]->line);
        $this->assertTrue($ledger->hasClaim('a.php', 6, 'case 1:', 'x', 10));
    }

    public function testAnUnconsumedRecordIsStaleAndReportedUnresolved(): void
    {
        [$ledger] = RecordLedger::parse("a.php\t6\tcase 1:\tx\nb.php\t9\tcase 2:\ty\n");
        $this->assertTrue($ledger->hasClaim('a.php', 6, 'case 1:', 'x', 10));
        $unused = $ledger->unused();
        $this->assertSame(1, count($unused));
        $this->assertSame('RECORD_UNUSED', $unused[0]->code);
        $this->assertSame(Outcome::Unresolved, $unused[0]->outcome);
        $this->assertSame('b.php', $unused[0]->path);
        $this->assertSame(9, $unused[0]->line);
        $this->assertSame([], RecordLedger::none()->unused());
    }

    public function testAskingAgainAboutTheSameOccurrenceIsNotASecondOccurrence(): void
    {
        [$ledger] = RecordLedger::parse("a.php\t6\tcase 1:\tx\n");
        $this->assertTrue($ledger->hasClaim('a.php', 6, 'case 1:', 'x', 10));
        $this->assertTrue($ledger->hasClaim('a.php', 6, 'case 1:', 'x', 10));
        $this->assertSame([], $ledger->ambiguous());
        $this->assertSame([], $ledger->unused());
    }

    public function testARecordThatMatchesTwoDistinctOccurrencesIsAmbiguousAndNeverAuthorizesBoth(): void
    {
        [$ledger] = RecordLedger::parse("a.php\t6\tcase 1:\tx\n");
        $this->assertTrue($ledger->hasClaim('a.php', 6, 'case 1:', 'x', 10));
        $this->assertTrue($ledger->hasClaim('a.php', 6, 'case 1:', 'x', 80));
        $ambiguous = $ledger->ambiguous();
        $this->assertSame(['RECORD_AMBIGUOUS'], array_map(static fn($d): string => $d->code, $ambiguous));
        $this->assertSame(Outcome::Unresolved, $ambiguous[0]->outcome);
        $this->assertSame([], $ledger->unused(), 'the record was matched, it is ambiguous rather than stale');
    }

    public function testAContextRecordIsBoundPerClaimAndNeighborOccurrence(): void
    {
        [$ledger] = RecordLedger::parse("a.php\t6\tcase 1:\tx\tn\n");
        $this->assertTrue($ledger->hasContext('a.php', 6, 'case 1:', 'x', 'n', 10, 40));
        $this->assertTrue($ledger->hasContext('a.php', 6, 'case 1:', 'x', 'n', 10, 40));
        $this->assertSame([], $ledger->ambiguous());
        $this->assertTrue($ledger->hasContext('a.php', 6, 'case 1:', 'x', 'n', 10, 90));
        $this->assertSame(['RECORD_AMBIGUOUS'], array_map(static fn($d): string => $d->code, $ledger->ambiguous()));
    }
}
