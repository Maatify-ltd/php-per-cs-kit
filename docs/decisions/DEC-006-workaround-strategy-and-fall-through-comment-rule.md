# DEC-006 — Workaround strategy and fall-through comment rule

- **Decision ID:** `DEC-006`
- **Title:** Workaround strategy and fall-through comment rule
- **Status:** `PROPOSED`
- **Date:** `2026-12-01`
- **Decision Authority:** Phase 3 of [Roadmap #1](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1), started by the Project Owner's instruction [recorded here](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1#issuecomment-7314141438). The Roadmap reserves the workaround strategy and the fall-through comment rule for a decision after evidence. This record stays `PROPOSED` and is not implementation authority until the Owner approves specific choices and it is marked `ACTIVE` through an authorized merge.
- **Scope / Concern:** How the kit handles the three confirmed false positives of the base preset (`no_break_comment`, `class_definition`, `method_argument_space`) so that every displaced obligation stays verified, and how a "clear" fall-through comment is decided without a natural-language parser.
- **Supersedes:** —
- **Superseded By:** —
- **Canonical Contract / Current Owner:** The pinned [PHP Coding Style Standard §4 and §5](../php-engineering-standards/standards/php/PHP_CODING_STYLE_STANDARD.md) (normative, unchanged) and central `DEC-062`. The shared PER-CS suite 2.0.0 is evidence and no tool qualifies by it alone. Tool constraint and distribution: [`DEC-005`](./DEC-005-distribution-model-base-tool-pin-and-php-host-matrix.md).

## Context

The evidence is in [docs/evidence/phase-3](../evidence/phase-3/README.md), on the pinned tool `friendsofphp/php-cs-fixer` 3.95.32 with `@PER-CS3x0` under PHP 8.5.13 (exact executables in its `toolchain.md`). The baseline reproduces the central suite's table (7 false positives, 7 false negatives). Findings that decide the questions:

1. **Configuration narrowing does not remove the false positives.** No option of `class_definition` or `method_argument_space` removes one without disabling an obligation. `no_break_comment` has one option, `comment_text`, a single string: it accepts one wording and leaves the other suite wordings rejected.
2. **Disabling a rule (strategy A) displaces real obligations.** Disabling all three fixes every false positive but turns 6 suite checks into false negatives, and disabling `class_definition` and `method_argument_space` displaces 4 and 5 obligations that the suite does not exercise (probes). The rules fire on real code (52 and 5 of 1,844 consumer files for two of them).
3. **A differential classification (strategy B) fixed every false positive in the measured sets without a regression.** Its 7 remaining suite false negatives are exactly the baseline's own gaps. It rejected all 10 expected-invalid probes, accepted all 6 valid ones, and was correct on every mixed-violation specimen. This is measured scope on 28 fixtures, 16 probes and 9 specimens, not a claim that no obligation is displaced.
4. **The first prototype had defects that the independent review proved, and they are fixed with controls:** an earlier file's permitted block could stop the examination before a later file's violation; a review record bound only to the label text; and the upstream fixer accepts `// no break?` and `// no break maybe` without any diff, so a changed-block check alone cannot enforce the wording policy.
5. **The composed prototype is non-mutating, deterministic and fail-closed** on every tool, diff, traversal and input error that the controls inject.

## Decision

- **Strategy B for all three rules, with an acceptance invariant.** Each overridden rule stays enabled. The composed command (a) checks the preset without the three rules, (b) runs each rule alone on a disposable copy of the unchanged source and classifies each changed block, and (c) checks every fall-through claim comment independently of any tool diff. The invariant: a block is suppressed only if it is a known valid source construct **in its structural context**, the edit is exactly the expected edit, **every non-whitespace token is preserved** (string contents included), and nothing else changed. Any extra change, unknown shape, parser or tool failure, or ambiguous attribution is a violation or an error, never an accept. Strategy A and configuration narrowing are not chosen.
- **Contexts and patterns (exact):** (1) `method_argument_space`: one deleted blank line, between a line ending in `,` and a `#[` line, inside a function or `fn` parameter list; (2) `class_definition`: a multi-line attribute joined into one line, on an anonymous class (the chain follows `new` and precedes `class`), equal after removing whitespace outside quoted strings; (3) `no_break_comment`: a replaced or inserted comment where the existing comment is clear or reviewed, directly before the next `case` or `default`, not on the final case.
- **Fall-through comment rule.** There is no natural-language parser. A comment is clear when, after trimming, lower-casing, and removing the leading `//` and trailing `.` or `!`, it equals `no break` or matches `(deliberate |intentional |intentionally )?(fall[- ]?through|falls through|falling through)( intentionally| on purpose)?`. A comment with a question mark (ASCII, Arabic or full-width) outside quoted text, or one that starts with a quote, is never clear, even with a review record. Any other wording is clear only through a **review record**: relative file, the line of the owning case label, that label's text, and the exact comment text. The owning label is the nearest preceding label at the same brace depth in the same switch, so a repeated label text or a nested switch never matches another comment. A malformed or duplicate record is an error, an unused record is reported, and there is no fuzzy matching. A comment that claims a fall-through must sit directly before the next case boundary, a claim on the final case is a violation, and **the wording policy applies even when the fixer emits no diff** (the fixer accepts `// no break?` and `// no break maybe` silently).
- **Traversal contract:** every regular file of `src` is examined in a deterministic order; symbolic links are refused; a file added or removed by the tool, a diff status above 1, a classifier failure or a tool error is an error (exit 2), distinct from style violations (exit 8).
- **The prototype is not the production design.** It is a shell and awk research artifact and the specification basis for Phase 4. The production checker is built on `PhpToken` with the same architecture, and its structural and token-preservation proof, and its coverage of every displaced obligation, are explicit Phase 4 and 5 work. No uncovered obligation is waived.
- **Supplemental-checker obligations for Phase 4** (gaps that no preset rule covers, shown by the baseline): final non-empty case termination, a bare multi-line case condition, `|>` spacing and placement (three cases), anonymous-class attributes on the `new` line, and an invalid `yield from` array. The fall-through claim on the final case is covered by the independent claim check.

## Obligations map and removal conditions

| Workaround | Upstream gap | Obligations kept verified | Removal condition (exact tool version and configuration) |
|---|---|---|---|
| `no_break_comment` classification | accepts only the exact comment `no break` | §5.2 a clear comment on each deliberate fall-through, none on the final case, wording rule above | the composed command without the workaround passes the suite with `--strict` including the §5 regression fixtures, and every obligation in the left column is shown verified through it |
| `class_definition` classification | joins a multi-line anonymous-class attribute | §4.1 and §8 declaration layout: keyword spacing, `extends` and `implements` lists, anonymous-class arguments and parenthesis spacing | same |
| `method_argument_space` classification | removes the optional blank line before a parameter attribute | §4.5, §4.7 argument and parameter spacing and splitting, §12.2 attribute placement | same |

Each record is requalified on the lowest and latest tool version of the range chosen in `DEC-005`.

## Open for the Owner (to be presented after the Lead's acceptance of the evidence)

- Approve strategy B for all three rules, or choose A (or a mix) for a rule, knowing the displaced obligations above.
- Approve the fall-through comment rule (closed English list, review records bound to file, owning case line, label and exact comment, questions never clear, case-boundary adjacency, final case excluded, the wording policy applied even when the fixer is silent).

## Consequences

Phase 4 implements the composed command, the `PhpToken` classification and the supplemental checker from this specification, with per-obligation fixtures and mutation tests. No code, release, or consumer change follows from this record, and no workaround is retired.
