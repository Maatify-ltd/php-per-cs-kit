<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\RequiredChecks;
use Maatify\PerCsKit\Token\ParsedSource;

/**
 * Production, token-based checks for the PER-CS 3.1 obligations that the upstream `@PER-CS3x0` preset does not verify
 * (the known false negatives of the supplemental baseline gaps).
 *
 * It owns these obligations, each decided from real PhpToken kinds and never from line or regular-expression scanning:
 *
 * - pipe operator spacing (section 6.2), see {@see PipeChecker};
 * - pipe placement, including a line break inside a block comment (section 6.4), see {@see PipeChecker};
 * - pipe continuation indent measured from the statement start (section 6.4), see {@see PipeChecker};
 * - the placement of anonymous class attributes and declaration (sections 8 and 12.2), see
 *   {@see AnonymousClassAttributeChecker};
 * - the opening bracket of a multi-line array after `yield from` is not on its own line (section 11), see {@see YieldFromChecker};
 * - the layout of each multi-line short array that is an array declaration (not a destructuring pattern or an index access):
 *   opening bracket, first value, one value per line, closing bracket (section 11), see {@see ArrayLayoutChecker};
 * - no `protected` member in an enum (section 9), see {@see EnumVisibilityChecker};
 * - attribute content and placement: empty parentheses, own line, blank lines, docblock order, parameters and compound blocks
 *   (sections 12.1, 12.2 and 12.3), see {@see AttributeChecker}.
 *
 * A proven breach is a Violation; a shape that cannot be decided is Unresolved; valid code yields no diagnostic. The pipe
 * operator needs PHP 8.5 to be parsed: on an older host the tokenizer already reports a PARSE_FAILURE error for such a
 * source, so this check never receives, and never accepts, a pipe it cannot see.
 */
final class SupplementalChecker
{
    /** Identifier of the required check that this class completes. */
    public const string CHECK_ID = RequiredChecks::SUPPLEMENTAL_BASELINE_GAPS;

    /**
     * Verifies several parsed sources.
     *
     * @param list<ParsedSource> $sources Parsed sources, in report order.
     *
     * @return list<Diagnostic> Findings in source order; sort with the report for the final order.
     */
    public static function verify(array $sources): array
    {
        $diagnostics = [];
        foreach ($sources as $source) {
            foreach (self::check($source) as $diagnostic) {
                $diagnostics[] = $diagnostic;
            }
        }

        return $diagnostics;
    }

    /**
     * Verifies one parsed source.
     *
     * @return list<Diagnostic>
     */
    public static function check(ParsedSource $source): array
    {
        return [
            ...PipeChecker::check($source),
            ...AnonymousClassAttributeChecker::check($source),
            ...YieldFromChecker::check($source),
            ...ArrayLayoutChecker::check($source),
            ...EnumVisibilityChecker::check($source),
            ...AttributeChecker::check($source),
        ];
    }
}
