<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

use Maatify\PerCsKit\CaseFlow\TokenList;

/**
 * Finds the first token of the expression whose chain a pipe operator belongs to.
 *
 * PER-CS 3.1 section 6.4 indents every continuation line once, relative to where the split statement or expression
 * begins. The expression of a pipe chain begins after the nearest token, walking backward at the same nesting level, that
 * ends an expression of higher precedence than the pipe: an opening bracket of any kind, a comma, a semicolon, `=>`, an
 * assignment, a comparison, `&`, `^`, `|`, `&&`, `||`, `??`, a ternary `?` or `:`, `and`, `or`, `xor`, and the keywords
 * `return`, `echo`, `print`, `throw`, `yield`, `yield from`, `include`, `require`, `else`, `do` and `case`. Operators that bind
 * tighter than the pipe (`.`, `+`, `-`, `*`, `<<`, `->`, a cast, `!`, `instanceof`) belong to the left operand. Closed
 * groups are skipped whole, and so are earlier pipes of the same chain.
 *
 * Special cases, all decided by token kind:
 *
 * - A `}` continues the expression (a closure or match operand) only when the next meaningful token is a pipe, `->`, `?->`,
 *   `::`, `(` or `[`; otherwise it ends the previous statement.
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
            if ($token === null || $tokens->isTrivia($index)) {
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
        $next = $tokens->firstCode($close + 1, $tokens->count());
        $following = $next === null ? null : $tokens->at($next);

        return $following === null || !($following->id === $pipe
            || $following->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])
            || TokenList::isChar($following, '(') || TokenList::isChar($following, '['));
    }

    /**
     * Tells whether a token ends an expression of higher precedence than the pipe.
     */
    private static function isBoundary(TokenList $tokens, int $index, \PhpToken $token): bool
    {
        if (TokenList::isChar($token, ':')) {
            return !self::isReturnTypeColon($tokens, $index);
        }
        foreach ([',', ';', '=', '?', '<', '>', '|', '^'] as $character) {
            if (TokenList::isChar($token, $character)) {
                return true;
            }
        }

        return $token->is([
            T_DOUBLE_ARROW, T_BOOLEAN_AND, T_BOOLEAN_OR, T_COALESCE, T_LOGICAL_AND, T_LOGICAL_OR, T_LOGICAL_XOR,
            T_IS_EQUAL, T_IS_NOT_EQUAL, T_IS_IDENTICAL, T_IS_NOT_IDENTICAL, T_IS_SMALLER_OR_EQUAL, T_IS_GREATER_OR_EQUAL,
            T_SPACESHIP, T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG,
            T_PLUS_EQUAL, T_MINUS_EQUAL, T_MUL_EQUAL, T_DIV_EQUAL, T_CONCAT_EQUAL, T_MOD_EQUAL, T_AND_EQUAL, T_OR_EQUAL,
            T_XOR_EQUAL, T_SL_EQUAL, T_SR_EQUAL, T_POW_EQUAL, T_COALESCE_EQUAL,
            T_RETURN, T_ECHO, T_PRINT, T_THROW, T_YIELD, T_YIELD_FROM, T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE,
            T_ELSE, T_DO, T_CASE, T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_CLOSE_TAG, T_INLINE_HTML,
        ]);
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
