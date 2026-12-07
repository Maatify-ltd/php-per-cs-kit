<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

/**
 * The `class_definition` rule moves the opening brace of a named class-like declaration to its own line, also when the
 * body is empty (`class A {}`). The unmodified preset ends with the empty body on the declaration line, because its rule
 * `single_line_empty_body` (a rule of the base-preset lane, which must make no change) joins it again: the isolated
 * lane edit is never the preset's final layout, and no single layout could pass both lanes without this pattern.
 *
 * The permitted edit is one gap: the whitespace before the `{` of a named class, interface, trait or enum whose body is
 * exactly `{` and `}` with nothing between them but whitespace (a comment is a token, so a body with a comment is not
 * empty). The original gap holds no line break; the rewrite holds one line break followed by spaces only. A declaration is named only where it is positively identified
 * (a statement or block boundary precedes it after modifiers, comments and attributes are skipped); an anonymous class, with any
 * comment, attribute or `readonly` after `new`, is never claimed; a gap elsewhere in the header, or in a non-empty body, stays unclaimed.
 * The pattern accepts the edit as superseded; that the preset keeps the empty body on the declaration line is established
 * by the base-preset lane of the same composed run, not by this pattern. Concept approved by the Owner; recorded as the PROPOSED DEC-009.
 */
final class EmptyClassBodyBrace implements EditPattern
{
    public function name(): string
    {
        return 'empty class body brace';
    }

    public function claim(SourceStructure $original, SourceStructure $rewritten, array $edits): array
    {
        $claimed = [];
        foreach ($edits as $position => $edit) {
            if ($this->isSupersededBraceEdit($original, $edit)) {
                $claimed[] = $position;
            }
        }

        return $claimed;
    }

    private function isSupersededBraceEdit(SourceStructure $original, GapEdit $edit): bool
    {
        if (str_contains($edit->before, "\n") || preg_match('/\A\n *\z/', $edit->after) !== 1) {
            return false;
        }
        $brace = $edit->index + 1;
        if (!$original->isChar($brace, '{') || $original->closerOf($brace) !== $brace + 1) {
            return false;
        }

        return $this->isNamedClassLikeHeader($original, $edit->index);
    }

    /**
     * Walks back over the header tokens of a declaration (names, `extends`, `implements`, commas, the enum's colon and
     * comments) to its keyword; any other token means this brace does not open a class-like body.
     */
    private function isNamedClassLikeHeader(SourceStructure $original, int $last): bool
    {
        $declaration = [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM];
        $header = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_NS_SEPARATOR, T_EXTENDS, T_IMPLEMENTS, T_COMMENT, T_DOC_COMMENT];
        for ($index = $last; $index >= 0; $index--) {
            if ($original->isKind($index, $declaration)) {
                return $this->isNamedDeclaration($original, $index);
            }
            if (!$original->isKind($index, $header) && !$original->isChar($index, ',') && !$original->isChar($index, ':')) {
                return false;
            }
        }

        return false;
    }

    /**
     * A declaration is named only when it is positively identified by where it stands: walking back from its keyword over the
     * modifiers (`final`, `abstract`, `readonly`), comments and attribute groups, the token before is where a statement begins
     * (the PHP opening tag, a statement end `;`, or a block boundary `{` or `}`). Anything else,
     * in particular `new` (however many comments, attributes or `readonly` stand between it and `class`), is an anonymous
     * class or not a declaration at all, and is never claimed.
     */
    private function isNamedDeclaration(SourceStructure $original, int $keyword): bool
    {
        $skipped = [T_READONLY, T_FINAL, T_ABSTRACT, T_COMMENT, T_DOC_COMMENT];
        $before = $keyword - 1;
        while ($before >= 0) {
            if ($original->isKind($before, $skipped)) {
                $before--;
                continue;
            }
            if ($original->isChar($before, ']')) {
                $opener = $original->openerOf($before);
                if ($opener === null || !$original->isKind($opener, T_ATTRIBUTE)) {
                    return false;
                }
                $before = $opener - 1;
                continue;
            }

            return $original->isKind($before, T_OPEN_TAG)
                || $original->isChar($before, ';')
                || $original->isChar($before, '{')
                || $original->isChar($before, '}');
        }

        return false;
    }
}
