<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

/**
 * The result of {@see PipeStatementScanner}: for every pipe operator, the statement start that its continuation indent
 * is measured from, or null when the standard does not determine one.
 */
final readonly class PipeStatements
{
    /**
     * @param array<int, int|null> $starts Token index of a pipe operator => token index of the first token of its
     *                                     statement, or null when that start is not determined.
     * @param bool $balanced False when the groups of the stream did not nest, so no start can be trusted.
     */
    public function __construct(public array $starts, public bool $balanced) {}
}
