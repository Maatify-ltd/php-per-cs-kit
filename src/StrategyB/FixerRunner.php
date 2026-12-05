<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

use Maatify\PerCsKit\Source\SourceFile;

/**
 * Runs the base tool for one lane on a disposable copy of captured source bytes.
 *
 * An implementation never receives or touches the original tree: it receives bytes. It must return a failure, not a
 * partial result, for any tool, coverage or tree problem.
 */
interface FixerRunner
{
    /**
     * @param list<SourceFile> $files The captured sources, unchanged.
     */
    public function run(FixerLane $lane, array $files): FixerRunResult;
}
