<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\CaseFlow;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Report\RequiredChecks;
use Maatify\PerCsKit\Token\ParsedSource;

/**
 * Strategy A for PER-CS 3.1 section 5.2: the checker that owns the mechanical part of the `switch`/`case` obligation
 * that the upstream `no_break_comment` rule is disabled for (DEC-009, which carries forward DEC-008 and, through it, DEC-006's strategy).
 *
 * **What this check proves, and what it does not.** It proves, from real tokens: which switch and label own which code,
 * whether each case ends with a terminating statement, where a comment sits, that a required claim is present and is
 * either the clear canonical form or an exact reviewed unusual wording, and every contradiction, uncertainty, invalid
 * placement and unsupported structure that its closed tests can establish. It does **not** prove the meaning of free
 * prose. A comment that the tests do not flag is not certified as consistent with the claim: whether arbitrary
 * surrounding prose is clear and non-contradictory remains part of ordinary code review, and no outcome of this class
 * is a semantic conformance statement. A review record is human evidence about one occurrence; it never overrides a
 * mechanical finding.
 *
 * For every switch of a parsed source it verifies, per label:
 *
 * - **Termination.** A non-empty case ends with a terminating statement, or carries a valid fall-through claim. The
 *   final case must terminate and must carry no claim, even with a record. Nested breaks and returns are never
 *   counted for the outer case. A claim on a case that provably terminates is unresolved, not a violation.
 * - **Claims.** A claim is a single-line comment between the last code token of a case and the next label that says
 *   `no break` or a fall-through form, or that matches a claim record. Clear wording per the closed pattern is
 *   accepted; uncertain wording is a violation even with a record; unusual wording needs an exact claim record and
 *   is unresolved when its own English wording opposes a fall-through. A claim elsewhere at the top level of a case is
 *   a violation. A claim in a multi-line block comment is an unsupported form: unresolved. A recorded claim in a script
 *   the closed English tests cannot read is accepted on the record's authority alone (the central Arabic fixture), which
 *   is human semantic evidence for that occurrence, not a mechanical proof of its meaning.
 * - **Neighbors.** Comments beside a claim are examined only by the closed mechanical tests, and consecutive neighbor
 *   comments are examined as one text so that a statement wrapped across comment lines is read whole. A neighbor that
 *   names a break or a fall-through form and is uncertain, opposes, or states a break, and a neighbor that names `case`
 *   or `switch` and negates it, avoids it (`skip`, `stop`, `bypass`, `prevent`...) or asks whether control enters it, is
 *   a mechanically established contradiction that no record can override (unresolved). A neighbor that names `case` or
 *   `switch` and uses an exit verb (`return`, `exit`, `instead`...) is unresolved until an exact context record attests
 *   that one comment together with the claim. Any other neighbor is not flagged, and that is all it means: the tests
 *   found nothing, not that the prose is unrelated. A contradiction that names none of these words (for example
 *   `We must return immediately.` beside a claim) is therefore not found by this check; it is left to code review and
 *   is recorded in the evidence as a disputed pass, never as a conforming one.
 * - **Structure.** An unsupported structure in a case body (a goto label, inline HTML) is reported whatever claim the
 *   case carries, and code after an unconditional terminator is reported as unreachable and never excused by a claim.
 * - **Records.** A record binds one occurrence (source and byte offset); a record that matches two distinct
 *   occurrences (two switches on one line) is ambiguous and non-success, never an authorization of both.
 * - **Case conditions.** A case condition that spans lines, anywhere inside it, must be wrapped in one pair of
 *   parentheses; a newline that belongs to a string literal is not a line break of the layout.
 *
 * Outcomes follow DEC-009 (carried forward from DEC-008 and DEC-006): a proven violation is Violation, a genuine ambiguity or unsupported shape is
 * Unresolved, and nothing here is ever an Accept for the whole verification. {@see RequiredChecks::SWITCH_CASE_VERIFICATION}
 * is the only check this class completes, and it completes the mechanical part only.
 */
final class SwitchChecker
{
    /** Identifier of the required check that this class completes. */
    public const string CHECK_ID = RequiredChecks::SWITCH_CASE_VERIFICATION;

