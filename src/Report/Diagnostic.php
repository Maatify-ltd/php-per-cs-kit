<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Report;

/**
 * One finding of a verification run, tied to a source path and line.
 *
 * The outcome of a diagnostic is never {@see Outcome::Accepted}: an accepted source produces no diagnostic.
 * Diagnostics are plain values so that a report can order and compare them deterministically.
 */
final readonly class Diagnostic
{
    /**
     * @param Outcome $outcome Severity of this finding: Error, Unresolved or Violation.
     * @param string $code Stable machine-readable identifier, upper-case words separated by underscores.
     * @param string $path Repository-relative path with forward slashes, or an empty string for a run-level finding.
     * @param int $line One-based line of the finding, or 0 when the finding has no single line.
     * @param string $message Human-readable explanation without secrets or absolute paths.
     *
     * @throws \InvalidArgumentException When the outcome is Accepted, the code is not upper snake case, or the line is negative.
     */
    public function __construct(
        public Outcome $outcome,
        public string $code,
        public string $path,
        public int $line,
        public string $message,
    ) {
        if ($outcome === Outcome::Accepted) {
            throw new \InvalidArgumentException('A diagnostic cannot carry the Accepted outcome.');
        }
        if (preg_match('/\A[A-Z][A-Z0-9]*(?:_[A-Z0-9]+)*\z/', $code) !== 1) {
            throw new \InvalidArgumentException('A diagnostic code must be upper snake case.');
        }
        if ($line < 0) {
            throw new \InvalidArgumentException('A diagnostic line cannot be negative.');
        }
    }

    /**
     * Compares two diagnostics for the report order: path (bytewise), line, code, then message (bytewise).
     */
    public static function compare(self $left, self $right): int
    {
        return [$left->path, $left->line, $left->code, $left->message]
            <=> [$right->path, $right->line, $right->code, $right->message];
    }
}
