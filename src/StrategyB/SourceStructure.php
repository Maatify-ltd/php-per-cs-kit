<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\StrategyB;

use Maatify\PerCsKit\CaseFlow\TokenList;
use Maatify\PerCsKit\Token\ParsedSource;

/**
 * Group structure and whitespace gaps of one parsed source, read from its actual token stream.
 *
 * Positions are indexes into the significant tokens (every token except plain whitespace). Gap `$i` is the whitespace
 * between significant token `$i` and `$i + 1`; gap `-1` precedes the first token and the last gap follows the last. Groups
 * (parentheses, brackets, braces, attributes, interpolation braces) are matched by token kind. A stream whose groups do
 * not balance has no structure: {@see SourceStructure::isBalanced()} is false and no pattern may rely on it.
 */
final class SourceStructure
{
    /** @var list<\PhpToken> */
    public readonly array $tokens;

    /** @var array<int, string> Gap bytes keyed by the index of the token before the gap (-1 is the start). */
    private array $gaps = [];

    /** @var array<int, int> Opener index to closer index. */
    private array $closerOf = [];

    /** @var array<int, int> Closer index to opener index. */
    private array $openerOf = [];

    /** @var array<int, int> Token index to the opener of its nearest enclosing group (-1 at top level). */
    private array $parent = [];

    private bool $balanced = true;

    public function __construct(ParsedSource $source)
    {
        $this->tokens = $source->significantTokens();
        $gap = '';
        $index = -1;
        foreach ($source->tokens as $token) {
            if ($token->is(T_WHITESPACE)) {
                $gap .= $token->text;
                continue;
            }
            $this->gaps[$index] = $gap;
            $gap = '';
            $index++;
        }
        $this->gaps[$index] = $gap;
        $this->mapGroups();
    }

    /**
     * Tells whether every group of the stream is matched by kind.
     */
    public function isBalanced(): bool
    {
        return $this->balanced;
    }

    /**
     * Returns the number of significant tokens.
     */
    public function count(): int
    {
        return count($this->tokens);
    }

    /**
     * Returns the number of gaps, including the one before the first token and the one after the last.
     */
    public function gapCount(): int
    {
        return count($this->gaps);
    }

    /**
     * Returns the whitespace of a gap, or null outside the stream.
     */
    public function gap(int $index): ?string
    {
        return $this->gaps[$index] ?? null;
    }

    /**
     * Returns the significant token at an index, or null outside the stream.
     */
    public function token(int $index): ?\PhpToken
    {
        return $this->tokens[$index] ?? null;
    }

    /**
     * Returns the index of the token that closes the group opened at an index, or null.
     */
    public function closerOf(int $opener): ?int
    {
        return $this->closerOf[$opener] ?? null;
    }

    /**
     * Returns the index of the token that opens the group closed at an index, or null.
     */
    public function openerOf(int $closer): ?int
    {
        return $this->openerOf[$closer] ?? null;
    }

    /**
     * Returns the opener of the nearest group around a token (an opener or closer is judged from outside its own group),
     * or null at the top level.
     */
    public function parentOf(int $index): ?int
    {
        $parent = $this->parent[$index] ?? -1;

        return $parent >= 0 ? $parent : null;
    }

    /**
     * Returns the openers of the groups that contain the gap after a token, innermost first.
     *
     * The gap after an opener is inside the group it opens; the gap before a closer is inside the group it closes.
     *
     * @return list<int>
     */
    public function groupsAroundGap(int $index): array
    {
        $groups = [];
        $current = isset($this->closerOf[$index]) ? $index : $this->parentOf($index);
        while ($current !== null) {
            $groups[] = $current;
            $current = $this->parentOf($current);
        }

        return $groups;
    }

    /**
     * Tells whether the token at an index is exactly the single punctuation character, by token kind.
     */
    public function isChar(int $index, string $character): bool
    {
        return TokenList::isChar($this->token($index), $character);
    }

    /**
     * Tells whether the token at an index has one of the token kinds.
     *
     * @param int|list<int> $kinds
     */
    public function isKind(int $index, int|array $kinds): bool
    {
        $token = $this->token($index);

        return $token !== null && $token->is($kinds);
    }

    private function mapGroups(): void
    {
        $list = new TokenList($this->tokens);
        $stack = [];
        foreach ($this->tokens as $index => $token) {
            $isCloser = $token->id === ord(')') || $token->id === ord(']') || $token->id === ord('}');
            if ($isCloser) {
                $open = array_pop($stack);
                if ($open === null || $this->expectedCloser($open) !== $token->id) {
                    $this->balanced = false;

                    return;
                }
                $this->closerOf[$open] = $index;
                $this->openerOf[$index] = $open;
                $this->parent[$index] = $stack === [] ? -1 : $stack[array_key_last($stack)];
                continue;
            }
            $this->parent[$index] = $stack === [] ? -1 : $stack[array_key_last($stack)];
            if ($list->opensGroup($index)) {
                $stack[] = $index;
            }
        }
        if ($stack !== []) {
            $this->balanced = false;
        }
    }

    /**
     * Returns the token kind that must close the group opened at an index.
     */
    private function expectedCloser(int $open): int
    {
        $token = $this->tokens[$open];

        return match (true) {
            TokenList::isChar($token, '(') => ord(')'),
            TokenList::isChar($token, '['), $token->is(T_ATTRIBUTE) => ord(']'),
            default => ord('}'),
        };
    }
}
