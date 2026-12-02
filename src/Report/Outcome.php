<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Report;

/**
 * Final outcome of a verification run and its documented process exit status.
 *
 * Only {@see Outcome::Accepted} is a success. {@see Outcome::Unresolved} is a distinct non-success: it states that
 * the run could not prove the source compliant or non-compliant, and it is never reported as a proven violation.
 */
enum Outcome: int
{
    case Accepted = 0;
    case Error = 2;
    case Unresolved = 3;
    case Violation = 8;

    /**
     * Returns the severity rank used to combine outcomes: the highest rank wins.
     *
     * An operational error outranks a proven violation, which outranks an unresolved context, so a run is never
     * summarised by a weaker outcome than the worst finding it holds.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Accepted => 0,
            self::Unresolved => 1,
            self::Violation => 2,
            self::Error => 3,
        };
    }

    /**
     * Returns the process exit status of this outcome (0, 2, 3 or 8).
     */
    public function exitCode(): int
    {
        return $this->value;
    }
}
