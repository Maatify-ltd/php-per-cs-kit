<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

use Maatify\PerCsKit\CaseFlow\TokenList;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Token\ParsedSource;

/**
 * Verifies the attribute rules that the preset does not (PER-CS 3.1 sections 12.1, 12.2 and 12.3).
 *
 * Section 12.1: "If an attribute has no arguments, the () MUST be omitted."
 * - `ATTRIBUTE_EMPTY_PARENTHESES`: an attribute whose argument list holds nothing.
 *
 * Section 12.2: "Attributes on classes, methods, functions, constants and properties MUST be placed on their own line,
 * immediately prior to the structure being described." and "There MUST NOT be any blank lines between the docblock and
 * attributes, or the attributes and the structure." The docblock "MUST come first, followed by any attributes". "For
 * attributes on parameters, if the parameter list is presented on a single line, the attribute MUST be placed inline with the
 * parameter it describes, separated by a single space. If the parameter list is split into multiple lines for any reason, the
 * attribute MUST be placed on its own line prior to the parameter, indented the same as the parameter."
 * - `ATTRIBUTE_NOT_OWN_LINE`: a block of a structure shares its line with code or a comment. For the attributes of an
 *   anonymous class (whose placement after `new` is owned by {@see AnonymousClassAttributeChecker}) it is reported only when a
 *   comment shares the line, so that the same breach is not reported twice.
 * - `ATTRIBUTE_BLANK_LINE`: a blank line between a docblock and the first block, between two blocks, or between the last block
 *   and the structure.
 * - `ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE`: a docblock after the first attribute block: between two blocks or between the last block and the structure.
 * - `ATTRIBUTE_PARAMETER_INLINE_SPACING`: in a parameter list on one line, the block is not followed by exactly one space.
 * - `ATTRIBUTE_PARAMETER_NOT_OWN_LINE`: in a parameter list split across lines, the block shares its line with other tokens.
 * - `ATTRIBUTE_PARAMETER_INDENT`: in a split list, the parameter does not have the indentation of its attribute.
 *
 * Section 12.3: "If multiple attributes are placed in the same attribute block, they MUST be separated by a comma with a space
 * following but no space preceding. If the attribute list is split into multiple lines for any reason, then the attributes MUST
 * be placed in separate attribute blocks." and "If an attribute's argument list is split into multiple lines for any reason,
 * then the attribute MUST be the only one in its attribute block."
 * - `ATTRIBUTE_COMMA_SPACING`: a comma between two attributes of one block is not followed by exactly one space or is preceded
 *   by one.
 * - `ATTRIBUTE_LIST_SPLIT_IN_BLOCK`: the attributes of one block start on different lines.
 * - `ATTRIBUTE_SPLIT_ARGUMENTS_NOT_ALONE`: an attribute with a multi-line argument list shares its block with another.
 *
 * Unresolved `ATTRIBUTE_INDENT_UNDECIDED`: the line of a parameter or its attribute begins inside a multi-line comment or string.
 * `ATTRIBUTE_UNSUPPORTED`: a block that does not close.
 *
 * Closures and arrow functions are functions (section 12.2 names "functions"): the attribute block of one is placed like that of any
 * function, in every context (a statement, an argument, an element, an assignment, a `return`, an operand of `??` or of a ternary).
 * Where the preset moves an operator to the start of the continuation line the block can still be on its own line inside
 * parentheses (`$f = (` newline `#[A]` newline `function ...`), which the preset leaves as it is. The parameter list of a function,
 * method, closure or arrow function is found structurally (`function` or `fn`, past the by-reference mark and the name), never
 * from a plain `&`.
 *
 * Not examined, not claimed: the layout of an attribute's own arguments (the rules of multi-line calls) and spacing inside `#[`
 * and before `]` (the preset's).
 */
