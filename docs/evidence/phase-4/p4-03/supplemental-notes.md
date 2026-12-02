# Supplemental checks (check id `supplemental-baseline-gaps`): implementation notes

Code: `src/Supplemental/` (`SupplementalChecker` entry point; `PipeChecker`, `PipeStatementScanner`, `PipeFrame`,
`PipeStatements`, `AnonymousClassAttributeChecker`, `YieldFromChecker`). Tests: `tests/Unit/SupplementalChecksTest.php`,
`tests/Unit/SupplementalSuiteFixturesTest.php`. Ground truth: suite 2.0.0 `docs/evidence/phase-3/suite/fixtures.php`
(its `passes` flag) and the pipe regression example of `PHP_CODING_STYLE_STANDARD.md` section 5.

Common rules: tokens come from `PhpToken` (TOKEN_PARSE through `SourceTokenizer`); punctuation is matched by token id,
never by text; a proven breach is a Violation, an undecidable shape is Unresolved, valid code yields nothing.
Donor material: php-persistence at `670df1f651ac216070d1e18b2b62facac8d915a4` (`scripts/check-per-cs-3-1.php`, `pipeChains`,
`checkPipe`, `checkAnonymousClassAttributes`) and php-slug at `474fc1d2f5f9b903f6c184dae1bc04faa527601a`
(`tools/ci/verify-per-cs31.php` `verifyAnonymousClassAttributes`, `tools/ci/test-per-cs31.php` yield-from regression input) were
read as ideas only; no donor code or dependency was copied.

Host limit (pipes): `T_PIPE` exists only on PHP 8.5+. On an older PHP the tokenizer returns a `PARSE_FAILURE` Error naming the
running version, so the checker never sees (and never accepts) a pipe source; `PipeChecker` returns nothing when `T_PIPE` is
not defined. Tests assert that explicit outcome on PHP < 8.5 (no skip) and the real verdicts on >= 8.5. The suite run in this
work was on PHP 8.5.13 only; the < 8.5 branch is code-reviewed, not executed here.

## 1. Pipe spacing (section 6.2)

- Rule enforced: fixture `pipe-missing-spaces` (fail, `'value'|>strtoupper(...)`) versus `pipe-single-line-spacing` (pass).
  The token directly before and after every `T_PIPE` must be `T_WHITESPACE`.
- Procedure: for each `T_PIPE` index i, tokens i-1 and i+1 must exist and be whitespace; else `PIPE_SPACING` (Violation).
  A comment directly adjacent (`$s /* c */|> f`) is not whitespace and is a violation.
- Not proven: the number of spaces (one versus several), tabs on one line. Only presence of whitespace is decided.
- Fixtures: pipe-missing-spaces, pipe-single-line-spacing.
- Donor: persistence `checkPipe` (whitespace token before/after). Not adopted: its "requires a newer PHP" finding (the tokenizer
  owns that).

## 2. Pipe placement incl. line break inside a block comment (section 6.4)

- Rule enforced: `pipe-comment-line-break-trailing` (fail: `$source /* Normalize...\n End of note. */ |> trim(...)`) versus
  `pipe-comment-line-break-leading` (pass: pipe at the start of the next line); `pipe-leading-placement` (pass) and
  `pipe-trailing-placement` (fail: `'value' |>\n    strtoupper(...)`).
- Procedure: between the last meaningful token before the pipe and the pipe, any trivia text containing `\n` (whitespace, line
  comment terminator, or the inside of a block comment) is a line break; then the token directly before the pipe must itself be
  whitespace containing `\n` (the pipe begins its line); else `PIPE_LEADING_PLACEMENT`. Any `\n` in the trivia between the pipe and
  the next meaningful token is `PIPE_TRAILING_PLACEMENT`.
- Not proven: consistency of a whole chain (a chain with `a |> b` inline after a leading pipe on the same line is accepted: the
  fixtures and standard state no rule for it); a line break inside the right operand.
- Fixtures: pipe-comment-line-break-trailing/-leading, pipe-leading-placement, pipe-trailing-placement.
- Donor: persistence `checkPipe` split-chain rule ("each line starts with the operator", per chain). Deliberately not adopted: the
  whole-chain "split" rule and the `pipeChains` grouping; the kit enforces per operator only what the fixtures state. Adapted: the
  idea that a comment before the pipe is part of the break.

## 3. Pipe continuation indent from the statement start (section 6.4)

- Rule enforced: `pipe-multiline-operand-indent` (pass) versus `pipe-multiline-operand-overindent` (fail); standard text: "the pipe
  is indented once relative to the start of the statement", not relative to the last line of a multi-line left operand.
