<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Cli;

use Maatify\PerCsKit\Report\Diagnostic;

/**
 * Result of the real PHP syntax validation of a set of sources.
 */
final readonly class SyntaxResult
{
    /**
     * @param list<Diagnostic> $diagnostics One finding per source that PHP rejects and per failure of the validation itself.
     * @param bool $completed Whether PHP judged every source (a start failure, a timeout or an unrecognised answer is not a judgment).
     */
    public function __construct(public array $diagnostics, public bool $completed) {}
}
