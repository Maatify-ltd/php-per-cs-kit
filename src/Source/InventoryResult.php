<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Source;

use Maatify\PerCsKit\Report\Diagnostic;

/**
 * Outcome of a source traversal: the files captured and the findings that refused part of the input.
 *
 * Callers must treat a non-empty diagnostic list as a failed traversal, never as a smaller source set.
 */
final readonly class InventoryResult
{
    /**
     * @param list<SourceFile> $files Captured PHP files in bytewise order of their complete relative path.
     * @param list<string> $ignored Relative paths of regular files that are not selected as PHP source and were not examined.
     * @param list<Diagnostic> $diagnostics Refusals and the empty-inventory finding; any entry means the inventory is not complete.
     * @param list<string> $unselectedPhp Those of the ignored paths whose first bytes positively identify PHP source (a PHP `#!` line or an opening tag): maintained PHP that was not examined, never ordinary data.
     */
    public function __construct(public array $files, public array $ignored, public array $diagnostics, public array $unselectedPhp = []) {}

    /**
     * Tells whether the inventory holds at least one PHP file and no refusal. Ignored non-PHP files do not affect it.
     */
    public function isComplete(): bool
    {
        return $this->diagnostics === [];
    }
}
