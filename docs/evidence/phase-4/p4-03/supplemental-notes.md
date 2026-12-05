# Supplemental checks (check id `supplemental-baseline-gaps`): implementation notes

Code: `src/Supplemental/` (`SupplementalChecker` entry point; `PipeChecker`, `PipeExpressionStart`, `SourceLines`,
`AnonymousClassAttributeChecker`, `YieldFromChecker`, `ArrayLayoutChecker`, `EnumVisibilityChecker`, `AttributeChecker`). Tests: `tests/Unit/SupplementalChecksTest.php`,
`tests/Unit/SupplementalSuiteFixturesTest.php`.

Obligations are derived from the reference standard (PHP-FIG PER Coding Style 3.1, sections 6.2, 6.4, 8, 9, 11, 12.1 to 12.3, read verbatim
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
  line on which its reference begins. `PipeExpressionStart` finds the reference by walking backward at the same nesting level
  (closed groups and earlier pipes of the chain are skipped) to the nearest boundary; the reference starts at the next meaningful
  token. Boundaries are only the separators and keywords that begin a nested element, argument, arm, body or statement: any opening
  bracket, `,`, `;`, `=>`, a label or named-argument `:` (not a closure return type colon, not a ternary colon), the keywords `return`,
  `echo`, `print`, `throw`, `yield`, `yield from`, `include*`, `require*`, `else`, `do`, `case`, and the open/close tag and inline HTML.
- Lead determination (R2, from PER-CS 3.1 section 6.4 and the pinned section 5 example; an implementation interpretation of the existing
  standard, not a change of `DEC-008` and not a new Owner policy): for a flat statement with several operators the continuation
  reference is the statement. Assignment, comparison, `&`, `^`, `|`, `&&`, `||`, `??`, a ternary, `and`, `or`, `xor` and the operators
  that bind tighter than the pipe (`.`, `+`, `-`, `*`, `/`, `<<`, `>>`, `->`, casts, `!`, `instanceof`) are **not** boundaries: precedence
  (PHP 8.5: `'a' . ' b' |> strtoupper(...)` is `'A B'`; `"a" == "A" |> strtoupper(...)` is false) says which expression owns the pipe, it
  does not open a new indentation scope for a right operand that starts on a later line. So `$ok = $first\n    === $other\n    |> trim(...);`
  is valid (4 spaces) and the 8-space version is `PIPE_CONTINUATION_INDENT`; the same holds for `$r =\n    $provider\n    |> trim(...);`.
  A ternary colon is told from a label or named-argument colon by an unpaired `?` earlier at the same level, in the same element,
  argument or statement (`case $a ? 1 : 2:` keeps its label colon); the walk then resumes at that `?`, so the true branch is never read.
  The `=>` of an arrow function inside the true branch (`$c ? fn () => 'a' : $s`, with or without return type, `static`, a DNF type
  or a nested arrow) is part of that branch and is skipped with its `fn (...)` head; the `=>` of an array element or match arm ends the
  search. A pipe inside the arrow body itself keeps the reference of that body. A `?` that directly follows the return-type colon of a
  closure or arrow function is a nullable type mark, never the `?` of a ternary (`$c ? fn () => $a ? function (): ?string {...} : 'x' : $s`).
- Nested contexts keep their own reference (paired positive/negative tests for each): the argument of a call (the argument start line),
  a named argument, an array element, a match arm, an arrow function body, closure and method bodies, brace-less `if`/`else`/`foreach`
  bodies (the reference starts after the closed condition), `case X:` bodies, and a `}` operand followed by `|>` (closure with or without
  return type, match). A flat comparison inside a call argument is continued from that argument, not from the statement. Where a distinct
  nested reference cannot be established from these clauses the result is Unresolved, never a choice by donor preference.
- The tag of a PHP region (`<?php`, `<?=`, `?>`, inline HTML) is a boundary tested before trivia is skipped: the first statement of a
  region is its own reference, so a pipe in a first statement with no `declare` or other header block is decided (PER-CS 3.1 section 3
  permits those blocks to be omitted; the section 6.4 example has none), and nothing before a tag is ever scanned. The shared
  `TokenList` behavior (the tag is ignorable) is unchanged for the other checks.
- A `}` ends the previous statement only when it closes a **block of a statement**, and is an operand of the expression otherwise. The
  kind is read from what owns the brace, backward at the same nesting level (`PipeExpressionStart::isStatementBlock`), never from the
  token that follows the group (the earlier next-token whitelist is removed). Operands: a member-name or variable-variable brace
  (`$a->{$name}`, `$a?->{...}`, `${...}`), the body of a `match`, of a closure (with or without `use`, by-reference return, `static`,
  and any return type including a nullable or DNF type that ends in a parenthesis) and of an anonymous class (`new class`, with
  arguments, `extends`, `implements`, attributes, `readonly`). Statement blocks: `if`, `elseif`, `else`, `while`, `for`, `foreach`,
  `switch`, `try`, `catch`, `finally`, `declare`, a named function or method, a named class, interface, trait or enum, a namespace and a
  bare block. A brace whose owner cannot be established from these (the search reaches an enclosing group or the start of the stream)
  makes the reference Unresolved (`PIPE_UNBALANCED_STRUCTURE`), never a guessed base.
- Unresolved, never accepted and never guessed: `PIPE_INDENT_UNDECIDED` when the line on which the reference begins starts inside a
  multi-line comment, string or heredoc (its leading bytes are token content, not layout); `PIPE_UNBALANCED_STRUCTURE` when the group
  nesting of the stream does not allow the reference to be found (no source that parses is known to reach it; it stays Unresolved and is covered by a test on a hand-built token stream, not claimed unreachable). The reference line is the line of
  the first token of the statement or nested element even when that token is not first on its line (`$r = $provider` uses the `$r` line).
  The donor's wider reading (a looser operand starts its own chain) is not adopted.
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
  decided only when that block begins its line and the declaration's own line does not begin inside a multi-line comment or string).
- The `new` line is the base of the indent, so nested anonymous classes are each measured from their own `new`. The indentation judged is the leading whitespace of the physical line, whether or not a comment precedes the block or the declaration on that line (`new` then `/* note */ #[A]` at column 0 is `ANONYMOUS_CLASS_ATTRIBUTE_INDENT`); a block that shares its line with `new` or with the previous block is reported by its placement code instead, not twice. A comment on the line is not otherwise judged (no comment policy is created); if the line begins inside a multi-line comment or string the indent is `ANONYMOUS_CLASS_ATTRIBUTE_INDENT_UNDECIDED`.
- Unresolved: `ANONYMOUS_CLASS_ATTRIBUTE_UNSUPPORTED` (unclosed block, or blocks not followed by a class declaration; unreachable from
  a parsed source, tested through an unparsed token stream), `ANONYMOUS_CLASS_ATTRIBUTE_INDENT_UNDECIDED` (the `new` line, or the line of a block, begins inside a
  multi-line comment or string; the line rules still apply) and `ANONYMOUS_CLASS_DECLARATION_INDENT_UNDECIDED` (the line of the
  declaration begins inside a multi-line comment or string, e.g. `/* ...` on one line and `*/ class {}` on the next: its indentation is
  not layout, so it is neither the expected one nor a proven different one; findings that are provable independently are kept).
- A single `new #[A] class {` therefore yields two violations (on-new-line and declaration-same-line), both true.
- Comment sharing: an attribute block that shares its physical line with a comment is reported as `ATTRIBUTE_NOT_OWN_LINE` by `AttributeChecker` (section 12.2), for an anonymous class as for any structure.
- Not proven here: layout inside a block and its arguments (the `method_argument_space` lane), 12.1 spacing (`#[ A]`, the preset), rules for anonymous classes without attributes, and attributes of closures in the arguments of `new class(...)` (not attributes of the class). Compound attributes (12.3) are covered by section 6 below.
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
  on the line after `yield from`; a bracket that shares its line with the end of a block comment; every operand that is not an array literal.
  The first-value, one-value-per-line and closing-bracket rules for this array are reported by `ArrayLayoutChecker` (section 6), so a split
  `yield from` array carries those findings too.
- Unresolved: `YIELD_FROM_UNSUPPORTED` for a missing operand or unclosed literal (unreachable from a parsed source).
- Fixtures: array-yield-from-valid, array-yield-from-invalid.
- Donor: slug "reject yield from array bracket" input; persistence's array-bracket idea. The wider donor rule for every array operand is now covered by `ArrayLayoutChecker` from the standard text.

## 6. Arrays (11), enum members (9), attributes (12.1 to 12.3)

Added in review round R8 from the standard text; each was shown, by probe on the real composed components, to be accepted by all of them.
- `ArrayLayoutChecker`, for every multi-line short array literal that is an array declaration: `ARRAY_OPENER_OWN_LINE` (the opening bracket
  begins its line after an operand-binding token: `return`, `echo`, `yield`, a cast, unary `!` or `@`, `...`, an operator, `(`, `,`, `=>` and
  the like), `ARRAY_FIRST_VALUE_SAME_LINE`, `ARRAY_MULTIPLE_VALUES_ON_LINE`, `ARRAY_CLOSER_NOT_ON_NEXT_LINE`; Unresolved `ARRAY_UNSUPPORTED`.
  Not examined: a bracket after a variable, name, string (the closing quote of an interpolated string included), `]`, or a `)` or `}` that closes an operand (a call, a parenthesized expression, a closure, a `match`, a member name): index access, not a declaration. After the header of `if`, `while`, `for`, `foreach`, `switch` or `declare`, or after the block of a statement, the bracket begins a statement and its array is examined; the owner decision is the pipe check's, and a brace with an unestablished owner is Unresolved `ARRAY_UNSUPPORTED`, never a violation or an accept; destructuring patterns (after
  `as`, before `=`, nested) because the donor corpus accepts them and they are not array declarations; indentation inside the array and the
  long `array(` form (the preset). Historical: before the R9 reformatting a scan of the own sources reported 144 array findings in six maintained files; the current scoped scan (`scripts/evidence-self-scan.php`, 79 tracked PHP files, local evidence and not a CI job) reports 0 findings. The composed verification of the own sources is P4-04.
