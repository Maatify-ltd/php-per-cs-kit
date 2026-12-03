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
     * Tells whether a token is exactly the single punctuation character, by token kind.
     *
     * The comparison is on the token's identifier, never on its text: the text `}` or `;` inside a string, a heredoc or an
     * interpolated segment belongs to a different token kind (such as `T_ENCAPSED_AND_WHITESPACE`) and is not punctuation.
     */
    public static function isChar(?\PhpToken $token, string $character): bool
    {
        return $token !== null && $token->id === ord($character);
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

        return self::isChar($token, '(') || self::isChar($token, '[') || self::isChar($token, '{')
            || $token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE]);
    }

    /**
     * Returns the index of the token that closes the group opened at an index, or null when it is unmatched.
     *
     * A parenthesis, bracket or brace group nests with its own kind; attribute and interpolation openers close like
     * the bracket and brace they replace. Every comparison is on the token kind.
     */
    public function closer(int $open): ?int
    {
        $close = $this->closerOf($this->at($open));
        if ($close === null) {
            return null;
        }

        $stack = [$close];
        for ($index = $open + 1; $index < $this->count(); $index++) {
            if ($this->opensGroup($index)) {
                $stack[] = $this->closerOf($this->at($index)) ?? 0;
                continue;
            }
            $current = $this->at($index);
            if ($current !== null && ($current->id === ord(')') || $current->id === ord(']') || $current->id === ord('}'))) {
                if ($current->id !== array_pop($stack)) {
                    return null;
                }
                if ($stack === []) {
                    return $index;
                }
            }
        }

        return null;
    }

    /**
     * Returns the index of the unmatched opening token (parenthesis, bracket, brace, attribute or interpolation opener) that
     * holds the token at an index, or null at the top level.
     */
    public function enclosing(int $index): ?int
    {
        $depth = 0;
        for ($cursor = $index - 1; $cursor >= 0; $cursor--) {
            $token = $this->at($cursor);
            if ($token === null) {
                continue;
            }
            if ($token->id === ord(')') || $token->id === ord(']') || $token->id === ord('}')) {
                $depth++;
            } elseif ($this->opensGroup($cursor)) {
                if ($depth === 0) {
                    return $cursor;
                }
                $depth--;
            }
        }

        return null;
    }

    /**
     * Returns the token identifier that closes the group a token opens, or null when it opens none.
     */
    private function closerOf(?\PhpToken $opener): ?int
    {
        return match (true) {
            $opener === null => null,
            self::isChar($opener, '(') => ord(')'),
            self::isChar($opener, '['), $opener->is(T_ATTRIBUTE) => ord(']'),
            self::isChar($opener, '{'), $opener->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES]) => ord('}'),
            default => null,
        };
    }
}
