<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Token;

/**
 * Result of {@see TokenComparison}: a status and, for a difference, the first mismatching token pair.
 */
final readonly class ComparisonResult
{
    /**
     * @param ComparisonStatus $status Equal, Different or Unparsable.
     * @param int $significantIndex Zero-based index in the non-whitespace stream of the first difference, or -1.
     * @param string $before Description of the before token (kind and exact text), or an empty string.
     * @param string $after Description of the after token (kind and exact text), or an empty string.
     */
    public function __construct(
        public ComparisonStatus $status,
        public int $significantIndex = -1,
        public string $before = '',
        public string $after = '',
    ) {}

    /**
     * Tells whether the two sources differ at most in whitespace tokens.
     */
    public function isEqual(): bool
    {
        return $this->status === ComparisonStatus::Equal;
    }
}
