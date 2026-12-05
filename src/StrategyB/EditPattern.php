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
     * Returns the edits that this pattern accounts for, judged as whole patterns on the original and the rewrite.
     *
     * A pattern claims an edit only when the complete permitted edit is proven, never because one gap looks like part of
     * it. Unclaimed edits stay violations. A pattern must not claim an edit that another construct explains.
     *
     * @param SourceStructure $original The original source's structure; the context is always read from the original.
     * @param SourceStructure $rewritten The rewrite's structure; its non-whitespace tokens equal the original's.
     * @param list<GapEdit> $edits Every changed gap of the file, in source order.
     *
     * @return list<int> Positions in `$edits` that are claimed, ascending.
     */
    public function claim(SourceStructure $original, SourceStructure $rewritten, array $edits): array;
}
