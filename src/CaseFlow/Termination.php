<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\CaseFlow;

/**
 * What can be proven about whether control leaves the end of a statement list.
 */
enum Termination
{
    /** Every path ends in `break`, `continue`, `return`, `throw`, `exit`/`die` or `goto`. */
    case Terminates;

    /** Some path provably reaches the end of the list, for example an ordinary statement or an `if` without `else`. */
    case FallsThrough;

    /** A terminating statement is followed by more code, which can never run: neither a clean ending nor a fall-through, and never excused by a claim. */
    case Unreachable;

    /** Termination cannot be proven or refuted (loops, nested switches, `declare`): never read as either answer. */
    case Unknown;
}
