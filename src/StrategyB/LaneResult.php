<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\DiagnosticList;
use Maatify\PerCsKit\Report\Outcome;

/**
 * The result of one lane: its diagnostics and the account of what the tool changed.
 */
final readonly class LaneResult
{
    /**
     * @param list<Diagnostic> $diagnostics Every violation, error and unresolved finding.
     * @param int $examined Number of source files given to the tool.
     * @param int $changedFiles Number of files the tool rewrote.
     * @param int $acceptedEdits Number of changed gaps attributed to a permitted pattern.
     * @param bool $completed Whether the lane ran to the end over every given file and could judge each change: false for a whole-lane failure and for any file whose edits could not be judged (an Error such as an unparsable rewrite); a violation is a completed negative judgement.
     */
    public function __construct(
        public FixerLane $lane,
        public array $diagnostics,
        public int $examined,
        public int $changedFiles,
        public int $acceptedEdits,
        public bool $completed = true,
    ) {}

    /**
     * Returns the worst outcome of the lane, Accepted only when it holds no diagnostic and examined at least one file.
     */
    public function outcome(): Outcome
    {
        $worst = (new DiagnosticList($this->diagnostics))->worst();
        if ($worst !== null) {
            return $worst;
        }

        return $this->examined > 0 ? Outcome::Accepted : Outcome::Unresolved;
    }
}
