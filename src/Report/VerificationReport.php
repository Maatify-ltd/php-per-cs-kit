<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Report;

/**
 * Immutable, deterministic compliance verdict of a verification run.
 *
 * The set of required checks is the canonical {@see RequiredChecks::all()} and cannot be replaced by the caller. A
 * run is compliant only when it holds no diagnostic and every required check has been executed. While any required
 * check is missing the report adds an Unresolved `INCOMPLETE_VERIFICATION` diagnostic and the verdict is the worst outcome of all
 * diagnostics (Error over Violation over Unresolved): it may be an Error or a Violation, never Accepted. Partial aggregation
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
     * @param list<string> $executedChecks Identifiers of the checks that ran to completion; each must be a required check.
     *
     * @throws \InvalidArgumentException When an identifier is unknown that is not a required check.
     */
    public function __construct(array $diagnostics, array $executedChecks)
    {
        $required = RequiredChecks::all();
        foreach ($executedChecks as $check) {
            if (!in_array($check, $required, true)) {
                throw new \InvalidArgumentException(sprintf('"%s" is not a required check and cannot be reported as executed.', $check));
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
     * The text depends only on the report content, never on time, locale or absolute paths. Paths and messages are escaped by
     * `OneLine`, so a name or a text that holds a line break, a control character or an invalid byte cannot add, split or
     * forge a line.
     */
    public function render(): string
    {
        $lines = [];
        foreach ($this->diagnostics as $diagnostic) {
            // `-` stands for a finding of the run as a whole (an empty path); a real path that is spelled `-` is written `\x2D`, so the two never read alike.
            $location = $diagnostic->path === '' ? '-' : ($diagnostic->path === '-' ? '\x2D' : OneLine::escape($diagnostic->path)) . ($diagnostic->line > 0 ? ':' . $diagnostic->line : '');
            $lines[] = sprintf('%s %s %s %s', strtoupper($diagnostic->outcome->name), $diagnostic->code, $location, OneLine::escape($diagnostic->message));
        }
        $lines[] = sprintf('RESULT %s exit=%d diagnostics=%d', strtoupper($this->outcome()->name), $this->exitCode(), count($this->diagnostics));

        return implode("\n", $lines) . "\n";
    }
}