final class AttributeChecker
{
    /**
     * Verifies every attribute block of one parsed source.
     *
     * @return list<Diagnostic>
     */
    public static function check(ParsedSource $source): array
    {
        $tokens = new TokenList($source->tokens);
        $lines = SourceLines::of($source);
        $diagnostics = [];
        $seen = [];
        for ($index = 0; $index < $tokens->count(); $index++) {
            $first = $tokens->at($index);
            if ($first === null || !$first->is(T_ATTRIBUTE) || isset($seen[$index])) {
                continue;
            }
            $blocks = [];
            $cursor = $index;
            while ($cursor !== null && $tokens->at($cursor)?->is(T_ATTRIBUTE) === true) {
                $close = $tokens->closer($cursor);
                if ($close === null) {
                    // After `new` the unclosed block is already reported by the anonymous class check.
                    $beforeRun = $tokens->lastCode(0, $index);
                    if ($beforeRun === null || $tokens->at($beforeRun)?->is(T_NEW) !== true) {
                        $diagnostics[] = self::diagnostic(Outcome::Unresolved, 'ATTRIBUTE_UNSUPPORTED', $source, self::lineAt($tokens, $cursor, $first->line), 'An attribute block is not closed.');
                    }

                    break;
                }
                $blocks[] = [$cursor, $close];
                $seen[$cursor] = true;
                $cursor = $tokens->firstCode($close + 1, $tokens->count());
            }
            foreach ($blocks as [$open, $close]) {
                foreach (self::content($source, $tokens, $open, $close) as $diagnostic) {
                    $diagnostics[] = $diagnostic;
                }
            }
            foreach (self::placement($source, $tokens, $lines, $blocks, $cursor) as $diagnostic) {
                $diagnostics[] = $diagnostic;
            }
        }

        return $diagnostics;
    }

    /**
     * Verifies the content of one block: empty argument lists and the separation of several attributes (sections 12.1 and 12.3).
     *
     * @return list<Diagnostic>
     */
    private static function content(ParsedSource $source, TokenList $tokens, int $open, int $close): array
    {
        $diagnostics = [];
        // Attributes of the block: first token, last token and the comma that follows each.
        $attributes = [];
        $first = null;
        $last = 0;
        for ($index = $open + 1; $index < $close; $index++) {
            if ($tokens->isTrivia($index)) {
                continue;
            }
            if (TokenList::isChar($tokens->at($index), ',')) {
                if ($first !== null) {
                    $attributes[] = [$first, $last, $index];
                }
                $first = null;
                $last = 0;

                continue;
            }
            $first ??= $index;
            $last = $index;
            if ($tokens->opensGroup($index)) {
                $end = $tokens->closer($index);
                if ($end === null) {
                    return [self::diagnostic(Outcome::Unresolved, 'ATTRIBUTE_UNSUPPORTED', $source, $tokens->at($open)->line ?? 0, 'The nesting inside an attribute block cannot be established.')];
                }
                $last = $end;
                $index = $end;
            }
        }
        if ($first !== null) {
            $attributes[] = [$first, $last, null];
        }
        foreach ($attributes as [$start, $end, $comma]) {
            $startToken = $tokens->at($start);
            $endToken = $tokens->at($end);
            if ($startToken === null || $endToken === null) {
                continue;
            }
            if (TokenList::isChar($endToken, ')')) {
                $parenOpen = self::openerOf($tokens, $end);
                if ($parenOpen !== null && $parenOpen > $start && $tokens->firstCode($parenOpen + 1, $end) === null) {
                    $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_EMPTY_PARENTHESES', $source, $endToken->line, 'An attribute without arguments must omit its parentheses (PER-CS 3.1 section 12.1).');
                }
            }
            if ($comma !== null && $comma < $close) {
                $next = $tokens->firstCode($comma + 1, $close);
                if ($next !== null) {
                    $before = $tokens->at($comma - 1);
                    $after = $tokens->at($comma + 1);
                    $spaced = $after !== null && $after->is(T_WHITESPACE) && $after->text === ' ';
                    $lineBreak = $after !== null && $after->is(T_WHITESPACE) && str_contains($after->text, "\n");
                    if (($before !== null && $before->is(T_WHITESPACE)) || (!$spaced && !$lineBreak)) {
                        $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_COMMA_SPACING', $source, $tokens->at($comma)->line ?? 0, 'Attributes in one block must be separated by a comma with one space following and none preceding (PER-CS 3.1 section 12.3).');
                    }
                }
            }
        }
        if (count($attributes) > 1) {
            $startLines = [];
            foreach ($attributes as [$start, $end]) {
                $startLines[] = $tokens->at($start)->line ?? 0;
                if (($tokens->at($start)->line ?? 0) !== self::endLine($tokens->at($end))) {
                    $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_SPLIT_ARGUMENTS_NOT_ALONE', $source, $tokens->at($start)->line ?? 0, 'An attribute whose argument list is split across lines must be the only one in its attribute block (PER-CS 3.1 section 12.3).');
                }
            }
            if (count(array_unique($startLines)) > 1) {
                $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_LIST_SPLIT_IN_BLOCK', $source, $tokens->at($open)->line ?? 0, 'When the attribute list is split across lines, the attributes must be placed in separate attribute blocks (PER-CS 3.1 section 12.3).');
            }
        }

        return $diagnostics;
    }

