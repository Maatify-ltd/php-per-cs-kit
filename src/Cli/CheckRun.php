<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Cli;

use Maatify\PerCsKit\Report\VerificationReport;

/**
 * The verdict of one composed run with the facts that explain it.
 */
final readonly class CheckRun
{
    /**
     * @param VerificationReport $report The verdict.
     * @param int $examined Number of captured PHP source files that the examination checks actually ran over: 0 when the run stopped before any of them (overlapping roots, an inventory that did not complete or found nothing).
     * @param int $ignored Number of regular files below the roots that are not selected as PHP source and were not examined.
     * @param int $captured Number of PHP source files the inventory captured, whether or not a check ran over them.
     */
    public function __construct(public VerificationReport $report, public int $examined, public int $ignored, public int $captured = 0) {}
}
