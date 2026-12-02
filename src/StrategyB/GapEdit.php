<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

/**
 * One changed whitespace gap between two consecutive significant tokens of the original source.
 */
final readonly class GapEdit
{
    /**
     * @param int $index Index in the significant-token list of the token before the gap (the gap precedes `$index + 1`).
     * @param string $before Whitespace bytes of the gap in the original.
     * @param string $after Whitespace bytes of the same gap after the run.
     * @param int $line Line of the token after the gap in the original.
     */
    public function __construct(public int $index, public string $before, public string $after, public int $line) {}
}
