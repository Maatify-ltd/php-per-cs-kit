<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

use Maatify\PerCsKit\CaseFlow\TokenList;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Token\ParsedSource;

/**
 * Verifies the layout of a multi-line short array literal (PER-CS 3.1 section 11).
 *
 * Section 11: "Array declarations MAY be split across multiple lines, where each subsequent line is indented once. When doing
 * so, the first value in the array MUST be on the next line, and there MUST be only one value per line. ... the opening
 * bracket MUST NOT be placed on its own line. The closing bracket MUST be placed on the next line after the last value."
 * Each rule applies only to an array that is split across lines (its closing bracket starts on a later line than its opening
 * bracket); an array on one line has none of them. One code per obligation:
 *
 * - `ARRAY_OPENER_OWN_LINE`: the opening bracket begins its line and the token before it binds the array as its operand
 *   (an assignment or comparison, `=>`, `return`, `echo`, `print`, `yield`, a cast, a unary or binary operator, `...`):
 *   the bracket was moved off the line of what it belongs to. A bracket that begins its line after `,`, `(`, `[`, `;` or `{`
 *   is the first token of an argument, element or statement and is not examined. `yield from` is owned by
 *   {@see YieldFromChecker}.
 * - `ARRAY_FIRST_VALUE_SAME_LINE`: the first value starts on the line of the opening bracket.
 * - `ARRAY_MULTIPLE_VALUES_ON_LINE`: a value starts on the line where the previous value ends.
 * - `ARRAY_CLOSER_NOT_ON_NEXT_LINE`: the closing bracket is on the line where the last value (or its trailing comma) ends.
 *
 * What is an array literal: a `[` whose previous meaningful token does not end an operand (a variable, name, string including
 * the closing quote of an interpolated string, `]`, or a `)` or `}` that closes an operand before `[` is an index access, never
 * examined). A destructuring pattern (the target of an assignment, the pattern after
 * `as` in a `foreach`, and every pattern nested in one) is not an array declaration and is not examined, whatever its layout.
 * Not examined and not claimed: the long `array(` form (the formatter owns it) and indentation inside an array.
 *
 * What a `[` after `)` or `}` is depends on what owns that group (the same owner decisions as the pipe check): after the header
 * of a control structure or the block of a statement the bracket begins a statement and its array is examined; after a call,
 * a parenthesized expression, a closure, a `match` or a member name it is an index access and is not examined; a brace whose
 * owner the structure does not establish gives Unresolved `ARRAY_UNSUPPORTED` for a multi-line group, never a violation and
 * never an accept.
 */
final class ArrayLayoutChecker
{
    /** Token kinds after which a `[` is an operand: assignment operators, `=>`, keywords that take an operand, casts, `...`. */
    private const array OPERAND_TOKENS = [
        T_PLUS_EQUAL,
        T_MINUS_EQUAL,
        T_MUL_EQUAL,
        T_DIV_EQUAL,
        T_CONCAT_EQUAL,
        T_MOD_EQUAL,
        T_AND_EQUAL,
        T_OR_EQUAL,
        T_XOR_EQUAL,
        T_SL_EQUAL,
        T_SR_EQUAL,
        T_POW_EQUAL,
        T_COALESCE_EQUAL,
        T_DOUBLE_ARROW,
        T_RETURN,
        T_ECHO,
        T_PRINT,
        T_YIELD,
        T_ARRAY_CAST,
        T_BOOL_CAST,
        T_DOUBLE_CAST,
        T_INT_CAST,
        T_OBJECT_CAST,
        T_STRING_CAST,
        T_ELLIPSIS,
        T_COALESCE,
        T_BOOLEAN_AND,
        T_BOOLEAN_OR,
        T_LOGICAL_AND,
        T_LOGICAL_OR,
        T_LOGICAL_XOR,
        T_IS_EQUAL,
        T_IS_NOT_EQUAL,
        T_IS_IDENTICAL,
        T_IS_NOT_IDENTICAL,
        T_SPACESHIP,
        T_IS_SMALLER_OR_EQUAL,
        T_IS_GREATER_OR_EQUAL,
        T_SL,
        T_SR,
        T_POW,
    ];

    /**
     * Single characters after which a `[` is an operand: `=`, unary and binary operators and the `?` of a ternary. The string
     * holds a `:` as well, and `bindsOperand` excludes it explicitly: it is also the colon of a label, a `case` and a return
     * type, and the preset reports the ternary colon.
     */
    private const string OPERAND_CHARS = '=!@~-+.*/%|^<>&?:';