    /**
     * Verifies the placement of one run of consecutive blocks (section 12.2).
     *
     * @param list<array{int, int}> $blocks Opening and closing index of each block.
     * @param int|null $next Index of the first meaningful token after the last block.
     *
     * @return list<Diagnostic>
     */
    private static function placement(ParsedSource $source, TokenList $tokens, SourceLines $lines, array $blocks, ?int $next): array
    {
        if ($blocks === []) {
            return [];
        }
        $firstOpen = $blocks[0][0];
        $before = $tokens->lastCode(0, $firstOpen);
        $previous = $before === null ? null : $tokens->at($before);
        $kind = self::kind($tokens, $firstOpen, $previous, $next);
        if ($kind === null) {
            return [];
        }
        if ($kind === 'parameter') {
            return self::parameters($source, $tokens, $lines, $blocks, $next, $firstOpen);
        }
        $diagnostics = [];
        foreach ($blocks as [$open, $close]) {
            $line = $tokens->at($open)->line ?? 0;
            $shares = self::sharesLine($tokens, $open, $close);
            if ($shares === 'comment' || ($shares === 'code' && $kind === 'structure')) {
                $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_NOT_OWN_LINE', $source, $line, 'An attribute block must be placed on its own line (PER-CS 3.1 section 12.2).');
            }
        }
        if ($kind !== 'structure') {
            // An anonymous class: the docblock that PHP attaches to it is decided once (anonymousDocblocks), and the order and
            // adjacency rules of section 12.2 are applied to that docblock only.
            if ($before !== null) {
                foreach (self::anonymousDocblocks($source, $tokens, $blocks, $before, $firstOpen, $next) as $diagnostic) {
                    $diagnostics[] = $diagnostic;
                }
            }

            return $diagnostics;
        }
        $docblock = self::previousDocblock($tokens, $firstOpen);
        if ($docblock !== null && self::blankBetween($tokens, $docblock + 1, $firstOpen)) {
            $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_BLANK_LINE', $source, $tokens->at($firstOpen)->line ?? 0, 'There must be no blank line between a docblock and its attributes (PER-CS 3.1 section 12.2).');
        }
        for ($position = 1; $position < count($blocks); $position++) {
            if (self::blankBetween($tokens, $blocks[$position - 1][1] + 1, $blocks[$position][0])) {
                $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_BLANK_LINE', $source, $tokens->at($blocks[$position][0])->line ?? 0, 'There must be no blank line between two attribute blocks (PER-CS 3.1 section 12.2).');
            }
        }
        $lastClose = $blocks[count($blocks) - 1][1];
        $limit = $next ?? $tokens->count();
        if (self::blankBetween($tokens, $lastClose + 1, $limit)) {
            $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_BLANK_LINE', $source, $tokens->at($lastClose)->line ?? 0, 'There must be no blank line between the attributes and the structure (PER-CS 3.1 section 12.2).');
        }
        foreach (self::docblocksAfterTheFirstBlock($source, $tokens, $blocks, $limit) as $diagnostic) {
            $diagnostics[] = $diagnostic;
        }

        return $diagnostics;
    }

