<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

/**
 * `class_definition`: a multi-line attribute group on an anonymous class joined onto one line.
 *
 * The edit is one gap inside an attribute group whose chain follows `new` and precedes `class` (other attribute groups
 * and `readonly` may sit between). The original gap holds a line break; the rewritten gap holds none and is empty or a
 * single space. The surrounding tokens are already proved identical by the token comparison, so the join cannot have
 * touched a string, a comment or any code.
 */
final class AnonymousClassAttributeJoin implements EditPattern
{
    public function name(): string
    {
        return 'anonymous-class attribute join';
    }

    public function matches(SourceStructure $original, GapEdit $edit): bool
    {
        if (!str_contains($edit->before, "\n") || ($edit->after !== '' && $edit->after !== ' ')) {
            return false;
        }
        foreach ($original->groupsAroundGap($edit->index) as $group) {
            if ($original->isKind($group, T_ATTRIBUTE) && $this->isAnonymousClassChain($original, $group)) {
                return true;
            }
        }

        return false;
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
