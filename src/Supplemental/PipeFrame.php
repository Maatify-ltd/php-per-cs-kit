<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

/**
 * Mutable bookkeeping of one open group while {@see PipeStatementScanner} walks a token stream.
 *
 * A statement frame (the file level and every `{` block) tracks where its current statement began; any other frame
 * (parentheses, brackets, attributes, match arms, string interpolation) never decides a statement start.
 */
final class PipeFrame
{
    /** Index of the first meaningful token of the current statement, or null before one has started. */
    public ?int $start = null;

    /** True once an arrow `=>` was seen at this level of the current statement: its expression start is unclear. */
    public bool $ambiguous = false;

    /** True when the current statement starts with a control keyword, whose body may be a brace-less statement. */
    public bool $control = false;

    /** True when the current statement is a `case` or `default` label that has not reached its colon. */
    public bool $label = false;

    /** Number of ternary `?` seen in the current label, so that the label colon is told from a ternary colon. */
    public int $ternary = 0;

    /**
     * @param bool $statement Whether this frame holds statements (file level or a brace block).
     */
    public function __construct(public readonly bool $statement) {}

    /**
     * Ends the current statement.
     */
    public function reset(): void
    {
        $this->start = null;
        $this->ambiguous = false;
        $this->control = false;
        $this->label = false;
        $this->ternary = 0;
    }
}
