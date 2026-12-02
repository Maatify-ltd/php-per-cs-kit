<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\CaseFlow;

/**
 * Decides whether a statement list ends every path with a terminating statement.
 *
 * The analysis is structural and conservative. A list terminates when its last top-level statement terminates:
 * a jump statement (`break`, `continue`, `return`, `goto`), a statement that starts with `throw` or `exit`/`die`
 * (so `$a ?? exit;` and `$x or die()` are ordinary statements, not terminators), a block whose list terminates, an
 * `if` chain with an `else` whose every branch terminates, or a `try` whose body and catches all terminate or whose
 * `finally` terminates. The first-class callable `exit(...)` / `die(...)` creates a closure and is an ordinary statement, not
 * a terminator. An `if` without `else`, or any ordinary statement, provably falls through. A `break` or
 * `return` nested inside a loop, a nested `switch` or an untaken branch is never counted for the outer list. Loops,
 * nested switches and `declare` are {@see Termination::Unknown}. Shapes that the analysis does not model (inline
 * HTML, close tags, goto labels) raise {@see UnsupportedStructure}.
 */
final class TerminationAnalyzer
{
    /**
     * Analyses the statements in the token range [$start, $end).
     *
     * @throws UnsupportedStructure When a statement cannot be delimited or is not modelled.
     */
    public static function analyze(TokenList $tokens, int $start, int $end): Termination
    {
        $results = [];
        $index = $start;
        while (($first = $tokens->firstCode($index, $end)) !== null) {
            [$next, $result] = self::statement($tokens, $first, $end);
            if (!TokenList::isChar($tokens->at($first), ';')) {
                $results[] = $result;
            }
            $index = $next;
        }

        return self::sequence($results);
    }

    /**
     * Combines the statement results of one list.
     *
     * The list terminates when its last statement does. A terminating statement that is followed by more code leaves
     * unreachable code behind and is {@see Termination::Unreachable}: it is neither a fall-through nor the clean ending
     * the standard asks for, so it is never reported as either, and a claim never excuses it. Empty statements are ignored.
     *
     * @param list<Termination> $results
     */
    private static function sequence(array $results): Termination
    {
        $last = $results === [] ? null : $results[array_key_last($results)];
        foreach (array_slice($results, 0, -1) as $result) {
            if ($result === Termination::Terminates || $result === Termination::Unreachable) {
                return Termination::Unreachable;
            }
        }
        if ($last === Termination::Terminates || $last === Termination::Unreachable) {
            return $last;
        }

        return in_array(Termination::Unknown, $results, true) ? Termination::Unknown : Termination::FallsThrough;
    }

    /**
     * Combines the branches of a construct that runs exactly one of them.
     *
     * @param list<Termination> $branches
     */
    private static function allBranches(array $branches): Termination
    {
        if (in_array(Termination::FallsThrough, $branches, true)) {
            return Termination::FallsThrough;
        }
        if (in_array(Termination::Unreachable, $branches, true)) {
            return Termination::Unreachable;
        }

        return in_array(Termination::Unknown, $branches, true) ? Termination::Unknown : Termination::Terminates;
    }

    /**
     * Parses one statement that starts at a meaningful token.
     *
     * @return array{int, Termination} The index after the statement and its termination.
     *
     * @throws UnsupportedStructure
     */
    private static function statement(TokenList $tokens, int $first, int $end): array
    {
        $token = $tokens->at($first);
        if ($token === null) {
            throw new UnsupportedStructure('A statement past the end of the token stream.', 0);
        }
        $line = $token->line;

        if (TokenList::isChar($token, ';')) {
            return [$first + 1, Termination::FallsThrough];
        }
        if (TokenList::isChar($token, '{')) {
            $close = self::group($tokens, $first, $line);

            return [$close + 1, self::analyze($tokens, $first + 1, $close)];
        }
        if ($token->is([T_INLINE_HTML, T_CLOSE_TAG, T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_HALT_COMPILER])) {
            throw new UnsupportedStructure('Inline HTML, a PHP tag or __halt_compiler inside a case body.', $line);
        }
        if ($token->is(T_STRING)) {
            $after = $tokens->firstCode($first + 1, $end);
            $following = $after === null ? null : $tokens->at($after);
            if ($following !== null && TokenList::isChar($following, ':')) {
                throw new UnsupportedStructure('A goto label inside a case body.', $line);
            }
        }

        if ($token->is(T_EXIT) && self::isCallableExit($tokens, $first, $end)) {
            return [self::simpleEnd($tokens, $first, $end), Termination::FallsThrough];
        }

        return match (true) {
            $token->is(T_IF) => self::ifChain($tokens, $first, $end),
            $token->is(T_TRY) => self::tryStatement($tokens, $first, $end),
            $token->is([T_WHILE, T_FOR, T_FOREACH, T_DO, T_SWITCH, T_DECLARE]) => [self::compound($tokens, $first, $end), Termination::Unknown],
            $token->is([T_BREAK, T_CONTINUE, T_RETURN, T_GOTO, T_THROW, T_EXIT]) => [self::simpleEnd($tokens, $first, $end), Termination::Terminates],
            self::declaresBlock($tokens, $first, $end) => [self::declaration($tokens, $first, $end), Termination::FallsThrough],
            default => [self::simpleEnd($tokens, $first, $end), Termination::FallsThrough],
        };
    }

