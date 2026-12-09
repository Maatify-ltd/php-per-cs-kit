<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\DiagnosticList;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Report\RequiredChecks;
use Maatify\PerCsKit\Report\VerificationReport;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * Controls for the result model: outcomes, deterministic order and the rule that incomplete is never compliant.
 */
final class VerificationReportTest extends TestCase
{
    public function testCanonicalRequiredSetIncludesTheBaseLaneAndSyntaxValidation(): void
    {
        $all = RequiredChecks::all();
        $this->assertTrue(in_array(RequiredChecks::BASE_PRESET_LANE, $all, true));
        $this->assertTrue(in_array(RequiredChecks::PHP_SYNTAX_VALIDATION, $all, true));
        $this->assertSame(8, count($all));
        $this->assertSame(count($all), count(array_unique($all)));
    }

    public function testARunIsCompliantOnlyWhenEveryRequiredCheckExecutedAndNothingWasFound(): void
    {
        $report = new VerificationReport([], RequiredChecks::all());
        $this->assertSame(Outcome::Accepted, $report->outcome());
        $this->assertSame(0, $report->exitCode());
        $this->assertSame([], $report->missingChecks());
        $this->assertSame([], $report->diagnostics());
        foreach (RequiredChecks::all() as $check) {
            $partial = new VerificationReport([], array_values(array_diff(RequiredChecks::all(), [$check])));
            $this->assertSame(Outcome::Unresolved, $partial->outcome(), $check);
            $this->assertSame(3, $partial->exitCode(), $check);
            $this->assertSame([$check], $partial->missingChecks(), $check);
            $this->assertSame('INCOMPLETE_VERIFICATION', $partial->diagnostics()[0]->code, $check);
        }
    }

    public function testEmptyExecutedListIsNotAcceptedEither(): void
    {
        $report = new VerificationReport([], []);
        $this->assertSame(Outcome::Unresolved, $report->outcome());
        $this->assertSame(RequiredChecks::all(), $report->missingChecks());
    }

    public function testClaimingAnUnknownCheckAsExecutedIsRejected(): void
    {
        $this->expectInvalid(static fn(): VerificationReport => new VerificationReport([], ['made-up-check']));
    }

    public function testGenericDiagnosticListHasNoComplianceVerdict(): void
    {
        $this->assertSame(null, (new DiagnosticList([]))->worst());
        $violation = new Diagnostic(Outcome::Violation, 'V', 'a.php', 1, 'v');
        $this->assertSame(Outcome::Violation, (new DiagnosticList([$violation]))->worst());
    }

    public function testTiesOnEveryOtherFieldAreOrderedBySeverity(): void
    {
        $violation = new Diagnostic(Outcome::Violation, 'SAME', 'a.php', 1, 'm');
        $error = new Diagnostic(Outcome::Error, 'SAME', 'a.php', 1, 'm');
        $one = new DiagnosticList([$violation, $error]);
        $two = new DiagnosticList([$error, $violation]);
        $this->assertSame(array_map(static fn(Diagnostic $d): string => $d->outcome->name, $one->sorted()), array_map(static fn(Diagnostic $d): string => $d->outcome->name, $two->sorted()));
    }

    public function testNumericLookingPathsAreOrderedBytewiseNotNumerically(): void
    {
        $nine = new Diagnostic(Outcome::Error, 'E', '9', 1, 'm');
        $ten = new Diagnostic(Outcome::Error, 'E', '10', 1, 'm');
        $this->assertTrue(Diagnostic::compare($ten, $nine) < 0, '"10" sorts before "9" bytewise');
        $this->assertTrue(Diagnostic::compare($nine, $ten) > 0);
        $messageNine = new Diagnostic(Outcome::Error, 'E', 'a', 1, '9');
        $messageTen = new Diagnostic(Outcome::Error, 'E', 'a', 1, '10');
        $this->assertTrue(Diagnostic::compare($messageTen, $messageNine) < 0);
    }

    public function testWorstOutcomeWins(): void
    {
        $unresolved = new Diagnostic(Outcome::Unresolved, 'U', 'a.php', 1, 'u');
        $violation = new Diagnostic(Outcome::Violation, 'V', 'a.php', 2, 'v');
        $error = new Diagnostic(Outcome::Error, 'E', 'a.php', 3, 'e');
        $this->assertSame(Outcome::Violation, (new VerificationReport([$unresolved, $violation], []))->outcome());
        $this->assertSame(8, (new VerificationReport([$unresolved, $violation], []))->exitCode());
        $this->assertSame(Outcome::Error, (new VerificationReport([$violation, $error, $unresolved], []))->outcome());
        $this->assertSame(2, (new VerificationReport([$violation, $error], []))->exitCode());
    }

    public function testReportOrderIsDeterministicRegardlessOfInputOrder(): void
    {
        $first = new Diagnostic(Outcome::Violation, 'B_CODE', 'b.php', 1, 'm');
        $second = new Diagnostic(Outcome::Violation, 'A_CODE', 'a.php', 9, 'm');
        $third = new Diagnostic(Outcome::Violation, 'A_CODE', 'a.php', 2, 'm');
        $one = new VerificationReport([$first, $second, $third], []);
        $two = new VerificationReport([$third, $first, $second], []);
        $this->assertSame($one->render(), $two->render());
        $this->assertSame(['-:0', 'a.php:2', 'a.php:9', 'b.php:1'], array_map(
            static fn(Diagnostic $d): string => ($d->path === '' ? '-' : $d->path) . ':' . $d->line,
            $one->diagnostics(),
        ));
    }

    public function testAcceptedCannotBeADiagnostic(): void
    {
        $this->expectInvalid(static fn(): Diagnostic => new Diagnostic(Outcome::Accepted, 'OK', '', 0, 'm'));
        $this->expectInvalid(static fn(): Diagnostic => new Diagnostic(Outcome::Error, 'bad code', '', 0, 'm'));
        $this->expectInvalid(static fn(): Diagnostic => new Diagnostic(Outcome::Error, 'E', '', -1, 'm'));
    }

    private function expectInvalid(\Closure $call): void
    {
        try {
            $call();
        } catch (\InvalidArgumentException) {
            return;
        }
        $this->assertTrue(false, 'Expected InvalidArgumentException.');
    }
}
