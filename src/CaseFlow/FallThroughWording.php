<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\CaseFlow;

/**
 * The closed, versioned wording grammar that establishes what a fall-through comment mechanically says. There is no
 * natural-language parser and no claim to understand prose: every decision is one of the fixed tests below, pinned by
 * unit tests. A text outside every test is never guessed at; it is left to the exact review record (human evidence for one
 * occurrence), reported as unresolved, or left to ordinary code review. The tests flag what they can establish; a
 * comment that none of them flags is not certified as unrelated or consistent.
 *
 * The tests, in the order a comment is judged (see DEC-009, carried forward from DEC-008):
 *
 * - {@see FallThroughWording::mentionsFallThrough()}: the comment is a claim candidate. It says `no break` or a
 *   `fall through` form.
 * - {@see FallThroughWording::isClear()}: the normative closed pattern. After trimming, lower-casing, removing the
 *   comment marker and one trailing `.` or `!`, the text is `no break`, or an optional `deliberate `, `intentional ` or
 *   `intentionally ` followed by `fall-through`, `fallthrough`, `fall through`, `falls through` or `falling through`
 *   and an optional ` intentionally` or ` on purpose`.
 * - {@see FallThroughWording::isUncertain()}: never clear, with or without a record. A leading quote, a question mark
 *   outside quoted text (ASCII, Arabic or full-width), or a marker from the closed uncertainty and negation list
 *   {@see FallThroughWording::UNCERTAINTY_PATTERN}.
 * - {@see FallThroughWording::opposes()}: the closed opposition vocabulary of the claim language
 *   {@see FallThroughWording::OPPOSITION_PATTERN}. A recorded claim whose own wording opposes a fall-through, or a
 *   neighbor that opposes it, is a known contradiction that no record can override.
 * - {@see FallThroughWording::namesBreak()} and {@see FallThroughWording::namesCaseOrSwitch()}: the comment names the
 *   construct itself. A neighbor that names `break` or a fall-through form is judged in full; a neighbor that names
 *   only `case` or `switch` is judged mechanically: a negation, an avoidance verb ({@see FallThroughWording::avoids()}) or
 *   a question about entering the case is a contradiction that no record can override, and only an exit verb such as
 *   `return` or `instead` leaves the neighbor unresolved until an exact context record attests it. An unrelated question
 *   about "the next case" stays ordinary; a comment that names none of
 *   them is not flagged and needs no record, whatever other control-flow words it contains; that is the absence of a
 *   finding, not a judgement that the prose is unrelated.
 * - {@see FallThroughWording::negates()}: the explicit negators, a subset of the opposition vocabulary.
 * - {@see FallThroughWording::avoids()}: the verbs that say the next case is skipped, stopped or kept from running, the
 *   other part of the explicit contradiction of a neighbor that names `case` or `switch`.
 * - {@see FallThroughWording::namesTransfer()}: the closed set of verbs that ask whether control enters or continues
 *   into another case. A neighbor that names `case` or `switch`, is uncertain and uses one of them is a question about
 *   the fall-through itself, a known contradiction of a clear claim.
 *
 * The three lists are fixed constants, not a growing vocabulary: nothing is added from donor checkers or from corpus
 * results, and wording outside them is decided by the exact record, never by a new keyword.
 */
final class FallThroughWording
{
    /** Closed uncertainty and negation markers, English and Arabic. */
    public const string UNCERTAINTY_PATTERN = '/(?<![a-z])(?:maybe|perhaps|possibly|probably|might|could|unsure|unclear|not sure|todo|fixme|do not|don.t|never|shouldn.t|should not|unintentional)(?![a-z])|ربما|لعل|غير متأكد/u';

    /** Closed negation vocabulary: an explicit negation, a subset of the opposition vocabulary. */
    public const string NEGATION_PATTERN = '/(?<![a-z])(?:will not|won.t|cannot|can.t|must not|do not|don.t|never|no(?! break)|not|without)(?![a-z])/u';

    /** Closed opposition vocabulary of the claim language: negation plus avoidance and exit verbs. */
    public const string OPPOSITION_PATTERN = '/(?<![a-z])(?:skip|skips|skipped|prevent|prevents|stop|halt|abort|bypass|exit|return|will not|won.t|cannot|can.t|must not|do not|don.t|never|no(?! break)|not|without|instead|but|however)(?![a-z])|from running/u';

    /** Verbs that state that the next case is avoided, skipped or kept from running: an explicit contradiction of a claim. */
    public const string AVOIDANCE_PATTERN = '/(?<![a-z])(?:skip|skips|skipped|prevent|prevents|stop|halt|abort|bypass)(?![a-z])|from running/u';

    /** The claim's own vocabulary: a break or a fall-through form. */
    public const string BREAK_PATTERN = '/(?<![a-z])(?:break|breaks|fall(?:s|ing)?[- ]?through|fallthrough)(?![a-z])/u';