    /**
     * Verifies every switch of several sources and reports the review records that nothing consumed.
     *
     * @param list<ParsedSource> $sources Parsed sources, in report order.
     * @param RecordLedger $ledger Review records of the run; consumed records are marked used.
     *
     * @return list<Diagnostic> Findings in source order; sort with the report for the final order.
     */
    public static function verify(array $sources, RecordLedger $ledger): array
    {
        $diagnostics = [];
        foreach ($sources as $source) {
            foreach (self::check($source, $ledger) as $diagnostic) {
                $diagnostics[] = $diagnostic;
            }
        }
        foreach ([...$ledger->ambiguous(), ...$ledger->unused()] as $diagnostic) {
            $diagnostics[] = $diagnostic;
        }

        return $diagnostics;
    }

    /**
     * Verifies every switch of one parsed source.
     *
     * @return list<Diagnostic>
     */
    public static function check(ParsedSource $source, RecordLedger $ledger): array
    {
        $tokens = new TokenList($source->tokens);
        $diagnostics = [];
        foreach (SwitchLocator::locate($tokens) as $switch) {
            if ($switch instanceof UnsupportedStructure) {
                $diagnostics[] = self::unresolved($source->path, $switch->sourceLine, 'SWITCH_UNSUPPORTED_SYNTAX', $switch->getMessage());
                continue;
            }
            $last = count($switch->labels) - 1;
            foreach ($switch->labels as $position => $label) {
                foreach (self::label($source, $tokens, $label, $position === $last, $ledger) as $diagnostic) {
                    $diagnostics[] = $diagnostic;
                }
            }
        }

        return $diagnostics;
    }

    /**
     * Verifies one label and the body it owns.
     *
     * @return list<Diagnostic>
     */
    private static function label(ParsedSource $source, TokenList $tokens, CaseLabel $label, bool $isFinal, RecordLedger $ledger): array
    {
        $path = $source->path;
        $diagnostics = [];
        $literals = self::literals($tokens, $label->keywordIndex, $label->bodyEnd);

        if (!$label->isDefault && self::isBareMultilineCondition($tokens, $label)) {
            $diagnostics[] = self::violation($path, $label->line, 'SWITCH_CASE_CONDITION_MULTILINE', 'A case condition that spans lines must be wrapped in parentheses.');
        }

        $bodyStart = $label->bodyStart();
        $lastCode = $tokens->lastCode($bodyStart, $label->bodyEnd);
        $regionStart = $lastCode === null ? $bodyStart : $lastCode + 1;

        foreach (self::topLevelComments($tokens, $bodyStart, $regionStart) as $comment) {
            if (FallThroughWording::mentionsFallThrough(FallThroughWording::commentText($comment->text))) {
                $diagnostics[] = self::violation($path, $comment->line, 'SWITCH_CLAIM_MISPLACED', 'A fall-through claim must sit directly before the next case label.');
            }
        }

        $claims = [];
        $neighbors = [];
        $group = [];
        $candidates = 0;
        foreach (self::comments($tokens, $regionStart, $label->bodyEnd) as $comment) {
            $text = FallThroughWording::commentText($comment->text);
            if (str_contains($comment->text, "\n")) {
                if (FallThroughWording::mentionsFallThrough($text)) {
                    $candidates++;
                    $diagnostics[] = self::unresolved($path, $comment->line, 'SWITCH_UNSUPPORTED_COMMENT_FORM', 'A fall-through claim inside a multi-line block comment is an unsupported form.');
                } else {
                    $group[] = [$comment, (string) preg_replace('/\s+/', ' ', $text)];
                }
                continue;
            }
            if (!FallThroughWording::mentionsFallThrough($text) && !$ledger->hasClaim($path, $label->line, $label->text, $text, $comment->pos)) {
                $group[] = [$comment, $text];
                continue;
            }
            self::closeGroup($group, $neighbors);
            $candidates++;
            $verdict = self::judgeClaim($path, $label, $comment, $text, $literals, $ledger);
            if ($verdict instanceof Diagnostic) {
                $diagnostics[] = $verdict;
            } else {
                $claims[] = [$text, $comment->pos];
            }
        }

        self::closeGroup($group, $neighbors);
        if ($isFinal) {
            return array_merge($diagnostics, self::finalCase($path, $tokens, $label, $lastCode, $candidates));
        }

        foreach ($claims === [] ? [] : $neighbors as [$comment, $text, $members]) {
            $diagnostic = self::judgeNeighbor($path, $label, $comment, $text, $members, $claims, $literals, $ledger);
            if ($diagnostic !== null) {
                $diagnostics[] = $diagnostic;
            }
        }
        if ($lastCode === null) {
            return $diagnostics;
        }

        $termination = self::termination($path, $tokens, $bodyStart, $label->bodyEnd);
        if ($termination instanceof Diagnostic) {
            return array_merge($diagnostics, [$termination]);
        }
        if ($termination === Termination::Unreachable) {
            return array_merge($diagnostics, [self::unreachable($path, $label)]);
        }
        if ($claims !== []) {
            if ($termination === Termination::Terminates) {
                $diagnostics[] = self::unresolved($path, $label->line, 'SWITCH_CLAIM_ON_TERMINATING_CASE', 'A fall-through claim sits on a case that always terminates.');
            }

            return $diagnostics;
        }
        if ($candidates > 0) {
            return $diagnostics;
        }
        if ($termination === Termination::FallsThrough) {
            $diagnostics[] = self::violation($path, $label->line, 'SWITCH_FALLTHROUGH_UNDOCUMENTED', 'A non-empty case falls through without a fall-through comment.');
        } elseif ($termination === Termination::Unknown) {
            $diagnostics[] = self::unresolved($path, $label->line, 'SWITCH_TERMINATION_UNDECIDED', 'Whether this case terminates cannot be proven (loop, nested switch or declare as its last statement).');
        }

        return $diagnostics;
    }

