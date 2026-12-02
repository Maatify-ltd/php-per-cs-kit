<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Token;

/**
 * The complete PhpToken stream of one source file, parsed with the engine's own parser.
 *
 * The stream is lossless: concatenating the token text reproduces the source bytes exactly. Syntax that the running
 * PHP version cannot parse never produces an instance; see {@see SourceTokenizer}.
 */
final readonly class ParsedSource
{
    /**
     * @param string $path Repository-relative path of the source.
     * @param list<\PhpToken> $tokens Every token in source order, whitespace included.
     */
    public function __construct(public string $path, public array $tokens) {}

    /**
     * Returns the tokens that carry meaning: every token except plain whitespace.
     *
     * Comments, string and heredoc bodies, inline HTML and open and close tags are significant because their bytes
     * are part of the program; only T_WHITESPACE is dropped.
     *
     * @return list<\PhpToken>
     */
    public function significantTokens(): array
    {
        return array_values(array_filter(
            $this->tokens,
            static fn(\PhpToken $token): bool => !$token->is(T_WHITESPACE),
        ));
    }
}
