<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\CaseFlow;

/**
 * Raised when a structure cannot be analysed with certainty. It is never a violation: callers turn it into an
 * Unresolved diagnostic, because "cannot decide" must not be reported as "proven wrong".
 */
final class UnsupportedStructure extends \RuntimeException
{
    /**
     * @param string $reason What could not be analysed.
     * @param int $sourceLine One-based source line of the structure.
     */
    public function __construct(string $reason, public readonly int $sourceLine)
    {
        parent::__construct($reason);
    }
}
