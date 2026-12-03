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
 * - A `}` is classified by its owner, not by the token that follows it. Operand owners (a member-name brace, `match`,
 *   a closure with any return type, an anonymous class) never end the statement, whatever operator follows. Statement
 *   owners (control structures, named declarations, namespace, a bare block) end the previous statement. A brace whose
 *   owner the structure does not establish gives no answer (null) and the caller reports Unresolved.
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
                $ends = self::endsExpression($tokens, $index, $open);
                if ($ends === null) {
                    return null;
                }
                if ($ends) {
                    return $tokens->firstCode($index + 1, $pipeIndex);
                }
                $index = $open;

                continue;
            }
            if (TokenList::isChar($token, ':') && !self::isReturnTypeColon($tokens, $index)) {
                // The colon of a ternary belongs to the flat statement: the branch before it, the `?` and the condition are
                // part of the same expression, so the walk resumes at the paired `?` and never reads the true branch (which may
                // hold an arrow function with its own `=>`). A label or named-argument colon begins a new reference.
                $question = self::ternaryQuestion($tokens, $index);
                if ($question === null) {
                    return $tokens->firstCode($index + 1, $pipeIndex);
                }
                $index = $question;

                continue;
            }
            if ($tokens->opensGroup($index) || self::isBoundary($tokens, $index, $token)) {
                return $tokens->firstCode($index + 1, $pipeIndex);
            }
        }

        return null;
    }

    /**
     * Tells whether the closing parenthesis or brace at an index ends a statement (the header or block of a control structure,
     * a function, a class or a bare block: what follows begins a new statement) instead of closing an operand of an expression
     * (a call, a parenthesized expression, a closure, a `match`, a member name: what follows continues the expression), or null
     * when the owner of the group is not established by the structure. The owner decisions are the ones the pipe check uses.
     */
    public static function groupEndsStatement(TokenList $tokens, int $close): ?bool
    {
        $open = self::opener($tokens, $close);

        return $open === null ? null : self::endsExpression($tokens, $close, $open);
    }

    /**
     * Tells whether the group closed at an index ends the statement that is being looked for instead of belonging to it, or
     * null when that cannot be established from the structure.
     *
     * A parenthesis group ends the statement only as the header of `if`, `elseif`, `while`, `for`, `foreach`, `switch` or
     * `declare`. A brace group ends it when it is a block of a statement and is an operand when it belongs to an expression.
     */
    private static function endsExpression(TokenList $tokens, int $close, int $open): ?bool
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

        return self::isStatementBlock($tokens, $open);
    }

    /**
     * Tells whether the brace group opened at an index is the block of a statement (true), an operand of an expression
     * (false), or of a kind that the structure does not establish (null).
     *
     * The kind comes from what owns the brace, read backward at the same nesting level and never from the token that follows
     * the group: a member name or variable-variable brace (`$a->{$name}`, `${...}`), the body of a `match`, of a closure
     * (return type included, a type may end in a parenthesis) and of an anonymous class are operands; the blocks of `if`,
     * `elseif`, `else`, loops, `switch`, `try`, `catch`, `finally`, `declare`, a named function or method, a named class,
     * interface, trait or enum, a namespace and a bare block are statements.
     */
    private static function isStatementBlock(TokenList $tokens, int $open): ?bool
    {
        $previous = $tokens->lastCode(0, $open);
        $head = $previous === null ? null : $tokens->at($previous);
        if ($head === null) {
            return true;
        }
        if ($head->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]) || TokenList::isChar($head, '$')) {
            return false;
        }
        if ($head->is([T_ELSE, T_DO, T_TRY, T_FINALLY, T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_CLOSE_TAG, T_INLINE_HTML])
            || TokenList::isChar($head, ';') || TokenList::isChar($head, '{') || TokenList::isChar($head, '}') || TokenList::isChar($head, ':')) {
            return true;
        }
        for ($index = $previous; $index !== null && $index >= 0; $index = $tokens->lastCode(0, $index)) {
            $token = $tokens->at($index);
            if ($token === null) {
                return null;
            }
            if (self::isCloser($token)) {
                $group = self::opener($tokens, $index);
                if ($group === null || TokenList::isChar($token, '}')) {
                    return null;
                }
                $index = $group;

                continue;
            }
            if ($tokens->opensGroup($index) || TokenList::isChar($token, ';')) {
                return null;
            }
            if ($token->is([T_IF, T_ELSEIF, T_WHILE, T_FOR, T_FOREACH, T_SWITCH, T_DECLARE, T_CATCH, T_NAMESPACE, T_INTERFACE, T_TRAIT, T_ENUM])) {
                return true;
            }
            if ($token->is(T_MATCH)) {
                return false;
            }
            if ($token->is(T_CLASS)) {
                return !self::followsNew($tokens, $index);
            }
            if ($token->is(T_FUNCTION)) {
                $next = $tokens->firstCode($index + 1, $tokens->count());
                $after = $next === null ? null : $tokens->at($next);
                if ($after !== null && $after->is(T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG)) {
                    $next = $tokens->firstCode($next + 1, $tokens->count());
                    $after = $next === null ? null : $tokens->at($next);
                }

                return $after === null ? null : !TokenList::isChar($after, '(');
            }
        }

        return null;
    }

    /**
     * Tells whether the `class` keyword at an index belongs to `new class`: only attribute groups, `readonly`, `final` and
     * `abstract` may stand between the two.
     */
    private static function followsNew(TokenList $tokens, int $class): bool
    {
        for ($index = $tokens->lastCode(0, $class); $index !== null; $index = $tokens->lastCode(0, $index)) {
            $token = $tokens->at($index);
            if ($token === null) {
                return false;
            }
            if ($token->is(T_NEW)) {
                return true;
            }
            if (TokenList::isChar($token, ']')) {
                $group = self::opener($tokens, $index);
                if ($group === null) {
                    return false;
                }
                $index = $group;

                continue;
            }
            if (!$token->is([T_READONLY, T_FINAL, T_ABSTRACT])) {
                return false;
            }
        }

        return false;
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
        if (TokenList::isChar($token, ',') || TokenList::isChar($token, ';')) {
            return true;
        }

        return $token->is([
            T_DOUBLE_ARROW,
            T_RETURN,
            T_ECHO,
            T_PRINT,
            T_THROW,
            T_YIELD,
            T_YIELD_FROM,
            T_INCLUDE,
            T_INCLUDE_ONCE,
            T_REQUIRE,
            T_REQUIRE_ONCE,
            T_ELSE,
            T_DO,
            T_CASE,
            T_OPEN_TAG,
            T_OPEN_TAG_WITH_ECHO,
            T_CLOSE_TAG,
            T_INLINE_HTML,
        ]);
    }

    /**
     * Returns the index of the `?` that the colon at an index pairs with, or null when the colon is not the colon of a ternary
     * (a label, named-argument or alternative-syntax colon has no unpaired `?` earlier at the same level, in the same element,
     * argument or statement). The `=>` of an arrow function inside the true branch is part of that branch: the search skips the
     * whole `fn (...)` head; the `=>` of an array element or match arm ends the search.
     */
    private static function ternaryQuestion(TokenList $tokens, int $colon): ?int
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
                    return null;
                }
                $index = $open;

                continue;
            }
            if ($token->is(T_DOUBLE_ARROW)) {
                $head = self::arrowFunctionHead($tokens, $index);
                if ($head === null) {
                    return null;
                }
                $index = $head;

                continue;
            }
            if ($tokens->opensGroup($index) || TokenList::isChar($token, ',') || TokenList::isChar($token, ';')
                || $token->is([T_CASE, T_DEFAULT, T_ELSE, T_DO, T_OPEN_TAG, T_CLOSE_TAG])) {
                return null;
            }
            if (TokenList::isChar($token, ':') && !self::isReturnTypeColon($tokens, $index)) {
                $pending++;
            } elseif (TokenList::isChar($token, '?') && !self::isNullableTypeMark($tokens, $index)) {
                if ($pending === 0) {
                    return $index;
                }
                $pending--;
            }
        }

        return null;
    }

    /**
     * Returns the index of the `fn` keyword whose arrow is the `=>` at an index (parameter list, optional by-reference marker
     * and return type included), or null when that `=>` belongs to an array element or a match arm.
     */
    private static function arrowFunctionHead(TokenList $tokens, int $arrow): ?int
    {
        $index = $tokens->lastCode(0, $arrow);
        while ($index !== null) {
            $token = $tokens->at($index);
            if ($token === null) {
                return null;
            }
            if (TokenList::isChar($token, ')')) {
                $open = self::opener($tokens, $index);
                $before = $open === null ? null : $tokens->lastCode(0, $open);
                $owner = $before === null ? null : $tokens->at($before);
                if ($owner !== null && $owner->is(T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG)) {
                    $before = $tokens->lastCode(0, (int) $before);
                    $owner = $before === null ? null : $tokens->at($before);
                }

                if ($owner !== null && $owner->is(T_FN)) {
                    return $before;
                }
                if ($owner === null || !(TokenList::isChar($owner, '|') || TokenList::isChar($owner, '?') || TokenList::isChar($owner, ':')
                    || $owner->is([T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG]))) {
                    return null;
                }
                // A parenthesised part of a DNF return type: continue before it.
                $index = $before;

                continue;
            }
            if (TokenList::isChar($token, ':')) {
                $index = $tokens->lastCode(0, $index);

                continue;
            }
            if (!$token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE, T_NS_SEPARATOR, T_STATIC, T_ARRAY, T_CALLABLE])
                && !TokenList::isChar($token, '?') && !TokenList::isChar($token, '|') && !$token->is([T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG])) {
                return null;
            }
            $index = $tokens->lastCode(0, $index);
        }

        return null;
    }

    /**
     * Tells whether the `?` at an index marks a nullable type instead of opening a ternary: it directly follows the colon of a
     * closure or arrow function return type. A `?` that opens a ternary never follows a return-type colon, because that colon
     * is always followed by a type. Parameter types sit inside the parameter list, which the walk skips as a whole group.
     */
    private static function isNullableTypeMark(TokenList $tokens, int $question): bool
    {
        $previous = $tokens->lastCode(0, $question);

        return $previous !== null && TokenList::isChar($tokens->at($previous), ':') && self::isReturnTypeColon($tokens, $previous);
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