    /**
     * Verifies every array literal of one parsed source.
     *
     * @return list<Diagnostic>
     */
    public static function check(ParsedSource $source): array
    {
        $tokens = new TokenList($source->tokens);
        $diagnostics = [];
        for ($index = 0; $index < $tokens->count(); $index++) {
            $open = $tokens->at($index);
            if (!TokenList::isChar($open, '[') || $open === null) {
                continue;
            }
            $before = $tokens->lastCode(0, $index);
            $previous = $before === null ? null : $tokens->at($before);
            $close = $tokens->closer($index);
            $closer = $close === null ? null : $tokens->at($close);
            if ($close === null || $closer === null || $closer->line <= $open->line) {
                continue;
            }
            $operand = $before === null ? false : ($previous === null ? false : self::endsOperand($tokens, $before, $previous));
            if ($operand === null) {
                $diagnostics[] = new Diagnostic(Outcome::Unresolved, 'ARRAY_UNSUPPORTED', $source->path, $open->line, 'The brace before this multi-line bracket group is not established as a block or as an operand, so it is not decided whether the group is an array declaration or an index access.');

                continue;
            }
            if ($operand || self::isDestructuring($tokens, $index, $close, $previous)) {
                continue;
            }
            foreach (self::layout($source, $tokens, $index, $open, $close, $closer, $previous) as $diagnostic) {
                $diagnostics[] = $diagnostic;
            }
        }

        return $diagnostics;
    }

    /**
     * Verifies one multi-line array literal.
     *
     * @return list<Diagnostic>
     */
    private static function layout(ParsedSource $source, TokenList $tokens, int $index, \PhpToken $open, int $close, \PhpToken $closer, ?\PhpToken $previous): array
    {
        $diagnostics = [];
        $space = $tokens->at($index - 1);
        if ($previous !== null && self::bindsOperand($previous)
            && $space !== null && $space->is(T_WHITESPACE) && str_contains($space->text, "\n")) {
            $diagnostics[] = self::diagnostic($source, $open->line, 'ARRAY_OPENER_OWN_LINE', 'The opening bracket of a multi-line array must not be placed on its own line (PER-CS 3.1 section 11).');
        }
        $elements = self::elements($tokens, $index, $close);
        if ($elements === null) {
            return [...$diagnostics, new Diagnostic(Outcome::Unresolved, 'ARRAY_UNSUPPORTED', $source->path, $open->line, 'The nesting inside this array literal cannot be established.')];
        }
        if ($elements === []) {
            return $diagnostics;
        }
        $first = $tokens->at($elements[0][0]);
        if ($first !== null && $first->line === $open->line) {
            $diagnostics[] = self::diagnostic($source, $first->line, 'ARRAY_FIRST_VALUE_SAME_LINE', 'The first value of a multi-line array must be on the line after the opening bracket (PER-CS 3.1 section 11).');
        }
        for ($position = 1; $position < count($elements); $position++) {
            $start = $tokens->at($elements[$position][0]);
            $end = self::endLine($tokens->at($elements[$position - 1][2]));
            if ($start !== null && $start->line <= $end) {
                $diagnostics[] = self::diagnostic($source, $start->line, 'ARRAY_MULTIPLE_VALUES_ON_LINE', 'A multi-line array must have only one value per line (PER-CS 3.1 section 11).');
            }
        }
        $lastEnd = self::endLine($tokens->at($elements[count($elements) - 1][2]));
        if ($closer->line <= $lastEnd) {
            $diagnostics[] = self::diagnostic($source, $closer->line, 'ARRAY_CLOSER_NOT_ON_NEXT_LINE', 'The closing bracket of a multi-line array must be on the line after the last value (PER-CS 3.1 section 11).');
        }

        return $diagnostics;
    }

    /**
     * Returns the elements of the array opened at an index: for each the index of its first meaningful token, of its last
     * one before the separating comma, and of the token that ends it (its comma when it has one). Null when the nesting does
     * not close.
     *
     * @return list<array{int, int, int}>|null
     */
    private static function elements(TokenList $tokens, int $open, int $close): ?array
    {
        $elements = [];
        $first = null;
        $last = null;
        for ($index = $open + 1; $index < $close; $index++) {
            if ($tokens->isTrivia($index)) {
                continue;
            }
            if (TokenList::isChar($tokens->at($index), ',')) {
                if ($first !== null && $last !== null) {
                    $elements[] = [$first, $last, $index];
                }
                $first = null;
                $last = null;

                continue;
            }
            $first ??= $index;
            $last = $index;
            if ($tokens->opensGroup($index)) {
                $end = $tokens->closer($index);
                if ($end === null) {
                    return null;
                }
                $last = $end;
                $index = $end;
            }
        }
        if ($first !== null && $last !== null) {
            $elements[] = [$first, $last, $last];
        }

        return $elements;
    }