    /**
     * Judges the docblock that PHP attaches to an anonymous class against sections 8 and 12.2: it comes before the attributes
     * and no blank line separates it from them.
     *
     * The attachment is decided once, by following the single pending docblock of the lexer from the start of the statement to
     * the body of the class (pendingDocblocks): a docblock replaces the pending one and a `}`, `function` or `fn` takes it. The
     * docblocks pending when the body of this class is reached are the run; the last one is the owner, the others were replaced.
     * `ReflectionClass::getDocComment` returns the owner (probed on synthetic sources). Then:
     *
     * - every docblock of the run that stands between the attribute blocks, or between the last block and the class keyword, is
     *   an order violation (`ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE`), also a replaced one; a docblock that is not in the run belongs
     *   to another class or was taken, and is not judged here;
     * - an owner before `new` with a blank line between it and the first block is `ATTRIBUTE_BLANK_LINE` (an owner between `new`
     *   and the first block is an order-correct layout that the anonymous-class check judges);
     * - an owner in the constructor arguments, after the class keyword, is attached by PHP but is not necessarily the
     *   documentation of the class: it is Unresolved (`ATTRIBUTE_UNSUPPORTED`), never a guessed violation;
     * - an inline variable annotation (`@var`) as the owner documents the variable and is not judged.
     *
     * @param list<array{int, int}> $blocks
     *
     * @return list<Diagnostic>
     */
    private static function anonymousDocblocks(ParsedSource $source, TokenList $tokens, array $blocks, int $new, int $firstOpen, ?int $class): array
    {
        $body = $class === null ? null : self::classBody($tokens, $class);
        if ($class === null || $body === null) {
            return [];
        }
        $run = self::pendingDocblocks($tokens, $new, $body);
        $diagnostics = self::docblocksAfterTheFirstBlock($source, $tokens, $blocks, $class, $run);
        $owner = $run === [] ? null : $run[count($run) - 1];
        $token = $owner === null ? null : $tokens->at($owner);
        if ($owner === null || $token === null || str_contains($token->text, '@var')) {
            return $diagnostics;
        }
        if ($owner > $class) {
            $diagnostics[] = self::diagnostic(Outcome::Unresolved, 'ATTRIBUTE_UNSUPPORTED', $source, $token->line, 'A docblock in the constructor arguments is attached by PHP to this anonymous class, but it is not necessarily the documentation of the class, so its order against the attributes is not decided.');
        } elseif ($owner < $new && self::blankBetween($tokens, $owner + 1, $firstOpen)) {
            $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_BLANK_LINE', $source, $token->line, 'There must be no blank line between the docblock of an anonymous class and its attributes (PER-CS 3.1 sections 8 and 12.2).');
        }

        return $diagnostics;
    }

    /**
     * Returns the docblocks that are still pending when the body of the anonymous class created at `$new` is reached, in order.
     *
     * The start is the first token after the nearest `;`, `{`, region tag or inline HTML before `new`. The `;` and `{` are a
     * deliberate limit: PHP does not reset the docblock there, but a docblock before an earlier statement documents that
     * statement and is not attributed to a later class. From the start, a docblock is added to the list and a `}`, a `function`
     * or an `fn` empties it. A `}` also covers the body of an inner anonymous class in the constructor arguments, a `match`, a
     * closure body and an interpolation, each of which closes a brace group before the body of this class is reached.
     *
     * @return list<int>
     */
    private static function pendingDocblocks(TokenList $tokens, int $new, int $body): array
    {
        $start = 0;
        for ($index = $new - 1; $index >= 0; $index--) {
            $token = $tokens->at($index);
            if ($token === null) {
                continue;
            }
            if ($token->is([T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_CLOSE_TAG, T_INLINE_HTML]) || TokenList::isChar($token, ';') || TokenList::isChar($token, '{')) {
                $start = $index + 1;

                break;
            }
        }
        $run = [];
        for ($index = $start; $index < $body; $index++) {
            $token = $tokens->at($index);
            if ($token === null) {
                continue;
            }
            if ($token->is(T_DOC_COMMENT)) {
                $run[] = $index;
            } elseif ($token->is([T_FN, T_FUNCTION]) || TokenList::isChar($token, '}')) {
                $run = [];
            }
        }

        return $run;
    }