    /**
     * Tells whether an `exit` or `die` at an index is the first-class callable `exit(...)`, which creates a closure and
     * never terminates anything, as opposed to an invocation.
     *
     * @throws UnsupportedStructure When the callable is used as more than a plain statement, a form that is not modelled.
     */
    private static function isCallableExit(TokenList $tokens, int $first, int $end): bool
    {
        $open = $tokens->firstCode($first + 1, $end);
        if ($open === null || !TokenList::isChar($tokens->at($open), '(')) {
            return false;
        }
        $close = $tokens->closer($open);
        $inner = $close === null ? null : $tokens->firstCode($open + 1, $close);
        if ($close === null || $inner === null || $tokens->at($inner)?->is(T_ELLIPSIS) !== true || $tokens->lastCode($open + 1, $close) !== $inner) {
            return false;
        }
        $after = $tokens->firstCode($close + 1, $end);
        if ($after === null || !TokenList::isChar($tokens->at($after), ';')) {
            throw new UnsupportedStructure('A first-class callable `exit(...)` used inside a larger expression.', $tokens->at($first)->line ?? 0);
        }

        return true;
    }

    /**
     * Returns the index of the group closer for the opener at an index.
     *
     * @throws UnsupportedStructure
     */
    private static function group(TokenList $tokens, int $open, int $line): int
    {
        $close = $tokens->closer($open);
        if ($close === null) {
            throw new UnsupportedStructure('An unbalanced group inside a case body.', $line);
        }

        return $close;
    }

    /**
     * Returns the index after the `;` that ends the statement starting at an index, skipping nested groups.
     *
     * @throws UnsupportedStructure When no terminating semicolon exists in the range.
     */
    private static function simpleEnd(TokenList $tokens, int $first, int $end): int
    {
        $line = $tokens->at($first)->line ?? 0;
        for ($index = $first; $index < $end; $index++) {
            $token = $tokens->at($index);
            if ($token === null) {
                break;
            }
            if ($tokens->opensGroup($index)) {
                $index = self::group($tokens, $index, $line);
                continue;
            }
            if (TokenList::isChar($token, ';')) {
                return $index + 1;
            }
            if ($token->is([T_CLOSE_TAG, T_INLINE_HTML])) {
                throw new UnsupportedStructure('Inline HTML or a close tag inside a case body.', $line);
            }
        }

        throw new UnsupportedStructure('A statement without a terminating semicolon.', $line);
    }

    /**
     * Tells whether the statement starts a named function, class-like or enum declaration that owns a block.
     */
    private static function declaresBlock(TokenList $tokens, int $first, int $end): bool
    {
        $token = $tokens->at($first);
        if ($token === null) {
            return false;
        }
        if ($token->is([T_ABSTRACT, T_FINAL, T_READONLY, T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM])) {
            return true;
        }
        if (!$token->is(T_FUNCTION)) {
            return false;
        }
        $next = $tokens->firstCode($first + 1, $end);
        $following = $next === null ? null : $tokens->at($next);
        if ($following !== null && TokenList::isChar($following, '&')) {
            $next = $tokens->firstCode($next + 1, $end);
            $following = $next === null ? null : $tokens->at($next);
        }

        return $following !== null && $following->is(T_STRING);
    }

