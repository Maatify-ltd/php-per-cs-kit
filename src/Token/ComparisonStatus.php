<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Token;

/**
 * Result class of comparing two sources token by token.
 */
enum ComparisonStatus
{
    /** Every non-whitespace token has the same kind and the same exact text. */
    case Equal;

    /** At least one non-whitespace token differs in kind or text, or the counts differ. */
    case Different;

    /** One of the sources could not be parsed, so no equality can be claimed. */
    case Unparsable;
}