- `EnumVisibilityChecker`: `ENUM_PROTECTED_MEMBER` for a `protected` member at the top level of an enum body (nested groups are skipped);
  Unresolved `ENUM_UNSUPPORTED`.
- `AttributeChecker`, for a run of blocks before a structure (class-like, method, property, constant, function) or a parameter:
  `ATTRIBUTE_EMPTY_PARENTHESES` (12.1), `ATTRIBUTE_NOT_OWN_LINE`, `ATTRIBUTE_BLANK_LINE`, `ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE` (12.2: a docblock anywhere after the first block of the chain, between two blocks or after the last one; also for an anonymous class, whose docblock PHP attaches by `ReflectionClass::getDocComment` when it stands between or after its blocks. A docblock between `new` and the first block is an order-correct but §8 layout finding, `ANONYMOUS_CLASS_ATTRIBUTE_NOT_NEXT_LINE`. The docblock of an anonymous class is decided once: the single pending docblock of the lexer is followed from the start of the statement (after the nearest `;`, `{`, region tag or inline HTML: a deliberate limit, a docblock before an earlier statement documents that statement) to the body of the class; a docblock replaces the pending one, and a `}` (an inner anonymous class, a `match`, a closure, an interpolation), a `function` or an `fn` takes it. The docblocks pending at the body are the run and the last one is the owner (`ReflectionClass::getDocComment`, probed on synthetic sources: an inner anonymous class in the constructor arguments takes the docblock and the outer class has `false`; a replacement is not a consumption). Every docblock of the run between the attribute blocks or between the last block and the class keyword is `ATTRIBUTE_DOCBLOCK_AFTER_ATTRIBUTE`; a docblock that another class takes is not judged here. An owner before `new` with a blank line before the first block is `ATTRIBUTE_BLANK_LINE`. An owner in the constructor arguments is attached by PHP but is not necessarily the documentation of the class: Unresolved `ATTRIBUTE_UNSUPPORTED`. A docblock between `new` and the first block is an order-correct layout that `ANONYMOUS_CLASS_ATTRIBUTE_NOT_NEXT_LINE` judges. An inline `@var` owner is not judged. Attachment by PHP is not the same as documentation intent: a docblock in the constructor arguments is attached to the class by PHP but may document something else, so its order is not decided (Unresolved `ATTRIBUTE_UNSUPPORTED`); the same can hold for any attached docblock whose intent a mechanical check cannot establish. The check therefore has an Unresolved outcome, and the cross-statement limit above (a docblock before an earlier statement) is intentional), the
  parameter codes (`ATTRIBUTE_PARAMETER_INLINE_SPACING`, `ATTRIBUTE_PARAMETER_NOT_OWN_LINE`, `ATTRIBUTE_PARAMETER_INDENT`), the compound
  codes (`ATTRIBUTE_COMMA_SPACING`, `ATTRIBUTE_LIST_SPLIT_IN_BLOCK`, `ATTRIBUTE_SPLIT_ARGUMENTS_NOT_ALONE`, 12.3); Unresolved
  `ATTRIBUTE_INDENT_UNDECIDED` and `ATTRIBUTE_UNSUPPORTED`. The parameter rules judge every block of the parameter (blank lines between blocks and
  between the last block and the parameter; a blank line before the first block is allowed by the standard; the indentation of each block),
  and the parameter list is found structurally (`function` or `fn`, past the return-by-reference mark and the name: the mark's token kind
  differs from a plain `&`). Closures and arrow functions are functions (section 12.2 names "functions"): the block of one is placed like that of any function in
  every context, on its own line immediately before the function. There is no exemption after an operator: the parenthesized form keeps the
  block on its own line there and the real preset leaves it as it is (paired rows, all three lanes accept it); the bare `$f =` newline `#[A]`
  form is rewritten by the preset, which is the preset's finding.

## Mutation targets

The authoritative list is `scripts/tests/mutation-switch-checker.php` (118 mutants: 34 from P4-02 and 84 for P4-03). Each is a single-site
change with a search text that must match exactly once, and it counts as killed only when a unit assertion fails; a survivor or an invalid
search fails the run. A candidate that proved equivalent was removed from the code, not left as an expected survivor (an earlier revision of
this note listed two expected survivors; there are none now). Targets by file: `PipeChecker.php` (spacing, placement and indent decisions);
`PipeExpressionStart.php` (the ternary colon, the nullable type mark, the boundary entries, the brace owner decisions); `SourceLines.php`;
`AnonymousClassAttributeChecker.php` (line, indent, declaration-undecided decisions); `YieldFromChecker.php`; `ArrayLayoutChecker.php`,
`EnumVisibilityChecker.php`, `AttributeChecker.php` (each rule, the destructuring exclusion and the operand-binding set). The pipe mutants are
killable only on PHP 8.5 or newer; on PHP 8.4 the runner reports UNQUALIFIED (exit 3).
