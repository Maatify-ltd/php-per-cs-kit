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

The evidence is in [docs/evidence/phase-3](../evidence/phase-3/README.md), on the pinned tool `friendsofphp/php-cs-fixer` 3.95.32 with `@PER-CS3x0` under PHP 8.5.13. The baseline reproduces the central suite's table (7 false positives, 7 false negatives). Findings that decide the questions:

1. **No configuration option removes a false positive** without disabling an obligation. `no_break_comment` has no option for the comment wording.
2. **Disabling a rule (strategy A) displaces real obligations.** Disabling all three fixes every false positive but turns 6 suite checks into false negatives, and disabling `class_definition` and `method_argument_space` displaces 4 and 5 obligations that the suite does not exercise (probes). The three rules fire on real code (52 and 5 of 1,844 consumer files for two of them).
3. **A differential classification (strategy B) fixes every false positive and displaces nothing.** It ran the preset without the three rules to catch ordinary violations, then each overridden rule alone and suppressed only a changed block that matches that rule's exact pattern. It rejected all mixed-violation controls (a real violation in the same file, construct, hunk, or inside the pattern) except one supplemental-checker gap.
4. **The composed prototype was operationally sound:** non-mutating, deterministic, and fail-closed on 8 kinds of tool or input error, after one defect was found and fixed (`fix` exits 0 when a file could not be linted).

## Proposed decision

- **Strategy B for all three rules.** Each overridden rule stays enabled. The composed command runs the preset without the three rules as one check and each rule alone as a differential classification on disposable copies, never mutating the project. A changed block is suppressed only when it matches the rule's exact false-positive pattern, and any other block, any other rule's change, and any tool or input error fails closed. Strategy A and configuration narrowing are not chosen. Reasons: A displaces obligations that the suite and the probes show, and no configuration option removes a false positive.
- **False-positive patterns (exact):** (1) `method_argument_space`: one deleted blank line directly before a `#[` line; (2) `class_definition`: a multi-line attribute joined into one line; (3) `no_break_comment`: a replaced or inserted comment where the existing comment is clear under the rule below, sits before another `case` or `default`, and is not on the final case.
- **Fall-through comment rule.** There is no natural-language parser. A comment is clear when, after trimming, lower-casing, and removing the leading `//` and trailing `.` or `!`, it equals `no break` or matches `(deliberate |intentional |intentionally )?(fall[- ]?through|falls through|falling through)( intentionally| on purpose)?`. A comment that ends with `?` or `؟`, or starts with a quote, is never clear, even with a review record. Any other wording is clear only through a review record bound to the exact file, case label line, and comment text, as in the suite's mechanism. A comment must sit directly before the next case boundary, and a fall-through comment on the final case is a violation.
- **The prototype is not the production design.** It is a shell and awk research artifact and the basis for Phase 4. The production checker is built on `PhpToken`, with the same differential architecture and these exact patterns as its specification.
- **Supplemental-checker obligations for Phase 4** (gaps that no preset rule covers, shown by the baseline): final non-empty case termination and a fall-through comment on the final case, a bare multi-line case condition, `|>` spacing and placement (three cases), anonymous-class attributes on the `new` line, and an invalid `yield from` array.

## Obligations map and removal conditions

| Workaround | Upstream gap | Obligations kept verified | Removal condition (exact tool version and configuration) |
|---|---|---|---|
| `no_break_comment` classification | accepts only the exact comment `no break` | §5.2 a clear comment on each deliberate fall-through, none on the final case, wording rule above | the composed command without the workaround passes the suite with `--strict` including the §5 regression fixtures, and every obligation in the left column is shown verified through it |
| `class_definition` classification | joins a multi-line anonymous-class attribute | §4.1 and §8 declaration layout: keyword spacing, `extends` and `implements` lists, anonymous-class arguments and parenthesis spacing | same |
| `method_argument_space` classification | removes the optional blank line before a parameter attribute | §4.5, §4.7 argument and parameter spacing and splitting, §12.2 attribute placement | same |

Each record is requalified on the lowest and latest tool version of the range chosen in `DEC-005`.

## Open for the Owner

- Approve strategy B for all three rules, or choose A (or a mix) for a rule, knowing the displaced obligations above.
- Approve the fall-through comment rule (closed English list, review records for other wording including Arabic, questions never clear, case-boundary adjacency, final case excluded).

## Consequences

Phase 4 implements the composed command, the `PhpToken` classification and the supplemental checker from this specification, with per-obligation fixtures and mutation tests. No code, release, or consumer change follows from this record, and no workaround is retired.
