<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\CaseFlow;

/**
 * Index-safe, read-only navigation over a lossless PhpToken stream.
 *
 * Every accessor either returns a real token or null; nothing reads past the stream, so structural scanners never
 * guess at a missing token. Groups (parentheses, brackets, braces, attributes and string interpolation braces) are
 * matched by token kind, never by text search, so strings, heredocs and comments cannot unbalance them.
 */
final readonly class TokenList
{
    /**
     * @param list<\PhpToken> $tokens Every token in source order, whitespace and comments included.
     */
    public function __construct(private array $tokens) {}

    /**
     * Returns the number of tokens.
     */
    public function count(): int
    {
        return count($this->tokens);
    }

    /**
     * Returns the token at an index, or null outside the stream.
     */
    public function at(int $index): ?\PhpToken
    {
        return $this->tokens[$index] ?? null;
    }

    /**
     * Tells whether the token at an index is whitespace or a comment, which carry no program meaning.
     */
    public function isTrivia(int $index): bool
    {
        $token = $this->at($index);

        return $token !== null && $token->isIgnorable();
    }

    /**
     * Returns the index of the first meaningful token (not whitespace, not a comment) at or after a start index and
     * before an end index, or null when there is none.
     */
    public function firstCode(int $start, int $end): ?int
    {
        for ($index = max(0, $start); $index < $end && $index < $this->count(); $index++) {
            if (!$this->isTrivia($index)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Returns the index of the last meaningful token at or after a start index and before an end index, or null.
     */
    public function lastCode(int $start, int $end): ?int
    {
        for ($index = min($end, $this->count()) - 1; $index >= $start && $index >= 0; $index--) {
            if (!$this->isTrivia($index)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Tells whether a token opens a group that {@see TokenList::closer()} can match.
     */
    public function opensGroup(int $index): bool
    {
        $token = $this->at($index);
        if ($token === null) {
            return false;
        }

        return $token->text === '(' || $token->text === '[' || $token->text === '{'
            || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE]);
    }

    /**
     * Returns the index of the token that closes the group opened at an index, or null when it is unmatched.
     *
     * A parenthesis, bracket or brace group nests with its own kind; attribute and interpolation openers close like
     * the bracket and brace they replace.
     */
    public function closer(int $open): ?int
    {
        $token = $this->at($open);
        if ($token === null) {
            return null;
        }
        $close = match (true) {
            $token->text === '(' => ')',
            $token->text === '[', $token->is(T_ATTRIBUTE) => ']',
            $token->text === '{', $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) => '}',
            default => null,
        };
        if ($close === null) {
            return null;
        }

        $stack = [$close];
        for ($index = $open + 1; $index < $this->count(); $index++) {
            if ($this->opensGroup($index)) {
                $inner = $this->at($index);
                $stack[] = $inner === null ? '' : match (true) {
                    $inner->text === '(' => ')',
                    $inner->text === '[', $inner->is(T_ATTRIBUTE) => ']',
                    default => '}',
                };
                continue;
            }
            $current = $this->at($index);
            if ($current !== null && ($current->text === ')' || $current->text === ']' || $current->text === '}')) {
                $expected = array_pop($stack);
                if ($current->text !== $expected) {
                    return null;
                }
                if ($stack === []) {
                    return $index;
                }
            }
        }

        return null;
    }
}
