<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Report;

/**
 * Immutable, deterministic compliance verdict of a verification run.
 *
 * The set of required checks is the canonical {@see RequiredChecks::all()} and cannot be replaced by the caller. A
 * run is compliant only when it holds no diagnostic and every required check has been executed. A check that is
 * required but not yet implemented can never be reported as executed, so while any required check is missing the
 * verdict is {@see Outcome::Unresolved} with an explicit `INCOMPLETE_VERIFICATION` diagnostic. Partial aggregation
 * without a verdict is {@see DiagnosticList}.
 */
final readonly class VerificationReport
{
    /**
     * @var list<Diagnostic> Findings including any synthesised incompleteness finding, in report order.
     */
    private array $diagnostics;

    /**
     * @var list<string> Identifiers of the required checks that did not run, in canonical order.
     */
    private array $missing;

    /**
     * @param list<Diagnostic> $diagnostics Findings of the executed checks, in any order.
     * @param list<string> $executedChecks Identifiers of the checks that ran to completion; each must be implemented.
     *
     * @throws \InvalidArgumentException When an identifier is unknown or names a required check that is not implemented.
     */
    public function __construct(array $diagnostics, array $executedChecks)
    {
        $implemented = RequiredChecks::implemented();
        foreach ($executedChecks as $check) {
            if (!in_array($check, $implemented, true)) {
                throw new \InvalidArgumentException(sprintf('"%s" is not an implemented required check and cannot be reported as executed.', $check));
            }
        }

        $this->missing = array_values(array_diff(RequiredChecks::all(), $executedChecks));
        $all = $diagnostics;
        if ($this->missing !== []) {
            $all[] = new Diagnostic(
                Outcome::Unresolved,
                'INCOMPLETE_VERIFICATION',
                '',
                0,
                'Required checks did not run: ' . implode(', ', $this->missing) . '.',
            );
        }
        $this->diagnostics = (new DiagnosticList($all))->sorted();
    }

    /**
     * Returns the required check identifiers that were not executed, in canonical order.
     *
     * @return list<string>
     */
    public function missingChecks(): array
    {
        return $this->missing;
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
     * Returns the verdict: the worst severity among the diagnostics, or Accepted only when there are none.
     */
    public function outcome(): Outcome
    {
        return (new DiagnosticList($this->diagnostics))->worst() ?? Outcome::Accepted;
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
