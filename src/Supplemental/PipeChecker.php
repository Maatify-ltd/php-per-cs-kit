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
 * - `PIPE_SPACING` (6.2): the token directly before or after the operator is not whitespace.
 * - `PIPE_LEADING_PLACEMENT` (6.4): a line break lies between the left operand and the operator (including a line
 *   break inside a block comment) but the operator does not begin its line.
 * - `PIPE_TRAILING_PLACEMENT` (6.4): a line break lies between the operator and its right operand.
 * - `PIPE_CONTINUATION_INDENT` (6.4): an operator that begins its line is not indented exactly once (four spaces)
 *   relative to the line on which its statement starts, never relative to the last line of a multi-line left operand.
 *
 * Unresolved, never accepted and never a violation: `PIPE_INDENT_UNDECIDED` when the operator begins its line inside a
 * sub-expression or a statement whose start the standard does not determine (see {@see PipeStatementScanner}), and
 * `PIPE_UNBALANCED_STRUCTURE` when the groups of the stream do not nest.
 *
 * Not proven: how many spaces separate an operator from its neighbors on one line, whether the operators of one chain
 * are consistently placed, and the indent of a pipe that is wrapped inside arguments, arrays, match arms or arrow
 * functions.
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

        $statements = PipeStatementScanner::scan($tokens, $pipe);
        $lines = explode("\n", implode('', array_map(static fn(\PhpToken $token): string => $token->text, $source->tokens)));
        $diagnostics = [];
        if (!$statements->balanced) {
            $first = $tokens->at($positions[0]);
            $diagnostics[] = self::diagnostic(Outcome::Unresolved, 'PIPE_UNBALANCED_STRUCTURE', $source, $first->line ?? 0, 'The groups around a pipe operator do not nest, so its statement cannot be determined.');
        }
        foreach ($positions as $index) {
            foreach (self::pipe($source, $tokens, $statements, $lines, $index) as $diagnostic) {
                $diagnostics[] = $diagnostic;
            }
        }

        return $diagnostics;
    }

    /**
     * Verifies one pipe operator.
     *
     * @param list<string> $lines Source lines.
     *
     * @return list<Diagnostic>
     */
    private static function pipe(ParsedSource $source, TokenList $tokens, PipeStatements $statements, array $lines, int $index): array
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
            foreach (self::indentation($source, $statements, $lines, $pipe, $index, $before->text) as $diagnostic) {
                $diagnostics[] = $diagnostic;
            }
        }

        return $diagnostics;
    }

    /**
     * Verifies the continuation indent of a pipe operator that begins its line.
     *
     * @param list<string> $lines Source lines.
     * @param string $gap Text of the whitespace directly before the operator.
     *
     * @return list<Diagnostic>
     */
    private static function indentation(ParsedSource $source, PipeStatements $statements, array $lines, \PhpToken $pipe, int $index, string $gap): array
    {
        $start = $statements->starts[$index] ?? null;
        $startToken = $start === null ? null : ($source->tokens[$start] ?? null);
        if ($startToken === null) {
            return [self::diagnostic(Outcome::Unresolved, 'PIPE_INDENT_UNDECIDED', $source, $pipe->line, 'The statement start that this pipe operator is indented from is not determined by the standard here (a sub-expression or a control statement).')];
        }
        $startLine = $lines[$startToken->line - 1] ?? '';
        $base = preg_match('/\A[ \t]*/', $startLine, $matches) === 1 ? $matches[0] : '';
        $position = strrpos($gap, "\n");
        $actual = $position === false ? $gap : substr($gap, $position + 1);
        if ($actual === $base . self::INDENT_UNIT) {
            return [];
        }

        return [self::diagnostic(Outcome::Violation, 'PIPE_CONTINUATION_INDENT', $source, $pipe->line, 'A pipe operator that begins a line must be indented once relative to the start of its statement (PER-CS 3.1 section 6.4).')];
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