    /** Verbs that ask whether control enters or continues into another case. */
    public const string TRANSFER_PATTERN = '/(?<![a-z])(?:enter|enters|entering|execute|executes|executing|run|runs|reach|reaches|proceed|proceeds|continue|continues|fall|falls|falling)(?![a-z])/u';

    /** The construct's own nouns. */
    public const string CASE_PATTERN = '/(?<![a-z])(?:case|cases|switch)(?![a-z])/u';

    /**
     * Returns the text of a comment token without its marker, trimmed.
     */
    public static function commentText(string $comment): string
    {
        $text = trim($comment);
        if (str_starts_with($text, '/*')) {
            $text = (string) preg_replace('/^\/\*+/', '', $text);
            $text = (string) preg_replace('/\*+\/$/', '', $text);
        } else {
            $text = (string) preg_replace('/^(?:\/\/|#)/', '', $text);
        }

        return trim($text);
    }

    /**
     * Tells whether a comment text is a claim candidate: `no break` or a fall-through form.
     */
    public static function mentionsFallThrough(string $text): bool
    {
        return preg_match('/no break|fall(?:s|ing)?[- ]?through/ui', $text) === 1;
    }

    /**
     * Tells whether a comment text is a clear fall-through claim under the normative closed pattern.
     */
    public static function isClear(string $text): bool
    {
        $normalized = rtrim(strtolower(trim($text)), ".! \t");
        if ($normalized === 'no break') {
            return true;
        }

        return preg_match('/^(?:deliberate |intentional |intentionally )?(?:fall[- ]?through|falls through|falling through)(?: intentionally| on purpose)?$/', $normalized) === 1;
    }

    /**
     * Tells whether a comment text is uncertain, a question or negated, which no record can make clear.
     */
    public static function isUncertain(string $text): bool
    {
        $trimmed = trim($text);
        if (preg_match('/^["\'“]/u', $trimmed) === 1) {
            return true;
        }
        $unquoted = (string) preg_replace(['/“[^”]*”/u', '/"[^"]*"/', "/'[^']*'/"], '', $trimmed);
        if (preg_match('/[?؟？]/u', $unquoted) === 1) {
            return true;
        }

        return preg_match(self::UNCERTAINTY_PATTERN, strtolower($unquoted)) === 1;
    }

    /**
     * Tells whether a comment text uses the closed negation vocabulary (the idiom `no break` is not a negation).
     */
    public static function negates(string $text): bool
    {
        return preg_match(self::NEGATION_PATTERN, strtolower($text)) === 1;
    }

    /**
     * Tells whether a comment text uses the closed opposition vocabulary.
     */
    public static function opposes(string $text): bool
    {
        return preg_match(self::OPPOSITION_PATTERN, strtolower($text)) === 1;
    }

    /**
     * Tells whether a comment text uses a verb that states that control avoids or skips a case.
     */
    public static function avoids(string $text): bool
    {
        return preg_match(self::AVOIDANCE_PATTERN, strtolower($text)) === 1;
    }

    /**
     * Tells whether a comment text names a break or a fall-through form.
     */
    public static function namesBreak(string $text): bool
    {
        return preg_match(self::BREAK_PATTERN, strtolower($text)) === 1;
    }

    /**
     * Tells whether a comment text uses a verb that asks whether control enters or continues into another case.
     */
    public static function namesTransfer(string $text): bool
    {
        return preg_match(self::TRANSFER_PATTERN, strtolower($text)) === 1;
    }

    /**
     * Tells whether a comment text names `case` or `switch`.
     */
    public static function namesCaseOrSwitch(string $text): bool
    {
        return preg_match(self::CASE_PATTERN, strtolower($text)) === 1;
    }

    /**
     * Tells whether a comment text states a break as a fact (`break` not preceded by `no`), which contradicts a claim.
     */
    public static function declaresBreak(string $text): bool
    {
        return preg_match('/(?<!no )(?<![a-z])breaks?(?![a-z])/', strtolower($text)) === 1;
    }

    /**
     * Removes quoted text that equals one of the case's own string literals, so that quoting a literal is not read as
     * making a statement. Text that is nothing but a quotation is kept and judged as written.
     *
     * @param list<string> $literals String literal values found in the case.
     */
    public static function withoutOwnLiterals(string $text, array $literals): string
    {
        if ($literals === []) {
            return $text;
        }
        $result = (string) preg_replace_callback(
            '/“([^”]*)”|"([^"]*)"|\'([^\']*)\'/u',
            static function (array $match) use ($literals): string {
                $inner = trim($match[1] !== '' ? $match[1] : ($match[2] ?? '') . ($match[3] ?? ''));

                return in_array($inner, $literals, true) ? '' : $match[0];
            },
            $text,
        );
        $rest = (string) preg_replace('/[\s.,:;!?()\-]/u', '', $result);

        return $rest === '' ? $text : $result;
    }
}
