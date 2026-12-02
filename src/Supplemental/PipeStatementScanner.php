<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

use Maatify\PerCsKit\CaseFlow\TokenList;

/**
 * Finds, for each pipe operator, the first token of the statement that contains it.
 *
 * The canonical rule measures a pipe continuation indent from the start of the statement (PHP Coding Style Standard,
 * section 5, pipe regression example). A statement start is therefore only reported where the token stream determines
 * it: the file level and the inside of a `{` block. It is deliberately not reported (null) for a pipe that sits inside
 * parentheses, brackets, an attribute, a match, or after an arrow `=>`, and for a statement that starts with a control
 * keyword (its body may be a brace-less statement): the standard states no start for an operand that is only a
 * sub-expression, so those are left undecided rather than guessed.
 *
 * Groups are matched by token kind, never by text. A `}` that closes a block continues the statement only when the
 * next meaningful token is `|>`, `->`, `?->`, `::`, `(` or `[` (the block was an operand, such as a closure);
 * otherwise it ends the statement.
 */
final class PipeStatementScanner
{
    /**
     * Scans the stream for pipe operators of the given token id.
     *
     * @param int $pipe Token id of the pipe operator.
     */
    public static function scan(TokenList $tokens, int $pipe): PipeStatements
    {
        $frames = [new PipeFrame(true)];
        $starts = [];
        $previous = null;
        $matchParen = null;
        $count = $tokens->count();
        for ($index = 0; $index < $count; $index++) {
            $token = $tokens->at($index);
            if ($token === null || $tokens->isTrivia($index)) {
                continue;
            }
            $frame = $frames[count($frames) - 1];
            if ($tokens->opensGroup($index)) {
                if ($frame->statement && $frame->start === null) {
                    $frame->start = $index;
                }
                $afterMatch = $matchParen !== null && $previous === $matchParen;
                $frames[] = new PipeFrame(TokenList::isChar($token, '{') && !$afterMatch);
                $previous = $index;
                continue;
            }
            if (TokenList::isChar($token, ')') || TokenList::isChar($token, ']') || TokenList::isChar($token, '}')) {
                $closed = count($frames) > 1 ? array_pop($frames) : null;
                if ($closed === null) {
                    return new PipeStatements($starts, false);
                }
                $parent = $frames[count($frames) - 1];
                if (TokenList::isChar($token, ')') && self::opensMatch($tokens, $index)) {
                    $matchParen = $index;
                }
                if ($closed->statement && $parent->statement && !self::continuesExpression($tokens, $index, $pipe)) {
                    $parent->reset();
                }
                $previous = $index;
                continue;
            }
            if ($frame->statement) {
                self::advance($frame, $token, $index);
            }
            if ($token->id === $pipe) {
                $usable = $frame->statement && !$frame->ambiguous && !$frame->control && $frame->start !== null;
                $starts[$index] = $usable ? $frame->start : null;
            }
            $previous = $index;
        }

        return new PipeStatements($starts, count($frames) === 1);
    }

    /**
     * Updates a statement frame with one ordinary (non-group) token.
     */
    private static function advance(PipeFrame $frame, \PhpToken $token, int $index): void
    {
        if (TokenList::isChar($token, ';') || $token->is([T_OPEN_TAG, T_CLOSE_TAG, T_INLINE_HTML])) {
            $frame->reset();

            return;
        }
        if ($frame->start === null) {
            $frame->start = $index;
            $frame->label = $token->is([T_CASE, T_DEFAULT]);
            $frame->control = $token->is([T_IF, T_ELSEIF, T_ELSE, T_FOR, T_FOREACH, T_WHILE, T_DO, T_SWITCH, T_DECLARE]);

            return;
        }
        if ($token->is(T_DOUBLE_ARROW)) {
            $frame->ambiguous = true;

            return;
        }
        if (!$frame->label) {
            return;
        }
        if (TokenList::isChar($token, '?')) {
            $frame->ternary++;
        } elseif (TokenList::isChar($token, ':')) {
            if ($frame->ternary > 0) {
                $frame->ternary--;
            } else {
                $frame->reset();
            }
        }
    }

    /**
     * Tells whether the meaningful token after a closing brace continues the expression that the brace belongs to.
     */
    private static function continuesExpression(TokenList $tokens, int $close, int $pipe): bool
    {
        $next = $tokens->firstCode($close + 1, $tokens->count());
        $token = $next === null ? null : $tokens->at($next);
        if ($token === null) {
            return false;
        }

        return $token->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])
            || TokenList::isChar($token, '(') || TokenList::isChar($token, '[')
            || $token->id === $pipe;
    }

    /**
     * Tells whether the parenthesis closed at an index is the subject list of a `match`.
     */
    private static function opensMatch(TokenList $tokens, int $close): bool
    {
        $depth = 0;
        for ($index = $close; $index >= 0; $index--) {
            $token = $tokens->at($index);
            if ($token === null) {
                return false;
            }
            if (TokenList::isChar($token, ')')) {
                $depth++;
            } elseif (TokenList::isChar($token, '(')) {
                $depth--;
                if ($depth === 0) {
                    $before = $tokens->lastCode(0, $index);

                    return $before !== null && ($tokens->at($before)?->is(T_MATCH) ?? false);
                }
            }
        }

        return false;
    }
}
