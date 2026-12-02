<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

use Maatify\PerCsKit\CaseFlow\TokenList;

/**
 * Finds the first token of the expression whose chain a pipe operator belongs to.
 *
 * PER-CS 3.1 section 6.4 indents every continuation line once, relative to where the split statement or expression
 * begins. The expression of a pipe chain begins after the nearest token, walking backward at the same nesting level, that
 * begins a new reference: an opening bracket of any kind, a comma, a semicolon, `=>`, a label or named-argument colon, and the
 * keywords `return`, `echo`, `print`, `throw`, `yield`, `yield from`, `include`, `require`, `else`, `do` and `case`. Operators
 * of a flat statement (assignment, comparison, `&`, `^`, `|`, `&&`, `||`, `??`, a ternary, `and`, `or`, `xor`) are not
 * boundaries, and neither are the operators that bind tighter than the pipe (`.`, `+`, `-`, `*`, `<<`, `->`, a cast, `!`,
 * `instanceof`): precedence decides which expression owns the pipe, not the indentation reference, and PER-CS 3.1 section
 * 6.4 indents the continuation lines of a statement once relative to its start (decided by the Lead for `$ok = $first` /
 * `=== $other` / `|> trim(...)`: the continuation reference is the statement). Closed groups are skipped whole, and so
 * are earlier pipes of the same chain.
 *
 * Special cases, all decided by token kind:
 *
 * - A `}` that closes the body of a `match` or of a closure is an operand: it never ends the statement, whatever operator follows
 *   it. Any other `}` continues the expression only when the next meaningful token is a pipe, `->`, `?->`, `::`, `(` or `[`;
 *   otherwise it ends the previous statement.
 * - The `)` that closes the condition of `if`, `elseif`, `while`, `for`, `foreach`, `switch` or `declare` ends the
 *   header; the expression of a brace-less body begins after it.
 * - A `:` that directly follows the parameter or `use` list of a closure or arrow function is a return type colon and does
 *   not end an expression.
 * - A `}` that closes a string interpolation belongs to the string and is skipped with it.
 */
final class PipeExpressionStart
{
    /**
     * Returns the index of the first meaningful token of the expression that contains a pipe, or null when the nesting of
     * the stream does not allow it to be found.
     */
    public static function find(TokenList $tokens, int $pipeIndex, int $pipe): ?int
    {
        for ($index = $pipeIndex - 1; $index >= 0; $index--) {
            $token = $tokens->at($index);
            if ($token === null) {
                continue;
            }
            // The tag of a PHP region is trivia for token navigation, but it is where the first statement of the region
            // begins: it is tested before trivia is skipped, and nothing before it is ever scanned.
            if ($token->is([T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_CLOSE_TAG, T_INLINE_HTML])) {
                return $tokens->firstCode($index + 1, $pipeIndex);
            }
            if ($tokens->isTrivia($index)) {
                continue;
            }
            if (self::isCloser($token)) {
                $open = self::opener($tokens, $index);
                if ($open === null) {
                    return null;
                }
                if (self::endsExpression($tokens, $index, $open, $pipe)) {
                    return $tokens->firstCode($index + 1, $pipeIndex);
                }
                $index = $open;

                continue;
            }
            if ($tokens->opensGroup($index) || self::isBoundary($tokens, $index, $token)) {
                return $tokens->firstCode($index + 1, $pipeIndex);
            }
        }

        return null;
    }

    /**
     * Tells whether the group closed at an index ends the expression that is being looked for instead of belonging to it.
     */
    private static function endsExpression(TokenList $tokens, int $close, int $open, int $pipe): bool
    {
        $closer = $tokens->at($close);
        if ($closer === null) {
            return false;
        }
        if (TokenList::isChar($closer, ')')) {
            $before = $tokens->lastCode(0, $open);

            return $before !== null && ($tokens->at($before)?->is([T_IF, T_ELSEIF, T_WHILE, T_FOR, T_FOREACH, T_SWITCH, T_DECLARE]) ?? false);
        }
        if (!TokenList::isChar($closer, '}') || $tokens->at($open)?->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) === true) {
            return false;
        }
        if (self::isExpressionBrace($tokens, $open)) {
            return false;
        }
        $next = $tokens->firstCode($close + 1, $tokens->count());
        $following = $next === null ? null : $tokens->at($next);

