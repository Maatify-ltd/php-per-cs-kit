<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

use Maatify\PerCsKit\CaseFlow\TokenList;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Token\ParsedSource;

/**
 * Verifies the opening bracket of a multi-line array literal that is the operand of `yield from` (PER-CS 3.1 section 11).
 *
 * Section 11: "Array declarations MAY be split across multiple lines ... When an array declaration is split across multiple
 * lines, the opening bracket MUST NOT be placed on its own line." The standard has no separate `yield from` sentence, so
 * the obligation proven here is this one, applied where the preset misses it: after `yield from` the opening bracket of a
 * multi-line literal sits on its own line when only whitespace precedes it on its line (the canonical invalid fixture puts
 * it on the line after `yield from`).
 *
 * The operand is an array literal when its first meaningful token is `[`, or `array` followed by `(` (the long form is not
 * conforming syntax anyway; it is treated alike so that it cannot hide the same placement). The array is multi-line when its
 * closing token starts on a later line than its opening token. Violation `YIELD_FROM_ARRAY_OPENER_OWN_LINE` when the
 * opening token begins its line.
 *
 * Not applicable, so nothing is reported: a single-line array literal wherever it sits (an array that is not split across
 * lines has no opening bracket rule), an opener that shares its line with the end of a preceding block comment (the bracket is
 * not on its own line), and every operand that is not an array literal (a call, a variable, a
 * parenthesized array): this check does not examine them, which is not a statement that their layout is valid.
 *
 * Unresolved `YIELD_FROM_UNSUPPORTED` for a missing operand or an array literal that is not closed (neither occurs in a
 * source that parsed).
 */
final class YieldFromChecker
{
    /**
     * Verifies every `yield from` of one parsed source.
     *
     * @return list<Diagnostic>
     */
    public static function check(ParsedSource $source): array
    {
        $tokens = new TokenList($source->tokens);
        $diagnostics = [];
        for ($index = 0; $index < $tokens->count(); $index++) {
            $keyword = $tokens->at($index);
            if ($keyword === null || !$keyword->is(T_YIELD_FROM)) {
                continue;
            }
            $diagnostic = self::operand($source, $tokens, $keyword, $index);
            if ($diagnostic !== null) {
                $diagnostics[] = $diagnostic;
            }
        }

        return $diagnostics;
    }

    /**
     * Verifies the operand of one `yield from`.
     */
    private static function operand(ParsedSource $source, TokenList $tokens, \PhpToken $keyword, int $index): ?Diagnostic
    {
        $open = $tokens->firstCode($index + 1, $tokens->count());
        $opener = $open === null ? null : $tokens->at($open);
        if ($open === null || $opener === null) {
            return self::diagnostic(Outcome::Unresolved, 'YIELD_FROM_UNSUPPORTED', $source, $keyword->line, '`yield from` has no operand.');
        }
        $group = $open;
        if ($opener->is(T_ARRAY)) {
            $paren = $tokens->firstCode($open + 1, $tokens->count());
            if ($paren === null || !TokenList::isChar($tokens->at($paren), '(')) {
                return null;
            }
            $group = $paren;
        } elseif (!TokenList::isChar($opener, '[')) {
            return null;
        }
        $close = $tokens->closer($group);
        $closer = $close === null ? null : $tokens->at($close);
        if ($closer === null) {
            return self::diagnostic(Outcome::Unresolved, 'YIELD_FROM_UNSUPPORTED', $source, $opener->line, 'The array literal after `yield from` is not closed.');
        }
        if ($closer->line <= $opener->line) {
            return null;
        }
        $before = $tokens->at($open - 1);
        if ($before === null || !$before->is(T_WHITESPACE) || !str_contains($before->text, "\n")) {
            return null;
        }

        return self::diagnostic(Outcome::Violation, 'YIELD_FROM_ARRAY_OPENER_OWN_LINE', $source, $opener->line, 'The opening bracket of a multi-line array must not be placed on its own line (PER-CS 3.1 section 11).');
    }

    private static function diagnostic(Outcome $outcome, string $code, ParsedSource $source, int $line, string $message): Diagnostic
    {
        return new Diagnostic($outcome, $code, $source->path, $line, $message);
    }
}
