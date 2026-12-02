<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

use Maatify\PerCsKit\CaseFlow\TokenList;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Token\ParsedSource;

/**
 * Verifies the placement of an array literal after `yield from` (PER-CS 3.1 section 11, canonical fixtures
 * `array-yield-from-valid` and `array-yield-from-invalid`).
 *
 * The operand of `yield from` is an array literal when its first meaningful token is `[`, or `array` followed by `(`.
 * When that literal is multi-line (its closing token starts on a later line than its opening token) it must open on the
 * line where `yield from` ends: otherwise `YIELD_FROM_ARRAY_NEXT_LINE` is a violation. Comments between `from` and the
 * opening token count as the same trivia: a line break inside them is a line break.
 *
 * Unresolved: `YIELD_FROM_ARRAY_PLACEMENT_UNDECIDED` for a single-line array literal that starts on a later line (the
 * canonical fixtures only decide the multi-line case), and `YIELD_FROM_UNSUPPORTED` for an operand that is missing or
 * whose literal is not closed.
 *
 * Not proven: an operand that is not an array literal (a call, a variable, a parenthesized array) is not examined, and
 * neither are the indentation or the layout inside the array, which the formatter owns.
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
        $keywordEnd = $keyword->line + substr_count($keyword->text, "\n");
        if ($opener->line <= $keywordEnd) {
            return null;
        }
        if ($closer->line > $opener->line) {
            return self::diagnostic(Outcome::Violation, 'YIELD_FROM_ARRAY_NEXT_LINE', $source, $opener->line, 'A multi-line array after `yield from` must open on the line of `yield from` (PER-CS 3.1 section 11).');
        }

        return self::diagnostic(Outcome::Unresolved, 'YIELD_FROM_ARRAY_PLACEMENT_UNDECIDED', $source, $opener->line, 'A single-line array literal starts on a line after `yield from`; the canonical fixtures decide only the multi-line case.');
    }

    private static function diagnostic(Outcome $outcome, string $code, ParsedSource $source, int $line, string $message): Diagnostic
    {
        return new Diagnostic($outcome, $code, $source->path, $line, $message);
    }
}
