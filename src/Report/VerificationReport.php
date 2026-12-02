<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Report;

/**
 * Immutable, deterministic result of a verification run.
 *
 * A report is compliant only when it holds no diagnostic and every required check has actually run. Required checks
 * that did not run turn an otherwise clean report into {@see Outcome::Unresolved} with an explicit
 * `INCOMPLETE_VERIFICATION` diagnostic, so a partial verification can never be reported as compliant.
 */
final readonly class VerificationReport
{
    /**
     * @var list<Diagnostic> Findings including any synthesised incompleteness finding, in report order.
     */
    private array $diagnostics;

    /**
     * @param list<Diagnostic> $diagnostics Findings of the executed checks, in any order.
     * @param list<string> $executedChecks Identifiers of the checks that ran to completion.
     * @param list<string> $requiredChecks Identifiers of every check the run must execute to be complete.
     */
    public function __construct(array $diagnostics, private array $executedChecks, private array $requiredChecks)
    {
        $all = $diagnostics;
        $missing = $this->missingChecks();
        if ($missing !== []) {
            $all[] = new Diagnostic(
                Outcome::Unresolved,
                'INCOMPLETE_VERIFICATION',
                '',
                0,
                'Required checks did not run: ' . implode(', ', $missing) . '.',
            );
        }
        usort($all, Diagnostic::compare(...));
        $this->diagnostics = $all;
    }

    /**
     * Returns the required check identifiers that were not executed, in the required order.
     *
     * @return list<string>
     */
    public function missingChecks(): array
    {
        return array_values(array_diff($this->requiredChecks, $this->executedChecks));
    }

    /**
     * Returns every diagnostic in the deterministic report order.
     *
     * @return list<Diagnostic>
     */
    public function diagnostics(): array
    {
        return $this->diagnostics;
    }

    /**
     * Returns the worst outcome among the diagnostics, or Accepted when there are none.
     */
    public function outcome(): Outcome
    {
        $worst = Outcome::Accepted;
        foreach ($this->diagnostics as $diagnostic) {
            if ($diagnostic->outcome->rank() > $worst->rank()) {
                $worst = $diagnostic->outcome;
            }
        }

        return $worst;
    }

    /**
     * Returns the documented process exit status of the report outcome.
     */
    public function exitCode(): int
    {
        return $this->outcome()->exitCode();
    }

    /**
     * Renders the report as stable text, one line per diagnostic followed by a summary line.
     *
     * The text depends only on the report content, never on time, locale or absolute paths.
     */
    public function render(): string
    {
        $lines = [];
        foreach ($this->diagnostics as $diagnostic) {
            $location = $diagnostic->path === '' ? '-' : $diagnostic->path . ($diagnostic->line > 0 ? ':' . $diagnostic->line : '');
            $lines[] = sprintf('%s %s %s %s', strtoupper($diagnostic->outcome->name), $diagnostic->code, $location, $diagnostic->message);
        }
        $lines[] = sprintf('RESULT %s exit=%d diagnostics=%d', strtoupper($this->outcome()->name), $this->exitCode(), count($this->diagnostics));

        return implode("\n", $lines) . "\n";
    }
}