    /**
     * Joins the consecutive neighbor comments collected so far into one neighbor and starts a new group.
     *
     * The joined text is used only to detect a contradiction that is wrapped across comment lines. A review record
     * attests one exact neighbor comment, so the members stay available separately.
     *
     * @param list<array{\PhpToken, string}> $group Consecutive neighbor comments; emptied.
     * @param list<array{\PhpToken, string, list<\PhpToken>}> $neighbors Joined neighbors with their member comments; appended to.
     */
    private static function closeGroup(array &$group, array &$neighbors): void
    {
        if ($group !== []) {
            $texts = array_map(static fn(array $member): string => $member[1], $group);
            $neighbors[] = [$group[0][0], implode(' ', $texts), array_map(static fn(array $member): \PhpToken => $member[0], $group)];
        }
        $group = [];
    }

    /**
     * Verifies the final label of a switch: it must terminate and carry no claim.
     *
     * @return list<Diagnostic>
     */
    private static function finalCase(string $path, TokenList $tokens, CaseLabel $label, ?int $lastCode, int $candidates): array
    {
        $diagnostics = [];
        if ($candidates > 0) {
            $diagnostics[] = self::violation($path, $label->line, 'SWITCH_CLAIM_ON_FINAL_CASE', 'The final case cannot fall through, so a fall-through claim there is invalid, even with a record.');
        }
        if ($lastCode === null) {
            return $diagnostics;
        }
        $termination = self::termination($path, $tokens, $label->bodyStart(), $label->bodyEnd);
        if ($termination instanceof Diagnostic) {
            $diagnostics[] = $termination;
        } elseif ($termination === Termination::Unreachable) {
            $diagnostics[] = self::unreachable($path, $label);
        } elseif ($termination === Termination::FallsThrough) {
            $diagnostics[] = self::violation($path, $label->line, 'SWITCH_FINAL_CASE_UNTERMINATED', 'The final non-empty case must end with a terminating statement.');
        } elseif ($termination === Termination::Unknown) {
            $diagnostics[] = self::unresolved($path, $label->line, 'SWITCH_TERMINATION_UNDECIDED', 'Whether the final case terminates cannot be proven (loop, nested switch or declare as its last statement).');
        }

        return $diagnostics;
    }

    /**
     * Judges one claim candidate. Returns null when it is a valid claim, otherwise the diagnostic.
     *
     * @param list<string> $literals
     */
    private static function judgeClaim(string $path, CaseLabel $label, \PhpToken $comment, string $text, array $literals, RecordLedger $ledger): ?Diagnostic
    {
        $judged = FallThroughWording::withoutOwnLiterals($text, $literals);
        if (FallThroughWording::isUncertain($judged)) {
            return self::violation($path, $comment->line, 'SWITCH_CLAIM_NOT_CLEAR', 'A question, uncertain or negated wording is never a clear fall-through claim, even with a record.');
        }
        if (FallThroughWording::isClear($judged)) {
            return null;
        }
        if (!$ledger->hasClaim($path, $label->line, $label->text, $text, $comment->pos)) {
            return self::violation($path, $comment->line, 'SWITCH_CLAIM_UNRECOGNIZED_WORDING', 'The fall-through wording is neither clear nor covered by an exact review record.');
        }
        if (FallThroughWording::opposes($judged)) {
            return self::unresolved($path, $comment->line, 'SWITCH_CLAIM_OPPOSES', 'The claim\'s own wording opposes a fall-through; a record cannot override that.');
        }

        return null;
    }

