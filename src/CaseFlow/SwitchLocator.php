<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\CaseFlow;

/**
 * Locates every `switch` statement of a token stream and the labels that each one owns.
 *
 * Ownership comes from structure, not from text: the body of a switch is the matched brace group or, in the
 * alternative syntax, the range up to its own `endswitch`; a label belongs to the innermost switch that contains it,
 * because nested groups and nested switches are skipped whole while scanning. `case` inside an enum, `default` and
 * the arms of a `match`, strings, comments and heredocs therefore never become labels. The colon that ends a
 * `case` label is found with ternary awareness (`case $a ? 1 : 2:`).
 */
final class SwitchLocator
{
    /**
     * Locates every switch in the stream, outer switches before the switches nested in them.
     *
     * A switch that cannot be delimited with certainty is returned as the {@see UnsupportedStructure} that explains
     * why, so that one malformed switch never hides the others.
     *
     * @return list<SwitchStatement|UnsupportedStructure>
     */
    public static function locate(TokenList $tokens): array
    {
        $found = [];
        for ($index = 0; $index < $tokens->count(); $index++) {
            $token = $tokens->at($index);
            if ($token === null || !$token->is(T_SWITCH)) {
                continue;
            }
            try {
                $found[] = self::parse($tokens, $index);
            } catch (UnsupportedStructure $failure) {
                $found[] = $failure;
            }
        }

        return $found;
    }

    /**
     * Returns the index of the token that ends the switch started at an index (closing brace or `endswitch`).
     *
     * @throws UnsupportedStructure When the switch is not well formed.
     */
    public static function end(TokenList $tokens, int $switchIndex): int
    {
        return self::bounds($tokens, $switchIndex)[1];
    }

    /**
     * @throws UnsupportedStructure
     */
    private static function parse(TokenList $tokens, int $switchIndex): SwitchStatement
    {
        [$bodyStart, $bodyEnd] = self::bounds($tokens, $switchIndex);
        $keywords = [];
        for ($index = $bodyStart + 1; $index < $bodyEnd; $index++) {
            $token = $tokens->at($index);
            if ($token === null) {
                break;
            }
            if ($token->is(T_SWITCH)) {
                $index = self::end($tokens, $index);
                continue;
            }
            if ($tokens->opensGroup($index)) {
                $closer = $tokens->closer($index);
                if ($closer === null) {
                    throw new UnsupportedStructure('An unbalanced group inside a switch body.', $token->line);
                }
                $index = $closer;
                continue;
            }
            if ($token->is(T_CASE) || ($token->is(T_DEFAULT) && self::endsLabel($tokens, $index, $bodyEnd))) {
                $keywords[] = $index;
            }
        }

        $labels = [];
        foreach ($keywords as $position => $keyword) {
            $next = $keywords[$position + 1] ?? $bodyEnd;
            $labels[] = self::label($tokens, $keyword, $next, $bodyEnd);
        }

        return new SwitchStatement($switchIndex, $bodyEnd, $labels);
    }

    /**
     * Returns the index of the body opener and of the body end for the switch started at an index.
     *
     * @return array{int, int}
     *
     * @throws UnsupportedStructure
     */
    private static function bounds(TokenList $tokens, int $switchIndex): array
    {
        $line = $tokens->at($switchIndex)->line ?? 0;
        $open = $tokens->firstCode($switchIndex + 1, $tokens->count());
        $conditionEnd = $open === null ? null : $tokens->closer($open);
        if ($open === null || $conditionEnd === null || !TokenList::isChar($tokens->at($open), '(')) {
            throw new UnsupportedStructure('A switch without a parenthesised subject.', $line);
        }
        $bodyOpen = $tokens->firstCode($conditionEnd + 1, $tokens->count());
        $opener = $bodyOpen === null ? null : $tokens->at($bodyOpen);
        if ($bodyOpen === null || $opener === null) {
            throw new UnsupportedStructure('A switch without a body.', $line);
        }
        if (TokenList::isChar($opener, '{')) {
            $close = $tokens->closer($bodyOpen);
            if ($close === null) {
                throw new UnsupportedStructure('A switch body that is never closed.', $line);
            }

            return [$bodyOpen, $close];
        }
        if (!TokenList::isChar($opener, ':')) {
            throw new UnsupportedStructure('A switch body that starts with neither a brace nor a colon.', $line);
        }
        for ($index = $bodyOpen + 1; $index < $tokens->count(); $index++) {
            $token = $tokens->at($index);
            if ($token === null) {
                break;
            }
            if ($token->is(T_ENDSWITCH)) {
                return [$bodyOpen, $index];
            }
            if ($token->is(T_SWITCH)) {
                $index = self::end($tokens, $index);
                continue;
            }
            if ($tokens->opensGroup($index)) {
                $closer = $tokens->closer($index);
                if ($closer === null) {
                    throw new UnsupportedStructure('An unbalanced group inside a switch body.', $line);
                }
                $index = $closer;
            }
        }

        throw new UnsupportedStructure('An alternative-syntax switch without endswitch.', $line);
    }

    /**
     * Tells whether the `default` at an index is a label, that is followed by a colon or a legacy semicolon.
     */
    private static function endsLabel(TokenList $tokens, int $index, int $limit): bool
    {
        $next = $tokens->firstCode($index + 1, $limit);
        $token = $next === null ? null : $tokens->at($next);

        return $token !== null && (TokenList::isChar($token, ':') || TokenList::isChar($token, ';'));
    }

    /**
     * Builds the label that starts at a keyword index.
     *
     * @throws UnsupportedStructure When the colon that ends the label cannot be found.
     */
    private static function label(TokenList $tokens, int $keyword, int $next, int $bodyEnd): CaseLabel
    {
        $keywordToken = $tokens->at($keyword);
        $line = $keywordToken->line ?? 0;
        $isDefault = $keywordToken !== null && $keywordToken->is(T_DEFAULT);

        $pending = 0;
        $colon = null;
        for ($index = $keyword + 1; $index < $bodyEnd; $index++) {
            $token = $tokens->at($index);
            if ($token === null) {
                break;
            }
            if ($tokens->opensGroup($index)) {
                $closer = $tokens->closer($index);
                if ($closer === null) {
                    throw new UnsupportedStructure('An unbalanced group inside a case label.', $line);
                }
                $index = $closer;
                continue;
            }
            if (TokenList::isChar($token, '?')) {
                $pending++;
            } elseif (TokenList::isChar($token, ':') && $pending > 0) {
                $pending--;
            } elseif (TokenList::isChar($token, ':') || TokenList::isChar($token, ';')) {
                $colon = $index;
                break;
            }
        }
        if ($colon === null) {
            throw new UnsupportedStructure('A case label without a terminating colon.', $line);
        }

        $text = '';
        for ($index = $keyword; $index <= $colon; $index++) {
            $token = $tokens->at($index);
            $text .= $token === null ? '' : ($token->is(T_WHITESPACE) ? ' ' : $token->text);
        }

        return new CaseLabel($keyword, $colon, $next, $isDefault, $text, $line);
    }
}
