<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

use Maatify\PerCsKit\CaseFlow\TokenList;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Token\ParsedSource;

/**
 * Verifies that an attribute of an anonymous class does not sit on the line of `new` (PER-CS 3.1 sections 8 and 12).
 *
 * For every `new` whose next meaningful token starts an attribute group, each consecutive group before the class
 * declaration must start on a later line than `new`. Violation `ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE` is reported per
 * offending group. A multi-line attribute and several groups on later lines are valid, and a `new` whose next token is
 * not an attribute is not examined (arguments such as `new class(#[A] fn() => 1)` are never attributes of the class).
 *
 * Unresolved `ANONYMOUS_CLASS_ATTRIBUTE_UNSUPPORTED` when an attribute group is not closed or when the groups are not
 * followed by `class` or `readonly class`.
 *
 * Not proven: the indentation of the attribute lines, one group per line, and the line of the `class` keyword. The
 * canonical fixtures state only the first of these obligations, so the rest is left to the formatter and to review.
 */
final class AnonymousClassAttributeChecker
{
    /**
     * Verifies every anonymous class attribute of one parsed source.
     *
     * @return list<Diagnostic>
     */
    public static function check(ParsedSource $source): array
    {
        $tokens = new TokenList($source->tokens);
        $diagnostics = [];
        for ($index = 0; $index < $tokens->count(); $index++) {
            $new = $tokens->at($index);
            if ($new === null || !$new->is(T_NEW)) {
                continue;
            }
            $cursor = $tokens->firstCode($index + 1, $tokens->count());
            if ($cursor === null || $tokens->at($cursor)?->is(T_ATTRIBUTE) !== true) {
                continue;
            }
            foreach (self::groups($source, $tokens, $new, $cursor) as $diagnostic) {
                $diagnostics[] = $diagnostic;
            }
        }

        return $diagnostics;
    }

    /**
     * Verifies the attribute groups that follow one `new`.
     *
     * @param int $cursor Index of the first attribute group.
     *
     * @return list<Diagnostic>
     */
    private static function groups(ParsedSource $source, TokenList $tokens, \PhpToken $new, int $cursor): array
    {
        $diagnostics = [];
        $group = $tokens->at($cursor);
        while ($group !== null && $group->is(T_ATTRIBUTE)) {
            if ($group->line <= $new->line) {
                $diagnostics[] = new Diagnostic(
                    Outcome::Violation,
                    'ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE',
                    $source->path,
                    $group->line,
                    'An attribute of an anonymous class must start on a line after `new` (PER-CS 3.1 sections 8 and 12).',
                );
            }
            $close = $tokens->closer($cursor);
            if ($close === null) {
                return [...$diagnostics, self::unsupported($source, $group->line, 'An attribute group of an anonymous class is not closed.')];
            }
            $cursor = $tokens->firstCode($close + 1, $tokens->count()) ?? $tokens->count();
            $group = $tokens->at($cursor);
        }
        if ($group !== null && $group->is(T_READONLY)) {
            $cursor = $tokens->firstCode($cursor + 1, $tokens->count()) ?? $tokens->count();
            $group = $tokens->at($cursor);
        }
        if ($group === null || !$group->is(T_CLASS)) {
            return [...$diagnostics, self::unsupported($source, $new->line, 'Attributes after `new` are not followed by an anonymous class declaration.')];
        }

        return $diagnostics;
    }

    private static function unsupported(ParsedSource $source, int $line, string $message): Diagnostic
    {
        return new Diagnostic(Outcome::Unresolved, 'ANONYMOUS_CLASS_ATTRIBUTE_UNSUPPORTED', $source->path, $line, $message);
    }
}
