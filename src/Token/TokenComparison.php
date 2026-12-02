<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Token;

/**
 * Exact non-whitespace token comparison between two sources.
 *
 * Two sources are equal when their streams, after dropping only T_WHITESPACE tokens, have the same length and the
 * same token kind and byte-exact text at every position. Nothing is normalised: whitespace inside a string, heredoc,
 * nowdoc, comment or inline HTML is part of that token's text and a change there is a difference; a join that fuses
 * two tokens (`1 . 2` into `1.2`) or that moves code into a line comment changes the token stream and is a
 * difference. A source that cannot be parsed is {@see ComparisonStatus::Unparsable}, never equal.
 */
final class TokenComparison
{
    /**
     * Compares two source texts.
     *
     * @param string $before Original source bytes.
     * @param string $after Rewritten source bytes.
     */
    public static function compare(string $before, string $after): ComparisonResult
    {
        $left = SourceTokenizer::parseContents('before', $before)->source;
        $right = SourceTokenizer::parseContents('after', $after)->source;
        if ($left === null || $right === null) {
            return new ComparisonResult(ComparisonStatus::Unparsable);
        }

        return self::compareParsed($left, $right);
    }

    /**
     * Compares two parsed sources.
     */
    public static function compareParsed(ParsedSource $before, ParsedSource $after): ComparisonResult
    {
        $left = $before->significantTokens();
        $right = $after->significantTokens();
        $common = min(count($left), count($right));

        for ($index = 0; $index < $common; $index++) {
            if ($left[$index]->id !== $right[$index]->id || $left[$index]->text !== $right[$index]->text) {
                return new ComparisonResult(
                    ComparisonStatus::Different,
                    $index,
                    self::describe($left[$index]),
                    self::describe($right[$index]),
                );
            }
        }
        if (count($left) !== count($right)) {
            return new ComparisonResult(
                ComparisonStatus::Different,
                $common,
                isset($left[$common]) ? self::describe($left[$common]) : 'end of source',
                isset($right[$common]) ? self::describe($right[$common]) : 'end of source',
            );
        }

        return new ComparisonResult(ComparisonStatus::Equal);
    }

    /**
     * Describes a token as its kind name and its exact text, with control bytes escaped.
     */
    private static function describe(\PhpToken $token): string
    {
        return $token->getTokenName() . ' ' . json_encode($token->text, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
