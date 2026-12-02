<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

/**
 * One permitted whitespace edit of strategy B, defined by its structural context in the original token stream.
 */
interface EditPattern
{
    /**
     * Returns a short name used in reports.
     */
    public function name(): string;

    /**
     * Tells whether one changed gap is exactly this permitted edit in its exact structural context.
     *
     * @param SourceStructure $original The original source's structure; the context is always read from the original.
     */
    public function matches(SourceStructure $original, GapEdit $edit): bool;
}