    /**
     * Returns the index after a declaration: up to the first `{` group at depth zero and its matching `}`.
     *
     * @throws UnsupportedStructure
     */
    private static function declaration(TokenList $tokens, int $first, int $end): int
    {
        $line = $tokens->at($first)->line ?? 0;
        for ($index = $first; $index < $end; $index++) {
            $token = $tokens->at($index);
            if ($token === null) {
                break;
            }
            if (TokenList::isChar($token, '{')) {
                return self::group($tokens, $index, $line) + 1;
            }
            if (TokenList::isChar($token, ';')) {
                return $index + 1;
            }
            if ($tokens->opensGroup($index)) {
                $index = self::group($tokens, $index, $line);
            }
        }

        throw new UnsupportedStructure('A declaration without a body or terminator.', $line);
    }

    /**
     * Parses `if`, `elseif`, `else` in the brace and the alternative syntax.
     *
     * @return array{int, Termination}
     *
     * @throws UnsupportedStructure
     */
    private static function ifChain(TokenList $tokens, int $first, int $end): array
    {
        $line = $tokens->at($first)->line ?? 0;
        $branches = [];
        $hasElse = false;
        $index = $first;
        while (true) {
            $token = $tokens->at($index);
            if ($token === null) {
                throw new UnsupportedStructure('An if chain that ends unexpectedly.', $line);
            }
            if ($token->is([T_IF, T_ELSEIF])) {
                $open = $tokens->firstCode($index + 1, $end);
                if ($open === null || !TokenList::isChar($tokens->at($open), '(')) {
                    throw new UnsupportedStructure('An if without a parenthesised condition.', $line);
                }
                $index = self::group($tokens, $open, $line) + 1;
            } else {
                $hasElse = true;
                $index++;
            }
            [$index, $branch, $alternative] = self::branch($tokens, $index, $end, $line);
            $branches[] = $branch;

            $next = $tokens->firstCode($index, $end);
            $following = $next === null ? null : $tokens->at($next);
            if ($next !== null && $following !== null && $following->is(T_ELSE)) {
                $afterElse = $tokens->firstCode($next + 1, $end);
                $afterToken = $afterElse === null ? null : $tokens->at($afterElse);
                $index = $afterElse !== null && $afterToken !== null && $afterToken->is(T_IF) ? $afterElse : $next;
                continue;
            }
            if ($next !== null && $following !== null && $following->is(T_ELSEIF)) {
                $index = $next;
                continue;
            }
            if ($alternative) {
                if ($next === null || $following === null || !$following->is(T_ENDIF)) {
                    throw new UnsupportedStructure('An alternative-syntax if without endif.', $line);
                }
                $index = self::simpleEnd($tokens, $next, $end);
            }
            break;
        }

        return [$index, $hasElse ? self::allBranches($branches) : Termination::FallsThrough];
    }

    /**
     * Parses one branch body after a condition or `else`.
     *
     * @return array{int, Termination, bool} The index after the body, its termination, and whether it used the alternative syntax.
     *
     * @throws UnsupportedStructure
     */
    private static function branch(TokenList $tokens, int $index, int $end, int $line): array
    {
        $first = $tokens->firstCode($index, $end);
        $token = $first === null ? null : $tokens->at($first);
        if ($first === null || $token === null) {
            throw new UnsupportedStructure('An if branch without a body.', $line);
        }
        if (TokenList::isChar($token, ':')) {
            $results = [];
            $cursor = $first + 1;
            while (($start = $tokens->firstCode($cursor, $end)) !== null) {
                $head = $tokens->at($start);
                if ($head !== null && $head->is([T_ELSEIF, T_ELSE, T_ENDIF])) {
                    break;
                }
                [$cursor, $result] = self::statement($tokens, $start, $end);
                $results[] = $result;
            }

            return [$cursor, self::sequence($results), true];
        }
        [$next, $result] = self::statement($tokens, $first, $end);

        return [$next, $result, false];
    }

