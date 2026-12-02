<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

use Maatify\PerCsKit\Report\Diagnostic;

/**
 * What one tool run produced: the bytes of every file after the run, or the reason the run cannot be trusted.
 *
 * A run is trusted only when the tool ran to a clean exit over exactly the files it was given and left exactly those
 * files as regular files. Every other state is a failure, never an empty result.
 */
final readonly class FixerRunResult
{
    /**
     * @param array<string, string> $files Relative path to file bytes after the run (empty on failure).
     */
    private function __construct(public array $files, public ?Diagnostic $failure) {}

    /**
     * Returns a trusted result.
     *
     * @param array<string, string> $files Relative path to file bytes after the run.
     */
    public static function completed(array $files): self
    {
        return new self($files, null);
    }

    /**
     * Returns a result that must not be used.
     */
    public static function failed(Diagnostic $failure): self
    {
        return new self([], $failure);
    }
}
