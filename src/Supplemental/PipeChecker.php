<?php

declare(strict_types=1);

namespace Maatify\PerCsKit\Supplemental;

use Maatify\PerCsKit\CaseFlow\TokenList;
use Maatify\PerCsKit\Report\Diagnostic;
use Maatify\PerCsKit\Report\Outcome;
use Maatify\PerCsKit\Token\ParsedSource;

/**
 * Verifies the pipe operator `|>` obligations of PER-CS 3.1 sections 6.2 and 6.4 that the `@PER-CS3x0` preset does not.
 *
 * Every pipe is a real `T_PIPE` token, so a `|>` inside a string, a heredoc or a comment is never a pipe. `T_PIPE` exists
 * only on PHP 8.5 and newer; on an older host no source containing a pipe can be parsed (the tokenizer reports it), so
 * this check finds nothing to examine there and never turns that into an accept: the host limit is reported by the
 * tokenizer's PARSE_FAILURE error.
 *
 * Violations, each decided from token kinds and the exact trivia text around the operator:
 *
 * - `PIPE_SPACING` (6.2, "preceded and followed by at least one space"): the token directly before or after the operator
 *   is not whitespace. The number of spaces is not checked.
 * - `PIPE_LEADING_PLACEMENT` (6.4, "the operator MUST be placed at the beginning of the new line"): a line break lies between
 *   the left operand and the operator, including a line break inside a block comment, but the operator does not begin its line.
 * - `PIPE_TRAILING_PLACEMENT` (6.4): a line break lies between the operator and its right operand.
 * - `PIPE_CONTINUATION_INDENT` (6.4, "each subsequent line is indented once"): an operator that begins its line is not
 *   indented exactly four spaces beyond the line on which its expression begins ({@see PipeExpressionStart}), never beyond the
 *   last line of a multi-line left operand.
 *
 * Unresolved, never accepted and never a violation: `PIPE_INDENT_UNDECIDED` when the line on which the expression begins
 * starts inside a multi-line string or comment (its indentation is not layout), and `PIPE_UNBALANCED_STRUCTURE` when the
 * nesting of the stream, or the owner of a brace group before the pipe, does not allow the expression start to be found.
 *
 * Not proven: how many spaces separate an operator from its neighbors on one line, whether the operators of one chain are
 * consistently placed (an inline `|>` after a leading one is accepted), and the layout of the right operand.
 */
final class PipeChecker
{
    private const string INDENT_UNIT = '    ';

    /**
     * Verifies every pipe operator of one parsed source.
     *
     * @return list<Diagnostic>
     */
    public static function check(ParsedSource $source): array
    {
        $pipe = self::pipeTokenId();
        if ($pipe === null) {
            return [];
        }
        $tokens = new TokenList($source->tokens);
        $positions = [];
        for ($index = 0; $index < $tokens->count(); $index++) {
            if ($tokens->at($index)?->id === $pipe) {
                $positions[] = $index;
            }
        }
        if ($positions === []) {
            return [];
        }

        $lines = SourceLines::of($source);
        $diagnostics = [];
        foreach ($positions as $index) {
            foreach (self::pipe($source, $tokens, $lines, $pipe, $index) as $diagnostic) {
                $diagnostics[] = $diagnostic;
            }
        }

        return $diagnostics;
    }