    /**
     * Tells whether the bracket group opened at an index is a destructuring pattern (the target of an assignment or of `as`),
     * which is not an array declaration: the pattern before `=`, the pattern after `as` in a `foreach`, and every pattern
     * nested in one (an element after `,`, `[` or `=>`).
     */
    private static function isDestructuring(TokenList $tokens, int $open, int $close, ?\PhpToken $previous): bool
    {
        if ($previous !== null && $previous->is(T_AS)) {
            return true;
        }
        $after = $tokens->firstCode($close + 1, $tokens->count());
        if ($after !== null && TokenList::isChar($tokens->at($after), '=')) {
            return true;
        }
        if ($previous === null || !($previous->is(T_DOUBLE_ARROW) || TokenList::isChar($previous, ',') || TokenList::isChar($previous, '['))) {
            return false;
        }
        $parent = $tokens->enclosing($open);
        if ($parent === null) {
            return false;
        }
        if (TokenList::isChar($tokens->at($parent), '[')) {
            $parentClose = $tokens->closer($parent);
            $before = $tokens->lastCode(0, $parent);

            return $parentClose !== null && self::isDestructuring($tokens, $parent, $parentClose, $before === null ? null : $tokens->at($before));
        }
        if (TokenList::isChar($tokens->at($parent), '(')) {
            // The value part of `foreach ($xs as $key => [...])`: the header holds `as` before this bracket at its own level.
            $owner = $tokens->lastCode(0, $parent);
            if ($owner === null || $tokens->at($owner)?->is(T_FOREACH) !== true) {
                return false;
            }
            for ($index = $parent + 1; $index < $open; $index++) {
                if ($tokens->at($index)?->is(T_AS) === true) {
                    return true;
                }
                if ($tokens->opensGroup($index)) {
                    $index = $tokens->closer($index) ?? $open;
                }
            }
        }

        return false;
    }

    private static function endLine(?\PhpToken $token): int
    {
        return $token === null ? 0 : $token->line + substr_count($token->text, "\n");
    }

    /**
     * Tells whether the token at an index ends an operand, so that a `[` after it is an index access (true), begins something
     * new (false), or null when the structure does not establish the owner of a closing brace.
     *
     * A closing parenthesis or brace is classified by what owns the group, never by the bracket that follows: after the header
     * of `if`, `while`, `for`, `foreach`, `switch` or `declare`, or after the block of a statement, a bracket begins a new
     * statement (an array literal); after a call, a parenthesized expression, a closure, a `match` or a member name it is an
     * index access. The closing quote of an interpolated string ends an operand.
     */
    private static function endsOperand(TokenList $tokens, int $index, \PhpToken $token): ?bool
    {
        if (TokenList::isChar($token, ')') || TokenList::isChar($token, '}')) {
            $ends = PipeExpressionStart::groupEndsStatement($tokens, $index);

            return $ends === null ? null : !$ends;
        }

        return $token->is([
            T_VARIABLE,
            T_STRING,
            T_NAME_QUALIFIED,
            T_NAME_FULLY_QUALIFIED,
            T_NAME_RELATIVE,
            T_CONSTANT_ENCAPSED_STRING,
            T_LNUMBER,
            T_DNUMBER,
            T_STATIC,
            T_NS_SEPARATOR,
            T_END_HEREDOC,
        ]) || TokenList::isChar($token, ']') || TokenList::isChar($token, '"');
    }

    /**
     * Tells whether the token before an opening bracket binds the array as its operand.
     */
    private static function bindsOperand(\PhpToken $token): bool
    {
        if ($token->is(self::OPERAND_TOKENS) || $token->is([T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG])) {
            return true;
        }
        if (defined('T_PIPE') && $token->id === constant('T_PIPE')) {
            return true;
        }

        return $token->id >= 0 && $token->id < 256 && str_contains(self::OPERAND_CHARS, chr($token->id)) && !TokenList::isChar($token, ':');
    }

    private static function diagnostic(ParsedSource $source, int $line, string $code, string $message): Diagnostic
    {
        return new Diagnostic(Outcome::Violation, $code, $source->path, $line, $message);
    }
}
