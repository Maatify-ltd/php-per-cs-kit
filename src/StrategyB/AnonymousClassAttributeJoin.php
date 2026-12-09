<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

/**
 * `class_definition`: one multi-line attribute group on an anonymous class joined onto a single line (DEC-009 part 2, carried forward from DEC-008).
 *
 * The permitted edit is the whole join of one attribute group whose chain follows `new` and precedes `class` (other groups
 * and `readonly` may sit between), proven on the original and the rewrite together:
 *
 * - every changed gap lies inside that group, had a line break and is now empty or one space;
 * - no gap of the group, at any depth, holds a line break in the rewrite, so the group really is one line (a partial join,
 *   or a change of only a nested list inside a group that stays multi-line, is not the join);
 * - gaps without a line break did not change.
 *
 * The surrounding tokens are already proved identical by the token comparison, so the join cannot have touched a string, a
 * comment or any code. A group that does not meet every condition claims none of its edits.
 */
final class AnonymousClassAttributeJoin implements EditPattern
{
    public function name(): string
    {
        return 'anonymous-class attribute join';
    }

    public function claim(SourceStructure $original, SourceStructure $rewritten, array $edits): array
    {
        $byGroup = [];
        foreach ($edits as $position => $edit) {
            $group = $this->chainGroup($original, $edit);
            if ($group !== null) {
                $byGroup[$group][] = $position;
            }
        }
        $claimed = [];
        foreach ($byGroup as $group => $positions) {
            if ($this->isWholeJoin($rewritten, $group, $edits, $positions)) {
                array_push($claimed, ...$positions);
            }
        }
        sort($claimed);

        return $claimed;
    }

    /**
     * Returns the outermost attribute group around an edit that sits between `new` and `class`, or null.
     */
    private function chainGroup(SourceStructure $original, GapEdit $edit): ?int
    {
        $found = null;
        foreach ($original->groupsAroundGap($edit->index) as $group) {
            if ($original->isKind($group, T_ATTRIBUTE) && $this->isAnonymousClassChain($original, $group)) {
                $found = $group;
            }
        }

        return $found;
    }

    /**
     * Tells whether the edits of one group are exactly its whole join: no line break remains anywhere in the rewritten
     * span of the group, in a gap or inside a token (a multi-line string, heredoc or comment), because the group is then
     * still not on one physical line.
     *
     * @param list<GapEdit> $edits
     * @param list<int> $positions The edits that lie inside the group.
     */
    private function isWholeJoin(SourceStructure $rewritten, int $group, array $edits, array $positions): bool
    {
        $close = $rewritten->closerOf($group);
        if ($close === null) {
            return false;
        }
        foreach ($positions as $position) {
            $edit = $edits[$position];
            if (!str_contains($edit->before, "\n") || ($edit->after !== '' && $edit->after !== ' ')) {
                return false;
            }
        }
        for ($index = $group; $index <= $close; $index++) {
            if (str_contains($rewritten->token($index)->text ?? "\n", "\n")) {
                return false;
            }
            if ($index < $close && str_contains($rewritten->gap($index) ?? "\n", "\n")) {
                return false;
            }
        }

        return true;
    }

    /**
     * Tells whether the attribute group opened at an index sits between `new` and `class`.
     */
    private function isAnonymousClassChain(SourceStructure $structure, int $open): bool
    {
        $close = $structure->closerOf($open);
        if ($close === null) {
            return false;
        }
        $before = $open - 1;
        while ($structure->isChar($before, ']')) {
            $earlier = $structure->openerOf($before);
            if ($earlier === null || !$structure->isKind($earlier, T_ATTRIBUTE)) {
                return false;
            }
            $before = $earlier - 1;
        }
        $after = $close + 1;
        while (true) {
            if ($structure->isKind($after, T_ATTRIBUTE)) {
                $next = $structure->closerOf($after);
                if ($next === null) {
                    return false;
                }
                $after = $next + 1;
                continue;
            }
            if ($structure->isKind($after, T_READONLY)) {
                $after++;
                continue;
            }
            break;
        }

        return $structure->isKind($before, T_NEW) && $structure->isKind($after, T_CLASS);
    }
}
