<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

use Maatify\PerCsKit\CaseFlow\TokenList;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Token\ParsedSource;

/**
 * Verifies the placement of the attributes of an anonymous class (PER-CS 3.1 sections 8 and 12.2).
 *
 * Section 8: "If an anonymous class has attributes, they MUST be placed starting on the next line after the new keyword,
 * indented once, and otherwise follow the same rules as other attributes specified in section 12. The remaining anonymous
 * class declaration after the final attribute MUST start on a new line and keep the same indentation as the attributes."
 * Section 12.2: "If two separate attribute blocks are used in a multi-line context, they MUST be on separate lines with no
 * blank lines between them." and no blank line between the attributes and the structure.
 *
 * For every `new` whose next meaningful token starts an attribute block, one code per obligation:
 *
 * - `ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE`: the first block starts on the line of `new`.
 * - `ANONYMOUS_CLASS_ATTRIBUTE_NOT_NEXT_LINE`: the first block starts more than one line after `new`.
 * - `ANONYMOUS_CLASS_ATTRIBUTE_INDENT`: a block that begins its line is not indented exactly four spaces beyond the line
 *   of `new` (tabs and other widths are violations).
 * - `ANONYMOUS_CLASS_ATTRIBUTE_SHARED_LINE`: a block starts on the line where the previous block ends.
 * - `ANONYMOUS_CLASS_ATTRIBUTE_BLANK_LINE`: a blank line lies between two blocks, or between the last block and the class
 *   declaration.
 * - `ANONYMOUS_CLASS_DECLARATION_SAME_LINE`: the declaration (`class` or `readonly class`) starts on the line where the last
 *   block ends.
 * - `ANONYMOUS_CLASS_DECLARATION_INDENT`: the declaration begins its line with an indentation other than that of the line
 *   of the last attribute block (decided only when that block itself begins its line).
 *
 * Unresolved: `ANONYMOUS_CLASS_ATTRIBUTE_UNSUPPORTED` for an unclosed block or blocks not followed by a class declaration,
 * and `ANONYMOUS_CLASS_ATTRIBUTE_INDENT_UNDECIDED` when the line of `new` begins inside a multi-line comment or string (its
 * indentation is not layout, so the indent obligations are not decided; the line obligations still are).
 *
 * Not proven: the layout inside an attribute block and its arguments, compound attributes (section 12.3), and the rules of
 * an anonymous class that has no attributes (arguments, `extends`, `implements` and brace placement are the formatter's).
 * An attribute that precedes a closure or arrow function in the arguments of `new class(...)` is not an attribute of the
 * class and is not examined.
 */
final class AnonymousClassAttributeChecker
{
    private const string INDENT_UNIT = '    ';

    /**
     * Verifies every anonymous class attribute of one parsed source.
     *
     * @return list<Diagnostic>
     */
    public static function check(ParsedSource $source): array
    {
        $tokens = new TokenList($source->tokens);
        $lines = SourceLines::of($source);
        $diagnostics = [];
        for ($index = 0; $index < $tokens->count(); $index++) {
            $new = $tokens->at($index);
            if ($new === null || !$new->is(T_NEW)) {
                continue;
            }
            $cursor = $tokens->firstCode($index + 1, $tokens->count());
            if ($cursor === null || $tokens->at($cursor)?->is(T_ATTRIBUTE) !== true) {
                continue;
            }
            foreach (self::groups($source, $tokens, $lines, $new, $cursor) as $diagnostic) {
                $diagnostics[] = $diagnostic;
            }
        }

        return $diagnostics;
    }

    /**
     * Verifies the attribute blocks and the declaration that follow one `new`.
     *
     * @param int $cursor Index of the first attribute block.
     *
     * @return list<Diagnostic>
     */
    private static function groups(ParsedSource $source, TokenList $tokens, SourceLines $lines, \PhpToken $new, int $cursor): array
    {
        $diagnostics = [];
        $base = $lines->indent($new->line);
        if ($base === null) {
            $diagnostics[] = self::diagnostic(Outcome::Unresolved, 'ANONYMOUS_CLASS_ATTRIBUTE_INDENT_UNDECIDED', $source, $new->line, 'The line of `new` begins inside a multi-line comment or string, so the attribute indentation is not decided.');
        }
        $first = $tokens->at($cursor);
        if ($first !== null && $first->line === $new->line) {
            $diagnostics[] = self::diagnostic(Outcome::Violation, 'ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE', $source, $first->line, 'An attribute of an anonymous class must start on the line after `new` (PER-CS 3.1 section 8).');
        } elseif ($first !== null && $first->line > $new->line + 1) {
            $diagnostics[] = self::diagnostic(Outcome::Violation, 'ANONYMOUS_CLASS_ATTRIBUTE_NOT_NEXT_LINE', $source, $first->line, 'An attribute of an anonymous class must start on the line immediately after `new` (PER-CS 3.1 section 8).');
        }

        $previousClose = null;
        $lastGroup = null;
        $lastBegins = false;
        $group = $first;
        while ($group !== null && $group->is(T_ATTRIBUTE)) {
            if ($previousClose !== null) {
                $diagnostics = [...$diagnostics, ...self::between($source, $tokens, $previousClose, $cursor, $group)];
            }
            $anchor = $previousClose === null ? $new : $tokens->at($previousClose);
            $ownLine = $anchor !== null && $group->line > $anchor->line;
            if ($base !== null && $ownLine) {
                $indent = $lines->indent($group->line);
                if ($indent === null) {
                    $diagnostics[] = self::diagnostic(Outcome::Unresolved, 'ANONYMOUS_CLASS_ATTRIBUTE_INDENT_UNDECIDED', $source, $group->line, 'The line of an attribute block begins inside a multi-line comment or string, so its indentation is not decided.');
                } elseif ($indent !== $base . self::INDENT_UNIT) {
                    $diagnostics[] = self::diagnostic(Outcome::Violation, 'ANONYMOUS_CLASS_ATTRIBUTE_INDENT', $source, $group->line, 'An attribute of an anonymous class must be indented once relative to the line of `new` (PER-CS 3.1 section 8); a comment before it on the same line does not change the indentation of the line.');
                }
            }
            $close = $tokens->closer($cursor);
            if ($close === null) {
                return [...$diagnostics, self::diagnostic(Outcome::Unresolved, 'ANONYMOUS_CLASS_ATTRIBUTE_UNSUPPORTED', $source, $group->line, 'An attribute block of an anonymous class is not closed.')];
            }
            $lastGroup = $group;
            $lastBegins = $ownLine;
            $previousClose = $close;
            $cursor = $tokens->firstCode($close + 1, $tokens->count()) ?? $tokens->count();
            $group = $tokens->at($cursor);
        }
        if ($group !== null && $group->is(T_READONLY)) {
            $declaration = $cursor;
            $cursor = $tokens->firstCode($cursor + 1, $tokens->count()) ?? $tokens->count();
            $after = $tokens->at($cursor);
        } else {
            $declaration = $cursor;
            $after = $group;
        }
        $declarationToken = $tokens->at($declaration);
        if ($after === null || !$after->is(T_CLASS) || $declarationToken === null || $previousClose === null) {
            return [...$diagnostics, self::diagnostic(Outcome::Unresolved, 'ANONYMOUS_CLASS_ATTRIBUTE_UNSUPPORTED', $source, $new->line, 'Attributes after `new` are not followed by an anonymous class declaration.')];
        }

        return [...$diagnostics, ...self::declaration($source, $tokens, $lines, $previousClose, $declaration, $declarationToken, $lastBegins ? $lastGroup : null)];
    }

