# Supplemental checks (check id `supplemental-baseline-gaps`): implementation notes

Code: `src/Supplemental/` (`SupplementalChecker` entry point; `PipeChecker`, `PipeExpressionStart`, `SourceLines`,
`AnonymousClassAttributeChecker`, `YieldFromChecker`). Tests: `tests/Unit/SupplementalChecksTest.php`,
`tests/Unit/SupplementalSuiteFixturesTest.php`.

Obligations are derived from the reference standard (PHP-FIG PER Coding Style 3.1, sections 6.2, 6.4, 8, 11, 12.2, read verbatim
from https://www.php-fig.org/per/coding-style/) and from the pinned example in `PHP_CODING_STYLE_STANDARD.md` section 5. The 28
suite fixtures (`docs/evidence/phase-3/suite/fixtures.php`) are consistency evidence, not the source of the rules.

Common rules: tokens come from `PhpToken` (TOKEN_PARSE through `SourceTokenizer`); punctuation is matched by token id, never by
text; a proven breach is a Violation, an undecidable shape is Unresolved, valid code yields nothing. Donor material (php-persistence
`670df1f651ac216070d1e18b2b62facac8d915a4` `scripts/check-per-cs-3-1.php`: `checkPipe`, `pipeChains`, `operatorExpressionStart`,
`PIPE_CHAIN_BOUNDARIES`, `checkAnonymousClassAttributes`; php-slug `474fc1d2f5f9b903f6c184dae1bc04faa527601a`
`tools/ci/verify-per-cs31.php` `verifyAnonymousClassAttributes`, `tools/ci/test-per-cs31.php` yield-from input) was read as
mechanism only and rewritten on tokens; nothing is imported.

Host limit (pipes): `T_PIPE` exists only on PHP 8.5+. On an older PHP the tokenizer returns a `PARSE_FAILURE` Error naming the running
version, so the checker never sees (and never accepts) a pipe source; `PipeChecker` returns nothing when `T_PIPE` is undefined. The
tests assert that explicit outcome on PHP < 8.5 and the real verdicts on >= 8.5 (no skips). Executed on 8.4.26, 8.5.13 and 8.6.0.

## 1. Pipe spacing (6.2)

Standard: "All binary operators MUST be preceded and followed by at least one space" (the list includes `|>`).
- Enforced: the token directly before and after every `T_PIPE` is `T_WHITESPACE`; else `PIPE_SPACING`. A comment directly adjacent
  (`$s /* c */|> f`) is not whitespace and is a violation.
- Not enforced: exactly one space (the standard says at least one), tabs on a line.
- Fixtures: pipe-missing-spaces, pipe-single-line-spacing.

## 2. Pipe placement (6.4)

Standard: "the operator MUST be placed at the beginning of the new line".
- Enforced: if any trivia between the left operand and the pipe contains a line break (a whitespace break, a line comment, or a break
  inside a block comment), the token directly before the pipe must be whitespace containing the break (the pipe begins its line); else
  `PIPE_LEADING_PLACEMENT`. Any line break between the pipe and the next meaningful token is `PIPE_TRAILING_PLACEMENT`.
- Not enforced: consistency of a whole chain. `$a |> f(...) |> g(...)` on one line after a leading pipe is accepted: the standard
  requires the operator at the line start only where a line break occurs around it.
- Fixtures: pipe-comment-line-break-trailing/-leading, pipe-leading-placement, pipe-trailing-placement.

## 3. Pipe continuation indent (6.4 and the pinned section 5 example)

Standard: "each subsequent line is indented once"; the pinned example: "the pipe is indented once relative to the start of the statement",
not the last line of a multi-line left operand.
- Enforced (`PIPE_CONTINUATION_INDENT`): a pipe that begins its line must be indented exactly four spaces beyond the indentation of the
  line on which its expression begins. `PipeExpressionStart` finds that expression by walking backward at the same nesting level
  (closed groups and earlier pipes of the chain are skipped) to the nearest boundary; the expression starts at the next meaningful
  token. Boundaries (operators that bind looser than `|>`, checked against PHP 8.5): any opening bracket, `,`, `;`, `=>`, `=` and
  every compound assignment, `?`, `:` (not a closure return type colon), `<`, `>`, `<=`, `>=`, `==`, `!=`, `<>`, `===`, `!==`, `<=>`,
  `&`, `^`, `|`, `&&`, `||`, `??`, `and`, `or`, `xor`, and the keywords `return`, `echo`, `print`, `throw`, `yield`, `yield from`,
  `include*`, `require*`, `else`, `do`, `case`, plus the open/close tag and inline HTML. `.`, `+`, `-`, `*`, `/`, `<<`, `>>`, `->`,
  casts, `!` and `instanceof` bind tighter and belong to the left operand (PHP 8.5 evaluated: `'a' . ' b' |> strtoupper(...)` is
  `'A B'`; `"a" == "A" |> strtoupper(...)` is false).
- Contexts decided (paired positive/negative tests for each): statement start, `return`/`echo`, brace-less `if`/`else`/`foreach`
  bodies (the expression starts after the closed condition), closure and method bodies, `case X:` labels (ternary-aware), call
  arguments (argument line), named arguments, array elements, match arms, arrow function bodies, ternary and `??` branches,
  comparison and logical operand chains, and a `}` operand followed by `|>` (closure with or without return type, match).
- A `}` continues the expression only when the next meaningful token is `|>`, `->`, `?->`, `::`, `(` or `[`; otherwise it ends the
  previous statement. A `}` that closes a string interpolation is skipped with its string.
- Unresolved, never accepted and never guessed: `PIPE_INDENT_UNDECIDED` when the line on which the expression begins starts inside a
  multi-line comment, string or heredoc (its leading bytes are token content, not layout); `PIPE_UNBALANCED_STRUCTURE` when the group
  nesting of the stream does not allow the expression start to be found (cannot occur in a source that parsed).
- Ambiguous canonical reading (exact pair for the Lead; the Lead accepts the expression start where the reference is established and keeps genuinely undecidable contexts Unresolved; section 6.4 speaks of statement continuation and the pinned example rejects measuring from the last line of the operand, neither fixes the base for a sub-expression of a looser operator. The pair is `$ok = $first\n    === $other\n        |> trim(...);` (valid at 8 spaces under the expression-start reading) against `$ok = $first\n    === $other\n    |> trim(...);` (valid at 4 under the statement reading). What would decide it: a normative sentence or fixture that fixes the reference line for a pipe inside a lower-precedence operand. Until then the first reading is implemented, as the donor does; decided by the implementation, not by the standard; decided as the donor's `operatorExpressionStart` does): the standard's only
  worked example is a statement. For a sub-expression of lower-precedence operators the reference line is taken to be the line where
  that sub-expression begins: `$ok = $first\n    === $other\n        |> trim(...);` is valid (the pipe belongs to `$other`, which begins on
  the `===` line, indent 4, so 8). The alternative reading (always the statement line, indent 4) would reject it. Evidence: donor
  `PerCodingStyleDeltaCheckTest` "comparison operator starts a higher precedence pipe expression" and "ternary branches have separate
  chains"; no normative text either way. The reference line is the line of the first token of the expression even when that token is not
  first on its line (`$r = $provider` uses the `$r` line).
- Fixtures: pipe-multiline-operand-indent/-overindent, pipe-leading-placement.

## 4. Anonymous class attributes (8 and 12.2)

Standard, section 8: "they MUST be placed starting on the next line after the new keyword, indented once, and otherwise follow the same
rules as other attributes specified in section 12. The remaining anonymous class declaration after the final attribute MUST start on a new
line and keep the same indentation as the attributes." Section 12.2: "If two separate attribute blocks are used in a multi-line context,
they MUST be on separate lines with no blank lines between them"; "There MUST NOT be any blank lines between ... the attributes and the
structure".
- One code per obligation, for every `new` whose next token starts an attribute block: `ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE` (first
  block on the `new` line), `ANONYMOUS_CLASS_ATTRIBUTE_NOT_NEXT_LINE` (first block more than one line after `new`),
  `ANONYMOUS_CLASS_ATTRIBUTE_INDENT` (a block that begins its line is not indented exactly four spaces beyond the line of `new`; tabs
  and other widths are violations), `ANONYMOUS_CLASS_ATTRIBUTE_SHARED_LINE` (a block starts on the line where the previous block ends),
  `ANONYMOUS_CLASS_ATTRIBUTE_BLANK_LINE` (blank line between blocks or between the last block and the declaration),
  `ANONYMOUS_CLASS_DECLARATION_SAME_LINE` (`class` / `readonly class` starts on the line where the last block ends),
  `ANONYMOUS_CLASS_DECLARATION_INDENT` (the declaration begins its line with an indentation other than that of the last block's line,
  decided only when that block begins its line).
- The `new` line is the base of the indent, so nested anonymous classes are each measured from their own `new`. The indentation judged is the leading whitespace of the physical line, whether or not a comment precedes the block or the declaration on that line (`new` then `/* note */ #[A]` at column 0 is `ANONYMOUS_CLASS_ATTRIBUTE_INDENT`); a block that shares its line with `new` or with the previous block is reported by its placement code instead, not twice. A comment on the line is not otherwise judged (no comment policy is created); if the line begins inside a multi-line comment or string the indent is `ANONYMOUS_CLASS_ATTRIBUTE_INDENT_UNDECIDED`.
- Unresolved: `ANONYMOUS_CLASS_ATTRIBUTE_UNSUPPORTED` (unclosed block, or blocks not followed by a class declaration; unreachable from
  a parsed source, tested through an unparsed token stream), `ANONYMOUS_CLASS_ATTRIBUTE_INDENT_UNDECIDED` (the `new` line begins inside a
  multi-line comment or string; the line rules still apply).
- A single `new #[A] class {` therefore yields two violations (on-new-line and declaration-same-line), both true.
- Not proven: layout inside a block and its arguments, 12.1 spacing (`#[ A]`), compound attributes (12.3), rules for anonymous classes
  without attributes, and attributes of closures in the arguments of `new class(...)` (not attributes of the class).
- Fixtures: anonymous-class-attribute, anonymous-class-multiline-attribute (pass); anonymous-class-attribute-same-line (fail).
- Donor mechanisms matched by the standard text and now adopted: next-line, indent-once, class-on-a-new-line-with-attribute-indent
  (persistence `checkAnonymousClassAttributes`, slug `verifyAnonymousClassAttributes`). The earlier classification of these as
  donor conventions was wrong.

## 5. `yield from` array (11)

Standard, section 11: "When an array declaration is split across multiple lines, the opening bracket MUST NOT be placed on its own
line." There is no separate `yield from` sentence; the obligation is the section 11 rule at the `yield from` operand, which the preset
does not verify (known false negative).
- Enforced (`YIELD_FROM_ARRAY_OPENER_OWN_LINE`): the operand is `[` (or long `array(`, the same placement); if the literal is multi-line
  (its closing token starts on a later line than its opening token) and the opening token begins its line (the token before it is
  whitespace containing a line break), it is a violation. Covers a bracket after a line break, after a line comment, after a block
  comment ended on the previous line, and the `yield\nfrom` token (a break inside the keyword does not make the bracket own-line).
- Not applicable, nothing reported (a single-line array has no split opening-bracket rule): a single-line array literal anywhere, even
  on the line after `yield from`; a bracket that shares its line with the end of a block comment (`yield from /* a` newline `b */ [`,
  the bracket is not on its own line); the section 11 rule that the first value be on the next line (`yield from [1,` newline `2];`)
  which this check does not examine; every operand that is not an array literal (a call, a variable, a parenthesized array). This is
  "not examined by this check", not a statement that those layouts are valid.
- Unresolved: `YIELD_FROM_UNSUPPORTED` for a missing operand or unclosed literal (unreachable from a parsed source).
- Fixtures: array-yield-from-valid, array-yield-from-invalid.
- Donor: slug "reject yield from array bracket" input; persistence's array-bracket idea. Not adopted: their wider rule for every array
  operand (assignment, return, argument), which is outside the `yield from` gap.

## Mutation targets (file, search text)

`PipeChecker.php`: `!$before->is(T_WHITESPACE) ||`, `|| !$after->is(T_WHITESPACE))`, `&& !$beginsLine`,
`self::hasNewline($tokens, $index + 1, $rightOperand)`, `$actual === $base . self::INDENT_UNIT`, `INDENT_UNIT = '    '`.
`PipeExpressionStart.php`: each boundary entry of `isBoundary` (the `[',', ';', '=', ...]` list and the token list), `$following->id === $pipe`,
`T_IF, T_ELSEIF, T_WHILE`, `T_ELSE, T_DO, T_CASE`. Two mutants are equivalent in canonical layout and are expected to survive:
`return !self::isReturnTypeColon($tokens, $index);` and `$head->is([T_FUNCTION, T_FN, T_USE])` (the closing parenthesis of a closure
header sits at the indentation of its `function` line, so starting at the return type gives the same base).
`SourceLines.php`: `isset($this->inside[$line])`.
`AnonymousClassAttributeChecker.php`: `$first->line === $new->line`, `$first->line > $new->line + 1`, `$lines->indent($group->line) !== $base . self::INDENT_UNIT`,
`$group->line <= $closer->line`, `substr_count($token->text, "\n") >= 2`, `$token->line <= $closer->line`, `$lines->indent($token->line) !== $expected`.
`YieldFromChecker.php`: `$closer->line <= $opener->line`, `!str_contains($before->text, "\n")`, `$opener->is(T_ARRAY)`.
