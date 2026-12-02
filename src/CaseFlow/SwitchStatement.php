<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\CaseFlow;

/**
 * One located `switch` statement: its body range and its labels in source order.
 */
final readonly class SwitchStatement
{
    /**
     * @param int $switchIndex Index of the `switch` token.
     * @param int $bodyEnd Index of the closing brace, or of `endswitch` in the alternative syntax.
     * @param list<CaseLabel> $labels Labels owned by this switch, nested switches excluded.
     */
    public function __construct(public int $switchIndex, public int $bodyEnd, public array $labels) {}
}
