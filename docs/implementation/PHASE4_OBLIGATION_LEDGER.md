# Phase 4 Obligation Ledger

Status as of unit **P4-01** (production verification core). This ledger is the single list of what the composed PER-CS 3.1 verification must still provide. It carries the obligations of the active decisions [`DEC-006`](../decisions/DEC-006-workaround-strategy-and-fall-through-comment-rule.md) and [`DEC-005`](../decisions/DEC-005-distribution-model-base-tool-pin-and-php-host-matrix.md) forward without waiving any of them. The check identifiers below are the constants of `Maatify\PerCsKit\Report\RequiredChecks`; a report is `Unresolved` (exit 3), never compliant, while any required check has not run.

There is no public command yet. Shipping one before every required check exists would return a success that the standard does not allow ([PHP Coding Style Standard §5](../php-engineering-standards/standards/php/PHP_CODING_STYLE_STANDARD.md): a successful exit status does not establish compliance when the surface omits part of the baseline).

## Delivered in P4-01

| Check identifier | What exists | Controls |
|---|---|---|
| `source-inventory` | `SourceInventory` captures every `.php` file below one root in bytewise path order with exact bytes. It refuses, with an Error diagnostic and never a silent skip: a symbolic link (also as the root), a special file, a control character in an entry name, an unlistable directory, an unreadable file, a file over the size bound, a NUL byte, and a tree deeper than the bound. It never writes. | `tests/Unit/SourceInventoryTest.php` |
| `token-comparison` | `SourceTokenizer` parses with the engine parser (`PhpToken::tokenize` with `TOKEN_PARSE`); a source the running PHP cannot parse (invalid, or syntax newer than the host) is a `PARSE_FAILURE` Error, never accepted. `TokenComparison` drops only `T_WHITESPACE` and compares token kind and exact bytes of everything else. | `tests/Unit/TokenComparisonTest.php`, `tests/Unit/SourceTokenizerTest.php` |
| result model | `Outcome` (0 accepted, 2 error, 3 unresolved, 8 violation; worst wins, an error outranks a violation), `Diagnostic`, `VerificationReport` with a deterministic order and the incompleteness rule. | `tests/Unit/VerificationReportTest.php` |

Behavior the controls pin down for the token comparison (all are differences or refusals): a join inside a multi-line string literal (prototype witness 1), whitespace changed inside a quoted string, a heredoc or nowdoc body, the heredoc closing-marker indentation, numeric fusion (`1 . 2` into `1.2`), keyword fusion, changed comment text, code moved into a line comment, an added or removed token, whitespace inside inline HTML, and an unparsable source (never equal). A valid whitespace-only edit is equal.

Known limits of what P4-01 delivers: the inventory selects files by the lower-case `.php` suffix only (another suffix is out of scope and not examined); equality of the non-whitespace token stream proves that an edit is whitespace-only at the token level, it does not by itself prove that the edit is the permitted structural edit (that is P4-03); the parser rejects syntax newer than the running PHP, so source with PHP 8.5 syntax is only verifiable on a host that parses it.

## Open obligations (none waived)

| Obligation | Required check | Planned unit | State |
|---|---|---|---|
| Strategy A for `no_break_comment`: every non-empty case ends with a terminating statement or a clear claim per the DEC-006 part 2 contract; the final case; real switch, label and comment tokens (strings spanning lines, `endswitch` and nested constructs); exact records as evidence only; contradiction never passes any record; unresolved is a distinct non-success; reuse of existing library mechanisms and regressions with provenance. | `switch-case-verification` | P4-02 | Not started |
| Strategy B for `class_definition`: retain the rule, suppress only proven structurally valid whitespace edits, exact non-whitespace token kind and content equality (the primitive exists), complete edit accounting. | `class-definition-lane` | P4-03 | Primitive delivered; lane not started |
| Strategy B for `method_argument_space`: same invariant. | `method-argument-space-lane` | P4-03 | Primitive delivered; lane not started |
| The seven baseline false negatives: last case without termination, multi-line case condition without parentheses, `|>` spacing, anonymous-class attribute on the `new` line, the two section 5 pipe cases, `yield from` with an array broken onto a new line. | `supplemental-baseline-gaps` (the first one overlaps `switch-case-verification`) | P4-02 and P4-03 | Not started |
| Composed command, isolated distribution route, dependency range, consumer-facing documentation, self-verification wired into the gate. | n/a | P4-04 | Not started |
| Suite `2.0.0` `--strict` FULL 28/28 on PHP 8.5 or newer through the composed command; host matrix; external Consumer Harness; fixtures and mutation tests per displaced obligation; native PHP 8.6 qualification (release gate). | n/a | Phase 5 | Not started |

## The four prototype witnesses (carried forward)

Source: [known-limitations.sh](../evidence/phase-3/known-limitations.sh). They are negative controls for the production checker, not acceptance criteria of the prototype.

1. A join inside a multi-line string literal inside an attribute is wrongly accepted by the prototype. **P4-01 covers the primitive**: the exact token comparison reports it as a difference (`testJoinInsideMultiLineStringLiteralIsDifferent`). The lane that uses it is P4-03.
2. A contradictory neighbor (`Break here.`) next to a fall-through claim passes when a five-field context record matches. Production: no record overrides a contradiction. **Open, P4-02.**
3. A claim that opposes the next case passes when its own record attests it. **Open, P4-02.**
4. Measured non-success burden: an unrelated comment that merely contains a flow word is unresolved without a record. Production needs a decision procedure that tells a contradiction from an unrelated neighbor without a growing keyword list. The donor-relative burden (15 accepted, 44 unresolved, 2 violations on the donor-accepted comments) stays recorded and unwaived. **Open, P4-02.**

## Verification of this repository's own PHP

[`scripts/verify-own-php-style.sh`](../../scripts/verify-own-php-style.sh) runs the exact base tool (`friendsofphp/php-cs-fixer` 3.95.32, isolated root, own Composer home) with the raw upstream preset `@PER-CS3x0` in check mode over `src/` and `tests/`, using [`scripts/php-cs-fixer-own.php`](../../scripts/php-cs-fixer-own.php). It is non-circular: the kit's own checker never judges the kit's own source. It exits 1 on any difference and **exits 3 (non-success) even when the raw preset is clean**, because that preset cannot establish the full baseline:

- it cannot separate real violations from the three known false positives (`no_break_comment`, `class_definition`, `method_argument_space`);
- it misses the seven baseline false negatives listed above.

Exact missing coverage for the own source, stated without waiver: the displaced obligations and the seven gaps stay unverified mechanically until P4-02 and P4-03. As an observation, not a waiver, a text search of `src/` and `tests/` at this revision finds no `switch` statement, anonymous class, attribute, `|>` operator or `yield from` in the PHP code (they appear only in strings and documentation), so the unverified constructs do not occur there; that observation is manual and does not replace the mechanical verification. The script is not part of the CI gate: it needs network access and ends with a non-success status by design; wiring it into the gate is part of P4-04.

## Provenance

P4-01 reuses no donor file. The bounded-input behavior of the inventory follows the Phase 3 evidence prototype's refusals (symbolic link, special file, odd names, NUL byte) as a specification, re-implemented in PHP; the AWK prototype is not copied. No runtime dependency is added: the package requires only PHP `^8.4` and the standard `ext-tokenizer`.