    /**
     * Judges one neighbor of a valid claim. Returns null when it is acceptable.
     *
     * @param list<\PhpToken> $members The consecutive comments that make up the neighbor; a record attests exactly one.
     * @param list<array{string, int}> $claims Text and byte offset of each valid claim of this case.
     * @param list<string> $literals
     */
    private static function judgeNeighbor(string $path, CaseLabel $label, \PhpToken $comment, string $text, array $members, array $claims, array $literals, RecordLedger $ledger): ?Diagnostic
    {
        $judged = FallThroughWording::withoutOwnLiterals($text, $literals);
        $contradiction = self::unresolved($path, $comment->line, 'SWITCH_CLAIM_CONTRADICTED', 'A neighboring comment contradicts the fall-through claim; no record can override a contradiction.');
        if (FallThroughWording::namesBreak($judged)) {
            if (FallThroughWording::isUncertain($judged) || FallThroughWording::opposes($judged) || FallThroughWording::declaresBreak($judged)) {
                return $contradiction;
            }
        } elseif (!FallThroughWording::namesCaseOrSwitch($judged)) {
            return null;
        } elseif (FallThroughWording::negates($judged) || FallThroughWording::avoids($judged) || (FallThroughWording::isUncertain($judged) && FallThroughWording::namesTransfer($judged))) {
            return $contradiction;
        } elseif (!FallThroughWording::opposes($judged)) {
            return null;
        }
        if (count($members) === 1) {
            foreach ($claims as [$claimText, $claimPosition]) {
                if ($ledger->hasContext($path, $label->line, $label->text, $claimText, $text, $claimPosition, $members[0]->pos)) {
                    return null;
                }
            }
        }

        return self::unresolved($path, $comment->line, 'SWITCH_CONTEXT_UNRESOLVED', 'A neighboring comment names the case boundary next to the claim; reword it or attest the pair with an exact context record.');
    }

    /**
     * Analyses termination, returning an Unresolved diagnostic when the structure cannot be analysed.
     */
    private static function termination(string $path, TokenList $tokens, int $start, int $end): Termination|Diagnostic
    {
        try {
            return TerminationAnalyzer::analyze($tokens, $start, $end);
        } catch (UnsupportedStructure $failure) {
            return self::unresolved($path, $failure->sourceLine, 'SWITCH_UNSUPPORTED_SYNTAX', $failure->getMessage());
        }
    }

    /**
     * Tells whether a case condition spans lines without being wrapped in a single pair of parentheses.
     *
     * A line break anywhere in the condition counts, nested groups included: `case foo(\n1\n):` spans lines whatever
     * its groups look like. A newline that is part of a string literal token is not a line break of the layout.
     */
    private static function isBareMultilineCondition(TokenList $tokens, CaseLabel $label): bool
    {
        $first = $tokens->firstCode($label->keywordIndex + 1, $label->colonIndex);
        $last = $tokens->lastCode($label->keywordIndex + 1, $label->colonIndex);
        if ($first === null || $last === null) {
            return false;
        }
        if (TokenList::isChar($tokens->at($first), '(') && $tokens->closer($first) === $last) {
            return false;
        }
        for ($index = $first; $index < $last; $index++) {
            $token = $tokens->at($index);
            if ($token !== null && $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]) && str_contains($token->text, "\n")) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the comment tokens in the range [$start, $end), at any depth.
     *
     * @return list<\PhpToken>
     */
    private static function comments(TokenList $tokens, int $start, int $end): array
    {
        $found = [];
        for ($index = $start; $index < $end; $index++) {
            $token = $tokens->at($index);
            if ($token !== null && $token->is([T_COMMENT, T_DOC_COMMENT])) {
                $found[] = $token;
            }
        }

        return $found;
    }

