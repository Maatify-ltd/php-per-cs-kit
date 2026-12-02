<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Report;

/**
 * Generic, immutable collection of diagnostics from any partial verification step.
 *
 * It aggregates and orders findings and names the worst severity among them. It deliberately has no compliance
 * verdict: an empty list means only that this step found nothing, never that the source is compliant. Only
 * {@see VerificationReport}, which is governed by the canonical required-check set, can decide that.
 */
final readonly class DiagnosticList
{
    /**
     * @param list<Diagnostic> $diagnostics Findings in any order.
     */
    public function __construct(private array $diagnostics) {}

    /**
     * Returns the findings in the deterministic total order of {@see Diagnostic::compare()}.
     *
     * @return list<Diagnostic>
     */
    public function sorted(): array
    {
        $sorted = $this->diagnostics;
        usort($sorted, Diagnostic::compare(...));

        return $sorted;
    }

    /**
     * Returns the worst severity among the findings, or null when there are none.
     */
    public function worst(): ?Outcome
    {
        $worst = null;
        foreach ($this->diagnostics as $diagnostic) {
            if ($worst === null || $diagnostic->outcome->rank() > $worst->rank()) {
                $worst = $diagnostic->outcome;
            }
        }

        return $worst;
    }
}
