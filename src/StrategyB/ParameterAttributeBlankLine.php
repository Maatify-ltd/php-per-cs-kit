<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

/**
 * `method_argument_space`: exactly one blank line deleted between a line ending in `,` and a line starting an attribute,
 * inside the parameter list of a function, method, closure or arrow function.
 *
 * The edit is the gap between a `,` and a `#[`. The enclosing parentheses are the parameter list of `function name(`,
 * `function (`, `function &name(`, `function &(`, or `fn(`; a call, an attribute's own arguments or any other list is not.
 * The rewritten gap equals the original with exactly one whitespace-only line removed and nothing else changed.
 */
final class ParameterAttributeBlankLine implements EditPattern
{
    public function name(): string
    {
        return 'parameter-attribute blank line';
    }

    public function claim(SourceStructure $original, SourceStructure $rewritten, array $edits): array
    {
        $claimed = [];
        foreach ($edits as $position => $edit) {
            if ($this->isExactDeletion($original, $edit)) {
                $claimed[] = $position;
            }
        }

        return $claimed;
    }

    /**
     * Tells whether one changed gap is exactly the permitted deletion in its parameter-list context.
     */
    private function isExactDeletion(SourceStructure $original, GapEdit $edit): bool
    {
        if (!$original->isChar($edit->index, ',') || !$original->isKind($edit->index + 1, T_ATTRIBUTE)) {
            return false;
        }
        $parameterList = $original->parentOf($edit->index);
        if ($parameterList === null || !$this->isParameterList($original, $parameterList)) {
            return false;
        }

        return $this->removesExactlyOneBlankLine($edit->before, $edit->after);
    }

    /**
     * Tells whether the group opened at an index is the parenthesised parameter list of a function declaration.
     */
    private function isParameterList(SourceStructure $structure, int $open): bool
    {
        if (!$structure->isChar($open, '(')) {
            return false;
        }
        $previous = $open - 1;
        if ($structure->isKind($previous, T_FN) || $structure->isKind($previous, T_FUNCTION)) {
            return true;
        }
        if ($this->isAmpersand($structure, $previous)) {
            return $structure->isKind($previous - 1, [T_FN, T_FUNCTION]);
        }
        $name = $structure->token($previous);
        if ($name === null || preg_match('/\A[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*\z/', $name->text) !== 1) {
            return false;
        }
        if ($structure->isKind($previous - 1, T_FUNCTION)) {
            return true;
        }

        return $this->isAmpersand($structure, $previous - 1) && $structure->isKind($previous - 2, T_FUNCTION);
    }

    /**
     * Tells whether the token at an index is the by-reference marker.
     */
    private function isAmpersand(SourceStructure $structure, int $index): bool
    {
        return $structure->isChar($index, '&')
            || $structure->isKind($index, [T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG]);
    }

    /**
     * Tells whether the rewritten gap is the original gap with exactly one whitespace-only line removed.
     */
    private function removesExactlyOneBlankLine(string $before, string $after): bool
    {
        $old = explode("\n", $before);
        $new = explode("\n", $after);
        if (count($old) < 3 || count($old) !== count($new) + 1) {
            return false;
        }
        for ($line = 1; $line < count($old) - 1; $line++) {
            if (trim($old[$line], " \t\r") !== '') {
                continue;
            }
            $without = $old;
            unset($without[$line]);
            if (array_values($without) === $new) {
                return true;
            }
        }

        return false;
    }
}