    /**
     * Returns the comment tokens of a body that are at its top level, outside nested groups and nested switches.
     *
     * @return list<\PhpToken>
     */
    private static function topLevelComments(TokenList $tokens, int $start, int $end): array
    {
        $found = [];
        for ($index = $start; $index < $end; $index++) {
            $token = $tokens->at($index);
            if ($token === null) {
                break;
            }
            if ($token->is(T_SWITCH)) {
                try {
                    $index = SwitchLocator::end($tokens, $index);
                } catch (UnsupportedStructure) {
                    return $found;
                }
                continue;
            }
            if ($tokens->opensGroup($index)) {
                $closer = $tokens->closer($index);
                if ($closer === null) {
                    return $found;
                }
                $index = $closer;
                continue;
            }
            if ($token->is([T_COMMENT, T_DOC_COMMENT])) {
                $found[] = $token;
            }
        }

        return $found;
    }

    /**
     * Returns the string literal values found in the token range, to recognise a comment that merely quotes one.
     *
     * @return list<string>
     */
    private static function literals(TokenList $tokens, int $start, int $end): array
    {
        $values = [];
        for ($index = $start; $index < $end; $index++) {
            $token = $tokens->at($index);
            if ($token === null || !$token->is(T_CONSTANT_ENCAPSED_STRING)) {
                continue;
            }
            $inner = substr($token->text, 1, -1);
            $values[] = $token->text[0] === "'" ? self::decodeSingleQuoted($inner) : self::decodeDoubleQuoted($inner);
        }

        return $values;
    }

    /**
     * Returns the value of a single-quoted literal body: only `\\'` and `\\\\` are escapes.
     */
    private static function decodeSingleQuoted(string $body): string
    {
        return str_replace(["\\'", '\\\\'], ["'", '\\'], $body);
    }

    /**
     * Returns the value of a double-quoted literal body, decoding the escape sequences PHP defines for it.
     */
    private static function decodeDoubleQuoted(string $body): string
    {
        return (string) preg_replace_callback(
            '/\\\\(?:([0-7]{1,3})|x([0-9A-Fa-f]{1,2})|u\{([0-9A-Fa-f]+)\}|(.))/s',
            static fn(array $match): string => self::decodeEscape($match),
            $body,
            -1,
            $count,
            PREG_UNMATCHED_AS_NULL,
        );
    }

    /**
     * Returns the value of one escape sequence of a double-quoted literal, or the sequence itself when it is not one.
     *
     * @param array<int|string, string|null> $match Groups of the escape pattern: octal, hexadecimal, braced code point, other character.
     */
    private static function decodeEscape(array $match): string
    {
        $whole = (string) ($match[0] ?? '');
        if (($match[1] ?? null) !== null) {
            return chr(intval($match[1], 8) & 0xFF);
        }
        if (($match[2] ?? null) !== null) {
            return chr(intval($match[2], 16) & 0xFF);
        }
        if (($match[3] ?? null) !== null) {
            return self::utf8(intval($match[3], 16)) ?? $whole;
        }

        return match ($match[4] ?? '') {
            'n' => "\n",
            'r' => "\r",
            't' => "\t",
            'v' => "\v",
            'e' => "\e",
            'f' => "\f",
            '\\' => '\\',
            '$' => '$',
            '"' => '"',
            default => $whole,
        };
    }

    /**
     * Encodes a Unicode code point as UTF-8, or returns null for a value outside the Unicode range.
     */
    private static function utf8(int $point): ?string
    {
        return match (true) {
            $point < 0 || $point > 0x10FFFF => null,
            $point < 0x80 => chr($point),
            $point < 0x800 => chr(0xC0 | $point >> 6) . chr(0x80 | $point & 0x3F),
            $point < 0x10000 => chr(0xE0 | $point >> 12) . chr(0x80 | $point >> 6 & 0x3F) . chr(0x80 | $point & 0x3F),
            default => chr(0xF0 | $point >> 18) . chr(0x80 | $point >> 12 & 0x3F) . chr(0x80 | $point >> 6 & 0x3F) . chr(0x80 | $point & 0x3F),
        };
    }

    private static function violation(string $path, int $line, string $code, string $message): Diagnostic
    {
        return new Diagnostic(Outcome::Violation, $code, $path, $line, $message);
    }

    private static function unreachable(string $path, CaseLabel $label): Diagnostic
    {
        return self::unresolved($path, $label->line, 'SWITCH_UNREACHABLE_CODE', 'A terminating statement is followed by code that can never run; a claim cannot excuse it.');
    }

    private static function unresolved(string $path, int $line, string $code, string $message): Diagnostic
    {
        return new Diagnostic(Outcome::Unresolved, $code, $path, $line, $message);
    }
}