    /**
     * Returns the index of the body brace of the anonymous class whose `class` keyword (or the `readonly` before it) is at an
     * index: the first `{` outside the parentheses of the constructor arguments, or null when there is none.
     */
    private static function classBody(TokenList $tokens, int $class): ?int
    {
        $depth = 0;
        for ($index = $class + 1; $index < $tokens->count(); $index++) {
            $token = $tokens->at($index);
            if ($token === null) {
                continue;
            }
            if (TokenList::isChar($token, '(')) {
                $depth++;
            } elseif (TokenList::isChar($token, ')')) {
                $depth--;
            } elseif ($depth === 0 && TokenList::isChar($token, '{')) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Reports every docblock that stands after the first attribute block of a chain: between two blocks or between the last
     * block and the structure (a docblock comes first, section 12.2). A docblock before the first block is not examined here.
     *
     * @param list<array{int, int}> $blocks
     * @param list<int>|null $only When given, only the docblocks at these token indexes are reported.
     *
     * @return list<Diagnostic>
     */
    private static function docblocksAfterTheFirstBlock(ParsedSource $source, TokenList $tokens, array $blocks, int $limit, ?array $only = null): array
    {
        $gaps = [[$blocks[count($blocks) - 1][1] + 1, $limit]];
        for ($position = 1; $position < count($blocks); $position++) {
            $gaps[] = [$blocks[$position - 1][1] + 1, $blocks[$position][0]];
        }
        $diagnostics = [];
        foreach ($gaps as [$from, $to]) {
            for ($index = $from; $index < $to; $index++) {
                if ($tokens->at($index)?->is(T_DOC_COMMENT) === true && ($only === null || in_array($index, $only, true))) {
                    $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE', $source, self::lineAt($tokens, $index, 0), 'A docblock must come before the attributes, not between two attribute blocks or between them and the structure (PER-CS 3.1 section 12.2).');
                }
            }
        }

        return $diagnostics;
    }

    /**
     * Verifies the attribute blocks of one parameter (section 12.2).
     *
     * @param list<array{int, int}> $blocks
     *
     * @return list<Diagnostic>
     */
    private static function parameters(ParsedSource $source, TokenList $tokens, SourceLines $lines, array $blocks, ?int $next, int $firstOpen): array
    {
        $list = $tokens->enclosing($firstOpen);
        $listClose = $list === null ? null : $tokens->closer($list);
        $listOpen = $list === null ? null : $tokens->at($list);
        $listCloseToken = $listClose === null ? null : $tokens->at($listClose);
        if ($listOpen === null || $listCloseToken === null) {
            return [];
        }
        $diagnostics = [];
        $single = $listOpen->line === $listCloseToken->line;
        foreach ($blocks as [$open, $close]) {
            $token = $tokens->at($open);
            $after = $tokens->at($close + 1);
            if ($token === null) {
                continue;
            }
            if ($single) {
                if ($after === null || !$after->is(T_WHITESPACE) || $after->text !== ' ') {
                    $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_PARAMETER_INLINE_SPACING', $source, $token->line, 'In a parameter list on one line, an attribute must be inline, separated from the parameter by a single space (PER-CS 3.1 section 12.2).');
                }

                continue;
            }
            if (self::sharesLine($tokens, $open, $close) !== null) {
                $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_PARAMETER_NOT_OWN_LINE', $source, $token->line, 'In a parameter list split across lines, an attribute must be placed on its own line prior to the parameter (PER-CS 3.1 section 12.2).');
            }
        }
        $lastClose = $blocks[count($blocks) - 1][1];
        if ($single || $next === null) {
            return $diagnostics;
        }
        $parameter = $tokens->at($next);
        if ($parameter === null) {
            return $diagnostics;
        }
        // Blank lines: none between two blocks of the parameter and none between the last block and the parameter. A blank line
        // before the FIRST block (between the previous parameter and these attributes) is allowed by the standard and not examined.
        for ($position = 1; $position < count($blocks); $position++) {
            if (self::blankBetween($tokens, $blocks[$position - 1][1] + 1, $blocks[$position][0])) {
                $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_BLANK_LINE', $source, $tokens->at($blocks[$position][0])->line ?? 0, 'There must be no blank line between two attribute blocks of a parameter (PER-CS 3.1 section 12.2).');
            }
        }
        if (self::blankBetween($tokens, $lastClose + 1, $next)) {
            $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_BLANK_LINE', $source, $tokens->at($lastClose)->line ?? 0, 'There must be no blank line between the attributes of a parameter and the parameter (PER-CS 3.1 section 12.2).');
        }
        // Indentation: every block that is on its own line is indented like the parameter (the first block is judged against it
        // at the parameter's line, the others at their own).
        $parameterIndent = $lines->indent($parameter->line);
        foreach ($blocks as $position => [$open, $close]) {
            $token = $tokens->at($open);
            if ($token === null || self::sharesLine($tokens, $open, $close) !== null) {
                continue;
            }
            $indent = $lines->indent($token->line);
            if ($indent === null || $parameterIndent === null) {
                $diagnostics[] = self::diagnostic(Outcome::Unresolved, 'ATTRIBUTE_INDENT_UNDECIDED', $source, $position === 0 ? $parameter->line : $token->line, 'The line of this attribute or of its parameter begins inside a multi-line comment or string, so the indentation is not decided.');
            } elseif ($indent !== $parameterIndent && $parameter->line > ($tokens->at($close)->line ?? 0)) {
                $diagnostics[] = self::diagnostic(Outcome::Violation, 'ATTRIBUTE_PARAMETER_INDENT', $source, $position === 0 ? $parameter->line : $token->line, 'An attribute of a parameter must be indented the same as the parameter (PER-CS 3.1 section 12.2).');
            }
        }

        return $diagnostics;
    }

    /**
     * Returns what the run of blocks belongs to: `structure` (a class, function, method, constant, property or case, or a closure
     * or arrow function in any context), `anonymous` (the attributes of an anonymous class), `parameter`, or null for any other
     * position, which is not examined.
     */
    private static function kind(TokenList $tokens, int $firstOpen, ?\PhpToken $previous, ?int $next): ?string
    {
        if ($previous !== null && $previous->is(T_NEW)) {
            return 'anonymous';
        }
        if (self::beginsClosure($tokens, $next)) {
            // A closure and an arrow function are functions (section 12.2): the block is placed like that of any function, in
            // every context. The preset leaves the parenthesized form `$f = (` newline `#[A]` newline `function ...` newline `);`
            // as it is (shown by the real tool), so a conforming layout exists wherever a closure appears.
            return 'structure';
        }
        $list = $tokens->enclosing($firstOpen);
        if ($list !== null && !TokenList::isChar($tokens->at($list), '{')) {
            return TokenList::isChar($tokens->at($list), '(') && self::isParameterList($tokens, $list) ? 'parameter' : null;
        }
        if ($previous === null || $previous->is([T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO]) || TokenList::isChar($previous, ';')
            || TokenList::isChar($previous, '{') || TokenList::isChar($previous, '}')) {
            return 'structure';
        }

        return null;
    }

    /**
     * Tells whether the parenthesis opened at an index is the parameter list of a function, method, closure or arrow function:
     * what stands before it, past an optional return-by-reference mark and an optional name, is `function` or `fn`. The mark is
     * the engine's own token kind, which differs from a plain `&` (it is not followed by a variable).
     */
    private static function isParameterList(TokenList $tokens, int $open): bool
    {
        $index = $tokens->lastCode(0, $open);
        $token = $index === null ? null : $tokens->at($index);
        if ($index === null || $token === null) {
            return false;
        }
        if ($token->is([T_FN, T_FUNCTION])) {
            return true;
        }
        if (!$token->is([T_STRING, T_STATIC, T_ARRAY, T_LIST, T_PRINT, T_EXIT, T_ECHO]) && !self::isReference($token)) {
            return false;
        }
        if (!self::isReference($token)) {
            $index = $tokens->lastCode(0, $index);
            $token = $index === null ? null : $tokens->at($index);
        }
        if ($index !== null && $token !== null && self::isReference($token)) {
            $index = $tokens->lastCode(0, $index);
            $token = $index === null ? null : $tokens->at($index);
        }

        return $token !== null && $token->is([T_FN, T_FUNCTION]);
    }

    private static function isReference(\PhpToken $token): bool
    {
        return $token->is([T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG]) || TokenList::isChar($token, '&');
    }

    /**
     * Tells whether the token at an index begins a closure or an arrow function (optionally after `static`): `function` or `fn`
     * followed by a parameter list, with an optional return-by-reference mark but no name.
     */
    private static function beginsClosure(TokenList $tokens, ?int $index): bool
    {
        $token = $index === null ? null : $tokens->at($index);
        if ($index === null || $token === null) {
            return false;
        }
        if ($token->is(T_STATIC)) {
            $index = $tokens->firstCode($index + 1, $tokens->count());
            $token = $index === null ? null : $tokens->at($index);
            if ($index === null || $token === null) {
                return false;
            }
        }
        if (!$token->is([T_FN, T_FUNCTION])) {
            return false;
        }
        $after = $tokens->firstCode($index + 1, $tokens->count());
        $afterToken = $after === null ? null : $tokens->at($after);
        if ($afterToken !== null && self::isReference($afterToken)) {
            $after = $tokens->firstCode($after + 1, $tokens->count());
            $afterToken = $after === null ? null : $tokens->at($after);
        }

        return $afterToken !== null && TokenList::isChar($afterToken, '(');
    }

    /**
     * Returns the index of the parenthesis that the closing one at an index matches.
     */
    private static function openerOf(TokenList $tokens, int $close): ?int
    {
        $depth = 0;
        for ($cursor = $close; $cursor >= 0; $cursor--) {
            $token = $tokens->at($cursor);
            if ($token === null) {
                continue;
            }
            if (TokenList::isChar($token, ')') || TokenList::isChar($token, ']') || TokenList::isChar($token, '}')) {
                $depth++;
            } elseif ($tokens->opensGroup($cursor)) {
                $depth--;
                if ($depth === 0) {
                    return $cursor;
                }
            }
        }

        return null;
    }

    /**
     * Tells what shares the line of a block: `code`, `comment` or null when nothing does.
     */
    private static function sharesLine(TokenList $tokens, int $open, int $close): ?string
    {
        $shared = null;
        for ($index = $open - 1; $index >= 0; $index--) {
            $token = $tokens->at($index);
            if ($token === null || ($token->is(T_WHITESPACE) && str_contains($token->text, "\n")) || str_ends_with($token->text, "\n")) {
                break;
            }
            if ($token->is(T_WHITESPACE)) {
                continue;
            }
            if ($token->is([T_COMMENT, T_DOC_COMMENT])) {
                $shared ??= 'comment';

                continue;
            }

            return 'code';
        }
        for ($index = $close + 1; $index < $tokens->count(); $index++) {
            $token = $tokens->at($index);
            if ($token === null || ($token->is(T_WHITESPACE) && str_contains($token->text, "\n"))) {
                break;
            }
            if ($token->is(T_WHITESPACE)) {
                continue;
            }
            if ($token->is([T_COMMENT, T_DOC_COMMENT])) {
                $shared ??= 'comment';

                continue;
            }

            return 'code';
        }

        return $shared;
    }

    /**
     * Returns the index of the docblock that directly precedes a token (only whitespace between), or null.
     */
    private static function previousDocblock(TokenList $tokens, int $index): ?int
    {
        $cursor = $index - 1;
        while ($cursor >= 0 && $tokens->at($cursor)?->is(T_WHITESPACE) === true) {
            $cursor--;
        }

        return $cursor >= 0 && $tokens->at($cursor)?->is(T_DOC_COMMENT) === true ? $cursor : null;
    }

    /**
     * Returns the line of the token at an index, or the fallback when there is none.
     */
    private static function lineAt(TokenList $tokens, int $index, int $fallback): int
    {
        return $tokens->at($index)->line ?? $fallback;
    }

    /**
     * Tells whether a whitespace token in a half-open index range holds a blank line.
     */
    private static function blankBetween(TokenList $tokens, int $from, int $to): bool
    {
        for ($index = $from; $index < $to; $index++) {
            $token = $tokens->at($index);
            if ($token !== null && $token->is(T_WHITESPACE) && substr_count($token->text, "\n") >= 2) {
                return true;
            }
        }

        return false;
    }

    private static function endLine(?\PhpToken $token): int
    {
        return $token === null ? 0 : $token->line + substr_count($token->text, "\n");
    }

    private static function diagnostic(Outcome $outcome, string $code, ParsedSource $source, int $line, string $message): Diagnostic
    {
        return new Diagnostic($outcome, $code, $source->path, $line, $message);
    }
}
