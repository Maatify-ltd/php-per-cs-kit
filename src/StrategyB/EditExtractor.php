<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

/**
 * Lists the whitespace gaps that differ between a source and its rewrite.
 *
 * The caller has already proved that the non-whitespace tokens are identical (kind and exact bytes), so both streams
 * have the same significant tokens and the same gap positions. Every gap that differs is returned: there is no hunk or
 * block shortcut, so the list is the complete account of the change.
 */
final class EditExtractor
{
    /**
     * @return list<GapEdit>|null The changed gaps in source order, or null when the two streams do not have the same
     *                           number of gaps (which means the token proof did not hold).
     */
    public static function extract(SourceStructure $before, SourceStructure $after): ?array
    {
        if ($before->count() !== $after->count()) {
            return null;
        }
        $edits = [];
        for ($index = -1; $index < $before->count(); $index++) {
            $old = $before->gap($index);
            $new = $after->gap($index);
            if ($old === null || $new === null) {
                return null;
            }
            if ($old !== $new) {
                $line = $before->token($index + 1)->line ?? ($before->token($index)->line ?? 1);
                $edits[] = new GapEdit($index, $old, $new, $line);
            }
        }

        return $edits;
    }
}
