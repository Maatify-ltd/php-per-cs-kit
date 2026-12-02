<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Tests\Unit;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Report\RequiredChecks;
use Maatify\PerCsKit\Report\VerificationReport;
use Maatify\PerCsKit\Tests\TestCase;

/**
 * Controls for the result model: outcomes, deterministic order and the rule that incomplete is never compliant.
 */
final class VerificationReportTest extends TestCase
{
    public function testCompleteCleanReportIsAccepted(): void
    {
        $report = new VerificationReport([], ['a', 'b'], ['a', 'b']);
        $this->assertSame(Outcome::Accepted, $report->outcome());
        $this->assertSame(0, $report->exitCode());
        $this->assertSame("RESULT ACCEPTED exit=0 diagnostics=0\n", $report->render());
    }

    public function testMissingRequiredCheckIsNeverAccepted(): void
    {
        $report = new VerificationReport([], ['a'], ['a', 'b']);
        $this->assertSame(Outcome::Unresolved, $report->outcome());
        $this->assertSame(3, $report->exitCode());
        $this->assertSame('INCOMPLETE_VERIFICATION', $report->diagnostics()[0]->code);
        $this->assertSame(['b'], $report->missingChecks());
    }

    public function testCurrentCheckSetIsIncompleteSoNoRunCanBeCompliantYet(): void
    {
        $report = new VerificationReport([], RequiredChecks::implemented(), RequiredChecks::all());
        $this->assertSame(Outcome::Unresolved, $report->outcome());
        $this->assertTrue(count($report->missingChecks()) >= 4);
    }

    public function testWorstOutcomeWins(): void
    {
        $unresolved = new Diagnostic(Outcome::Unresolved, 'U', 'a.php', 1, 'u');
        $violation = new Diagnostic(Outcome::Violation, 'V', 'a.php', 2, 'v');
        $error = new Diagnostic(Outcome::Error, 'E', 'a.php', 3, 'e');
        $this->assertSame(Outcome::Violation, (new VerificationReport([$unresolved, $violation], [], []))->outcome());
        $this->assertSame(8, (new VerificationReport([$unresolved, $violation], [], []))->exitCode());
        $this->assertSame(Outcome::Error, (new VerificationReport([$violation, $error, $unresolved], [], []))->outcome());
        $this->assertSame(2, (new VerificationReport([$violation, $error], [], []))->exitCode());
    }

    public function testReportOrderIsDeterministicRegardlessOfInputOrder(): void
    {
        $first = new Diagnostic(Outcome::Violation, 'B_CODE', 'b.php', 1, 'm');
        $second = new Diagnostic(Outcome::Violation, 'A_CODE', 'a.php', 9, 'm');
        $third = new Diagnostic(Outcome::Violation, 'A_CODE', 'a.php', 2, 'm');
        $one = new VerificationReport([$first, $second, $third], [], []);
        $two = new VerificationReport([$third, $first, $second], [], []);
        $this->assertSame($one->render(), $two->render());
        $this->assertSame(['a.php:2', 'a.php:9', 'b.php:1'], array_map(
            static fn(Diagnostic $d): string => $d->path . ':' . $d->line,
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