    /**
     * Parses `try`, its `catch` clauses and `finally`.
     *
     * @return array{int, Termination}
     *
     * @throws UnsupportedStructure
     */
    private static function tryStatement(TokenList $tokens, int $first, int $end): array
    {
        $line = $tokens->at($first)->line ?? 0;
        $branches = [];
        $finally = null;
        $index = $first + 1;
        $open = $tokens->firstCode($index, $end);
        if ($open === null || !TokenList::isChar($tokens->at($open), '{')) {
            throw new UnsupportedStructure('A try without a block.', $line);
        }
        $close = self::group($tokens, $open, $line);
        $branches[] = self::analyze($tokens, $open + 1, $close);
        $index = $close + 1;

        while (($next = $tokens->firstCode($index, $end)) !== null) {
            $head = $tokens->at($next);
            if ($head === null) {
                break;
            }
            if ($head->is(T_CATCH)) {
                $paren = $tokens->firstCode($next + 1, $end);
                if ($paren === null || !TokenList::isChar($tokens->at($paren), '(')) {
                    throw new UnsupportedStructure('A catch without a parenthesised type.', $line);
                }
                $block = $tokens->firstCode(self::group($tokens, $paren, $line) + 1, $end);
                if ($block === null || !TokenList::isChar($tokens->at($block), '{')) {
                    throw new UnsupportedStructure('A catch without a block.', $line);
                }
                $blockEnd = self::group($tokens, $block, $line);
                $branches[] = self::analyze($tokens, $block + 1, $blockEnd);
                $index = $blockEnd + 1;
                continue;
            }
            if ($head->is(T_FINALLY)) {
                $block = $tokens->firstCode($next + 1, $end);
                if ($block === null || !TokenList::isChar($tokens->at($block), '{')) {
                    throw new UnsupportedStructure('A finally without a block.', $line);
                }
                $blockEnd = self::group($tokens, $block, $line);
                $finally = self::analyze($tokens, $block + 1, $blockEnd);
                $index = $blockEnd + 1;
            }
            break;
        }

        return [$index, $finally === Termination::Terminates || $finally === Termination::Unreachable ? $finally : self::allBranches($branches)];
    }

    /**
     * Returns the index after a loop, `do ... while`, nested switch or `declare` statement.
     *
     * @throws UnsupportedStructure
     */
    private static function compound(TokenList $tokens, int $first, int $end): int
    {
        $token = $tokens->at($first);
        $line = $token->line ?? 0;
        if ($token !== null && $token->is(T_SWITCH)) {
            $switchEnd = SwitchLocator::end($tokens, $first);
            $after = $tokens->at($switchEnd);

            return $after !== null && $after->is(T_ENDSWITCH) ? self::simpleEnd($tokens, $switchEnd, $end) : $switchEnd + 1;
        }
        if ($token !== null && $token->is(T_DO)) {
            [$afterBody] = self::statement($tokens, self::required($tokens, $first + 1, $end, $line), $end);
            $while = self::required($tokens, $afterBody, $end, $line);
            if ($tokens->at($while)?->is(T_WHILE) !== true) {
                throw new UnsupportedStructure('A do statement without while.', $line);
            }

            return self::simpleEnd($tokens, $while, $end);
        }

        $open = self::required($tokens, $first + 1, $end, $line);
        if (!TokenList::isChar($tokens->at($open), '(')) {
            throw new UnsupportedStructure('A loop or declare without a parenthesised head.', $line);
        }
        $afterHead = self::group($tokens, $open, $line) + 1;
        $bodyStart = self::required($tokens, $afterHead, $end, $line);
        $body = $tokens->at($bodyStart);
        if ($body !== null && TokenList::isChar($body, ':')) {
            $closers = [T_ENDWHILE, T_ENDFOR, T_ENDFOREACH, T_ENDDECLARE];
            for ($index = $bodyStart + 1; $index < $end; $index++) {
                $current = $tokens->at($index);
                if ($current === null) {
                    break;
                }
                if ($current->is($closers)) {
                    return self::simpleEnd($tokens, $index, $end);
                }
                if ($current->is(T_SWITCH)) {
                    $index = SwitchLocator::end($tokens, $index);
                    continue;
                }
                if ($tokens->opensGroup($index)) {
                    $index = self::group($tokens, $index, $line);
                }
            }
            throw new UnsupportedStructure('An alternative-syntax loop without its end keyword.', $line);
        }
        if ($body !== null && TokenList::isChar($body, ';')) {
            return $bodyStart + 1;
        }

        return self::statement($tokens, $bodyStart, $end)[0];
    }

    /**
     * Returns the index of the first meaningful token at or after an index, or fails.
     *
     * @throws UnsupportedStructure
     */
    private static function required(TokenList $tokens, int $index, int $end, int $line): int
    {
        $found = $tokens->firstCode($index, $end);
        if ($found === null) {
            throw new UnsupportedStructure('A statement that ends unexpectedly.', $line);
        }

        return $found;
    }
}
