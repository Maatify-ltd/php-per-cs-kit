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
     * @param list<SourceFile> $files Captured PHP files in bytewise path order.
     * @param list<Diagnostic> $diagnostics Refusals; any entry means the inventory is not complete.
     */
    public function __construct(public array $files, public array $diagnostics) {}

    /**
     * Tells whether every entry under the root was captured or deliberately out of scope, with no refusal.
     */
    public function isComplete(): bool
    {
        return $this->diagnostics === [];
    }
}