- Procedure: only for a pipe that begins its line. `PipeStatementScanner` walks tokens once with a stack of frames (matched by
  kind). The statement start is the first meaningful token after the last `;`, open tag, or block boundary of the enclosing
  file-level or `{ }` frame. The expected indent is the leading whitespace of the line of that start token plus four spaces; the
  pipe's actual indent is the text after the last `\n` of the whitespace before it. Not equal: `PIPE_CONTINUATION_INDENT`.
  A `}` ends the statement unless the next meaningful token is `|>`, `->`, `?->`, `::`, `(` or `[` (a closure or match operand).
  `case X:` / `default:` labels end at their own colon (ternary-aware).
- Unresolved (`PIPE_INDENT_UNDECIDED`) where the standard states no statement start: a leading pipe inside parentheses,
  brackets, an attribute, a match, after an arrow `=>`, or in a statement that begins with `if/else/elseif/for/foreach/while/do/
  switch/declare` (possible brace-less body). `PIPE_UNBALANCED_STRUCTURE` (Unresolved) when groups do not nest.
- Open question for the owner: the indent base of a wrapped pipe inside call arguments, array elements, match arms or an arrow
  function body (donor persistence picks an expression start; the standard does not state it). Left Unresolved on purpose.
- Not proven: indentation of a pipe with a tab or odd whitespace is only compared as exact text (`    ` x base); a statement
  continuing after a `}` that is followed by another operator token is treated as a fresh statement.
- Fixtures: pipe-multiline-operand-indent, pipe-multiline-operand-overindent, pipe-leading-placement.
- Donor: persistence `operatorExpressionStart` + `indentOf(...)+4`. Adapted to token frames; not adopted: its expression-start
  boundary heuristics inside arguments (they would guess where the standard is silent).

## 4. Anonymous class attribute not on the line of `new` (sections 8 and 12)

- Rule enforced: `anonymous-class-attribute` and `anonymous-class-multiline-attribute` (pass) versus
  `anonymous-class-attribute-same-line` (fail: `new #[Marker] class {`).
- Procedure: for each `T_NEW` whose next meaningful token is `T_ATTRIBUTE`, walk the consecutive attribute groups (closer by
  kind); each group whose start line is not after the `new` line is `ANONYMOUS_CLASS_ATTRIBUTE_ON_NEW_LINE`. After the groups
  the next token must be `class` or `readonly class`, else `ANONYMOUS_CLASS_ATTRIBUTE_UNSUPPORTED` (Unresolved; also for an
  unclosed group; unreachable from a valid parse, covered through an unparsed token stream).
- Not proven (deliberately not enforced, since no canonical fixture states them): attribute indent of one level after `new`, one
  group per line (`#[A] #[B]` on one later line is accepted), the `class` keyword on its own line, attributes on constructor
  arguments of the anonymous class (not attributes of the class; not examined).
- Fixtures: the three above.
- Donor: persistence `checkAnonymousClassAttributes` and slug `verifyAnonymousClassAttributes` (the `new` line versus attribute
  line idea). Not adopted: the indentation and class-line rules of both (library convention beyond the fixtures).

## 5. Multi-line `yield from` array (section 11, obligation O10)

- What the canonical evidence states: `array-yield-from-valid` (`yield from [` then elements on following lines) passes;
  `array-yield-from-invalid` (`yield from` line break, then `[` ... multi-line) fails. The standard text of this repository
  does not carry a separate sentence for it; the obligation proven is derived from the two fixtures.
- Rule enforced: the operand of `T_YIELD_FROM` is an array literal when its first meaningful token is `[` or `array(`. If that
  literal is multi-line (its closing token starts on a later line than its opening token) it must open on the line where
  `yield from` ends (the `T_YIELD_FROM` token may itself contain a newline, `yield\n from`); otherwise
  `YIELD_FROM_ARRAY_NEXT_LINE` (Violation). A comment (line or block, with a line break) between `from` and the opener counts as a
  line break.
- Unresolved: `YIELD_FROM_ARRAY_PLACEMENT_UNDECIDED` for a SINGLE-line array literal that starts on a later line (no fixture
  decides it; open question for the owner: should it be a violation); `YIELD_FROM_UNSUPPORTED` for a missing operand or an unclosed
  literal (unreachable from a valid parse).
- Not proven: an operand that is not an array literal (`yield from foo()`, a variable, a parenthesized array `yield from (\n[...])`)
  is not examined; the layout inside the array; `yield [` (plain yield) is out of scope. `array(` is treated like `[`: an
  extension of the fixture's `[` by the same array-literal reading, tested but not a canonical fixture.
- Fixtures: array-yield-from-valid, array-yield-from-invalid.
- Donor: slug `reject yield from array bracket` regression input (the invalid shape) and persistence's generic "array bracket on the
  next line" idea; both are "partial" per prior-art O10. Not adopted: their general rule for every array operand (assignment,
  return, argument), which is wider than the `yield from` obligation the fixtures state.