        return $following === null || !($following->id === $pipe
            || $following->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])
            || TokenList::isChar($following, '(') || TokenList::isChar($following, '['));
    }

    /**
     * Tells whether the brace group opened at an index is an operand of an expression, and therefore never ends the statement
     * that contains it: the body of a `match`, or the body of a closure (`function (...) {`, with or without `use` and a return
     * type). A block of a statement (`if`, a loop, a function declaration, a class) is not.
     */
    private static function isExpressionBrace(TokenList $tokens, int $open): bool
    {
        $index = $tokens->lastCode(0, $open);
        if ($index === null) {
            return false;
        }
        $head = $tokens->at($index);
        if ($head === null) {
            return false;
        }
        if (!TokenList::isChar($head, ')')) {
            // A return type: walk back over the type to its colon.
            while ($index !== null) {
                $token = $tokens->at($index);
                if ($token === null) {
                    return false;
                }
                if (TokenList::isChar($token, ':')) {
                    return self::isReturnTypeColon($tokens, $index);
                }
                if (TokenList::isChar($token, ')')) {
                    $group = self::opener($tokens, $index);
                    $index = $group === null ? null : $tokens->lastCode(0, $group);

                    continue;
                }
                if (!$token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_NS_SEPARATOR, T_STATIC, T_ARRAY, T_CALLABLE, T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG])
                    && !TokenList::isChar($token, '?') && !TokenList::isChar($token, '|') && !TokenList::isChar($token, '(')) {
                    return false;
                }
                $index = $tokens->lastCode(0, $index);
            }

            return false;
        }
        $group = self::opener($tokens, $index);
        $before = $group === null ? null : $tokens->lastCode(0, $group);
        $owner = $before === null ? null : $tokens->at($before);
        if ($owner !== null && $owner->is(T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG)) {
            $before = $tokens->lastCode(0, (int) $before);
            $owner = $before === null ? null : $tokens->at($before);
        }

        return $owner !== null && $owner->is([T_MATCH, T_FUNCTION, T_USE]);
    }

    /**
     * Tells whether a token begins a new indentation reference for a pipe: a separator or keyword that starts a nested list
     * element, argument, arm, body or statement. Operators of a flat statement are not boundaries: a flat comparison,
     * assignment, ternary, `??`, logical or bitwise chain continues the statement, and the continuation reference is the start
     * of that statement (or of the nested element, argument, arm or body that holds it), not the line on which the right
     * operand happens to begin.
     */
    private static function isBoundary(TokenList $tokens, int $index, \PhpToken $token): bool
    {
        if (TokenList::isChar($token, ':')) {
            return !self::isReturnTypeColon($tokens, $index) && !self::isTernaryColon($tokens, $index);
        }
        if (TokenList::isChar($token, ',') || TokenList::isChar($token, ';')) {
            return true;
        }

        return $token->is([
            T_DOUBLE_ARROW,
            T_RETURN, T_ECHO, T_PRINT, T_THROW, T_YIELD, T_YIELD_FROM, T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE,
            T_ELSE, T_DO, T_CASE, T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_CLOSE_TAG, T_INLINE_HTML,
        ]);
    }

    /**
     * Tells whether the colon at an index is the colon of a ternary: an earlier `?` at the same nesting level, in the same
     * element, argument or statement, is not yet paired with another colon. A label, named argument or alternative-syntax
     * colon has no such `?`.
     */
    private static function isTernaryColon(TokenList $tokens, int $colon): bool
    {
        $pending = 0;
        for ($index = $colon - 1; $index >= 0; $index--) {
            $token = $tokens->at($index);
            if ($token === null || $tokens->isTrivia($index)) {
                continue;
            }
            if (self::isCloser($token)) {
                $open = self::opener($tokens, $index);
                if ($open === null) {
                    return false;
                }
                $index = $open;

                continue;
            }
            if ($tokens->opensGroup($index) || TokenList::isChar($token, ',') || TokenList::isChar($token, ';')
                || $token->is([T_DOUBLE_ARROW, T_CASE, T_DEFAULT, T_ELSE, T_DO, T_OPEN_TAG, T_CLOSE_TAG])) {
                return false;
            }
            if (TokenList::isChar($token, ':') && !self::isReturnTypeColon($tokens, $index)) {
                $pending++;
            } elseif (TokenList::isChar($token, '?')) {
                if ($pending === 0) {
                    return true;
                }
                $pending--;
            }
        }

        return false;
    }

    /**
     * Tells whether the colon at an index follows the parameter list, or the `use` list, of a closure or arrow function.
     */
    private static function isReturnTypeColon(TokenList $tokens, int $colon): bool
    {
        $previous = $tokens->lastCode(0, $colon);
        if ($previous === null || !TokenList::isChar($tokens->at($previous), ')')) {
            return false;
        }
        $open = self::opener($tokens, $previous);
        $before = $open === null ? null : $tokens->lastCode(0, $open);
        $head = $before === null ? null : $tokens->at($before);
        if ($head !== null && $head->is(T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG)) {
            $before = $tokens->lastCode(0, (int) $before);
            $head = $before === null ? null : $tokens->at($before);
        }

        return $head !== null && $head->is([T_FUNCTION, T_FN, T_USE]);
    }

    private static function isCloser(\PhpToken $token): bool
    {
        return TokenList::isChar($token, ')') || TokenList::isChar($token, ']') || TokenList::isChar($token, '}');
    }

    /**
     * Returns the index of the token that opens the group closed at an index, or null when the stream does not nest.
     */
    private static function opener(TokenList $tokens, int $close): ?int
    {
        $depth = 0;
        for ($index = $close; $index >= 0; $index--) {
            $token = $tokens->at($index);
            if ($token === null) {
                return null;
            }
            if (self::isCloser($token)) {
                $depth++;
            } elseif ($tokens->opensGroup($index)) {
                $depth--;
                if ($depth === 0) {
                    return $index;
                }
            }
        }

        return null;
    }
}
