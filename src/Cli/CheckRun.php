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
     * @param int $examined Number of PHP source files that were captured and examined.
     * @param int $ignored Number of regular files below the roots that are not selected as PHP source and were not examined.
     */
    public function __construct(public VerificationReport $report, public int $examined, public int $ignored) {}
}