    /**
     * Verifies one pipe operator.
     *
     * @param int $pipeId Token id of the pipe operator.
     *
     * @return list<Diagnostic>
     */
    private static function pipe(ParsedSource $source, TokenList $tokens, SourceLines $lines, int $pipeId, int $index): array
    {
        $pipe = $tokens->at($index);
        if ($pipe === null) {
            return [];
        }
        $line = $pipe->line;
        $diagnostics = [];

        $before = $tokens->at($index - 1);
        $after = $tokens->at($index + 1);
        if ($before === null || !$before->is(T_WHITESPACE) || $after === null || !$after->is(T_WHITESPACE)) {
            $diagnostics[] = self::diagnostic(Outcome::Violation, 'PIPE_SPACING', $source, $line, 'The pipe operator must have whitespace directly before and after it (PER-CS 3.1 section 6.2).');
        }

        $leftOperand = $tokens->lastCode(0, $index);
        $rightOperand = $tokens->firstCode($index + 1, $tokens->count());
        if ($leftOperand === null || $rightOperand === null) {
            $diagnostics[] = self::diagnostic(Outcome::Unresolved, 'PIPE_INDENT_UNDECIDED', $source, $line, 'The pipe operator has no operand on one side, so its placement cannot be decided.');

            return $diagnostics;
        }

        $beginsLine = $before !== null && $before->is(T_WHITESPACE) && str_contains($before->text, "\n");
        if (self::hasNewline($tokens, $leftOperand + 1, $index) && !$beginsLine) {
            $diagnostics[] = self::diagnostic(Outcome::Violation, 'PIPE_LEADING_PLACEMENT', $source, $line, 'A line break before a pipe operator, even inside a comment, requires the operator to begin its line (PER-CS 3.1 section 6.4).');
        }
        if (self::hasNewline($tokens, $index + 1, $rightOperand)) {
            $diagnostics[] = self::diagnostic(Outcome::Violation, 'PIPE_TRAILING_PLACEMENT', $source, $line, 'A pipe operator must not end a line; it begins the next one (PER-CS 3.1 section 6.4).');
        }
        if ($beginsLine) {
            foreach (self::indentation($source, $tokens, $lines, $pipe, $pipeId, $index, $before->text) as $diagnostic) {
                $diagnostics[] = $diagnostic;
            }
        }

        return $diagnostics;
    }

    /**
     * Verifies the continuation indent of a pipe operator that begins its line.
     *
     * @param string $gap Text of the whitespace directly before the operator.
     *
     * @return list<Diagnostic>
     */
    private static function indentation(ParsedSource $source, TokenList $tokens, SourceLines $lines, \PhpToken $pipe, int $pipeId, int $index, string $gap): array
    {
        $start = PipeExpressionStart::find($tokens, $index, $pipeId);
        $startToken = $start === null ? null : $tokens->at($start);
        if ($startToken === null) {
            return [self::diagnostic(Outcome::Unresolved, 'PIPE_UNBALANCED_STRUCTURE', $source, $pipe->line, 'The nesting around this pipe operator, or the owner of a brace group before it, does not allow the reference of its continuation to be established.')];
        }
        $base = $lines->indent($startToken->line);
        if ($base === null) {
            return [self::diagnostic(Outcome::Unresolved, 'PIPE_INDENT_UNDECIDED', $source, $pipe->line, 'The line on which the expression of this pipe begins starts inside a multi-line string or comment, so its indentation is not layout.')];
        }
        $position = strrpos($gap, "\n");
        $actual = $position === false ? $gap : substr($gap, $position + 1);
        if ($actual === $base . self::INDENT_UNIT) {
            return [];
        }

        return [self::diagnostic(Outcome::Violation, 'PIPE_CONTINUATION_INDENT', $source, $pipe->line, 'A pipe operator that begins a line must be indented once beyond the line on which its expression begins (PER-CS 3.1 section 6.4).')];
    }

    /**
     * Tells whether any token in a half-open index range contains a line break.
     */
    private static function hasNewline(TokenList $tokens, int $from, int $to): bool
    {
        for ($index = $from; $index < $to; $index++) {
            $token = $tokens->at($index);
            if ($token !== null && str_contains($token->text, "\n")) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the token id of the pipe operator, or null on a PHP version that has none.
     */
    private static function pipeTokenId(): ?int
    {
        $constants = get_defined_constants(true)['tokenizer'] ?? [];
        $id = $constants['T_PIPE'] ?? null;

        return is_int($id) ? $id : null;
    }

    private static function diagnostic(Outcome $outcome, string $code, ParsedSource $source, int $line, string $message): Diagnostic
    {
        return new Diagnostic($outcome, $code, $source->path, $line, $message);
    }
}
