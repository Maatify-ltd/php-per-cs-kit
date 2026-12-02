<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\CaseFlow;

/**
 * One `case` or `default` label of a switch and the token range of the body it owns.
 */
final readonly class CaseLabel
{
    /**
     * @param int $keywordIndex Index of the `case` or `default` token.
     * @param int $colonIndex Index of the `:` (or legacy `;`) that ends the label.
     * @param int $bodyEnd Exclusive end index of the body: the next label of the same switch, or the end of the switch body.
     * @param bool $isDefault Whether this is the `default` label.
     * @param string $text Label text from the keyword through the colon, with every whitespace token reduced to one space; the bytes of every other token, string literals included, are kept exactly.
     * @param int $line One-based line of the keyword.
     */
    public function __construct(
        public int $keywordIndex,
        public int $colonIndex,
        public int $bodyEnd,
        public bool $isDefault,
        public string $text,
        public int $line,
    ) {}

    /**
     * Returns the index of the first token of the body.
     */
    public function bodyStart(): int
    {
        return $this->colonIndex + 1;
    }
}