    /**
     * Verifies the separation of one attribute block from the previous one.
     *
     * @param int $previousClose Index of the token that closes the previous block.
     * @param int $cursor Index of this block.
     *
     * @return list<Diagnostic>
     */
    private static function between(ParsedSource $source, TokenList $tokens, int $previousClose, int $cursor, \PhpToken $group): array
    {
        $diagnostics = [];
        $closer = $tokens->at($previousClose);
        if ($closer !== null && $group->line <= $closer->line) {
            $diagnostics[] = self::diagnostic(Outcome::Violation, 'ANONYMOUS_CLASS_ATTRIBUTE_SHARED_LINE', $source, $group->line, 'Two attribute blocks of an anonymous class must be on separate lines (PER-CS 3.1 section 12.2).');
        }
        if (self::hasBlankLine($tokens, $previousClose + 1, $cursor)) {
            $diagnostics[] = self::diagnostic(Outcome::Violation, 'ANONYMOUS_CLASS_ATTRIBUTE_BLANK_LINE', $source, $group->line, 'There must be no blank line between two attribute blocks (PER-CS 3.1 section 12.2).');
        }

        return $diagnostics;
    }

    /**
     * Verifies the declaration that follows the final attribute block.
     *
     * @return list<Diagnostic>
     */
    private static function declaration(ParsedSource $source, TokenList $tokens, SourceLines $lines, int $lastClose, int $declaration, \PhpToken $token, ?\PhpToken $lastGroup): array
    {
        $diagnostics = [];
        $closer = $tokens->at($lastClose);
        if ($closer !== null && $token->line <= $closer->line) {
            $diagnostics[] = self::diagnostic(Outcome::Violation, 'ANONYMOUS_CLASS_DECLARATION_SAME_LINE', $source, $token->line, 'The anonymous class declaration after its attributes must start on a new line (PER-CS 3.1 section 8).');
        }
        if (self::hasBlankLine($tokens, $lastClose + 1, $declaration)) {
            $diagnostics[] = self::diagnostic(Outcome::Violation, 'ANONYMOUS_CLASS_ATTRIBUTE_BLANK_LINE', $source, $token->line, 'There must be no blank line between the attributes and the anonymous class declaration (PER-CS 3.1 section 12.2).');
        }
        $expected = $lastGroup === null ? null : $lines->indent($lastGroup->line);
        if ($expected !== null) {
            $actual = $lines->indent($token->line);
            if ($actual === null) {
                // The line begins inside a multi-line comment or string: its indentation is not layout, so it is neither the
                // expected one nor a proven different one.
                $diagnostics[] = self::diagnostic(Outcome::Unresolved, 'ANONYMOUS_CLASS_DECLARATION_INDENT_UNDECIDED', $source, $token->line, 'The line of the anonymous class declaration begins inside a multi-line comment or string, so its indentation is not decided.');
            } elseif ($actual !== $expected) {
                $diagnostics[] = self::diagnostic(Outcome::Violation, 'ANONYMOUS_CLASS_DECLARATION_INDENT', $source, $token->line, 'The anonymous class declaration must keep the indentation of its attributes (PER-CS 3.1 section 8).');
            }
        }

        return $diagnostics;
    }

    /**
     * Tells whether a whitespace token in a half-open index range holds a blank line (two line breaks).
     */
    private static function hasBlankLine(TokenList $tokens, int $from, int $to): bool
    {
        for ($index = $from; $index < $to; $index++) {
            $token = $tokens->at($index);
            if ($token !== null && $token->is(T_WHITESPACE) && substr_count($token->text, "\n") >= 2) {
                return true;
            }
        }

        return false;
    }

    private static function diagnostic(Outcome $outcome, string $code, ParsedSource $source, int $line, string $message): Diagnostic
    {
        return new Diagnostic($outcome, $code, $source->path, $line, $message);
    }
}
