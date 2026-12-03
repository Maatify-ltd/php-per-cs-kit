<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

use Maatify\PerCsKit\CaseFlow\TokenList;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Token\ParsedSource;

/**
 * Verifies that an enum declares no `protected` member (PER-CS 3.1 section 9).
 *
 * Section 9: "Non-public methods and constants MUST use private instead of protected, as enums do not support inheritance."
 * Violation `ENUM_PROTECTED_MEMBER` for every `protected` modifier that sits directly in the body of an enum. A `protected`
 * inside a method, a closure or a nested class of the enum is a member of something else and is not examined.
 *
 * Unresolved `ENUM_UNSUPPORTED` when the body of an enum does not open or close (neither occurs in a source that parsed).
 */
final class EnumVisibilityChecker
{
    /**
     * Verifies every enum of one parsed source.
     *
     * @return list<Diagnostic>
     */
    public static function check(ParsedSource $source): array
    {
        $tokens = new TokenList($source->tokens);
        $diagnostics = [];
        for ($index = 0; $index < $tokens->count(); $index++) {
            $keyword = $tokens->at($index);
            if ($keyword === null || !$keyword->is(T_ENUM)) {
                continue;
            }
            $open = self::bodyOpener($tokens, $index);
            $close = $open === null ? null : $tokens->closer($open);
            if ($open === null || $close === null) {
                $diagnostics[] = new Diagnostic(Outcome::Unresolved, 'ENUM_UNSUPPORTED', $source->path, $keyword->line, 'The body of this enum does not open or close.');

                continue;
            }
            for ($member = $open + 1; $member < $close; $member++) {
                $token = $tokens->at($member);
                if ($token === null) {
                    continue;
                }
                if ($token->is(T_PROTECTED)) {
                    $diagnostics[] = new Diagnostic(Outcome::Violation, 'ENUM_PROTECTED_MEMBER', $source->path, $token->line, 'A non-public method or constant of an enum must use private instead of protected (PER-CS 3.1 section 9).');
                } elseif ($tokens->opensGroup($member)) {
                    $end = $tokens->closer($member);
                    if ($end === null) {
                        break;
                    }
                    $member = $end;
                }
            }
            $index = $close;
        }

        return $diagnostics;
    }

    /**
     * Returns the index of the brace that opens the body of the enum declared at an index: the first brace after its keyword
     * (the name, the backing type and the `implements` list hold none).
     */
    private static function bodyOpener(TokenList $tokens, int $keyword): ?int
    {
        for ($index = $keyword + 1; $index < $tokens->count(); $index++) {
            if (TokenList::isChar($tokens->at($index), '{')) {
                return $index;
            }
            if (TokenList::isChar($tokens->at($index), ';')) {
                return null;
            }
        }

        return null;
    }
}
