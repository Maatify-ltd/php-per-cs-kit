<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\CaseFlow;

/**
 * One review record: exact-occurrence evidence that an unusual fall-through wording, or a claim together with one
 * neighboring comment, has a genuinely clear and consistent meaning.
 */
final readonly class ClaimRecord
{
    /**
     * @param string $file Repository-relative path of the source file.
     * @param int $line One-based line of the owning `case` or `default` label.
     * @param string $label Label text as {@see CaseLabel::$text} reports it.
     * @param string $comment Exact claim comment text, without its comment marker.
     * @param string|null $neighbor Exact text of the one neighboring comment a context record attests, or null for a claim record.
     * @param int $recordLine One-based line of this record in the records file, for reporting.
     */
    public function __construct(
        public string $file,
        public int $line,
        public string $label,
        public string $comment,
        public ?string $neighbor,
        public int $recordLine,
    ) {}

    /**
     * Returns the identity of the record: every field that selects an occurrence, so that duplicates are exact.
     */
    public function key(): string
    {
        return implode("\t", [$this->file, (string) $this->line, $this->label, $this->comment, $this->neighbor ?? "\0"]);
    }
}
