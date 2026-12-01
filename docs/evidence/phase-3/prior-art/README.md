# Prior-art comparison for DEC-006 (Phase 3 supplement)

Before the Owner decides `DEC-006`, the existing Maatify implementations of PER Coding Style 3.1 verification were read, executed on a bounded common set, and compared with the kit's measured strategy B. This is evidence only. The donors were read at their exact commits, never modified, never copied into this repository, and the kit does not depend on any of them ([fetch-donors.sh](fetch-donors.sh) reads them into a scratch directory; blobs are verified only for the six files that carry an expected blob, and the rest are read at the exact commit without an independent blob expectation). The normative standard and the central suite 2.0.0 govern every donor, and a donor's local conventions bind only that donor.

## 1. Sources, provenance, acceptance status

| Donor | Exact source | Files and blobs examined | Acceptance status |
|---|---|---|---|
| php-slug | `474fc1d2f5f9b903f6c184dae1bc04faa527601a` (on `main`) | `tools/ci/verify-per-cs31.php` `d3569fc4…`, `tools/ci/test-per-cs31.php` `59c0f5fd…`, approval JSON, `.php-cs-fixer.php` | reviewed and merged (PRs #50 and #51 merged 2026-11-18); current main |
| php-persistence | `670df1f651ac216070d1e18b2b62facac8d915a4` (on `main`) | `scripts/check-per-cs-3-1.php` `d6654844…`, `tests/Regression/PerCodingStyleDeltaCheckTest.php` `4470a77b…`, `.php-cs-fixer.php`, `DEC-028` | current main (file last changed by the merged Stable 1.0.0 reconciliation, #108) |
| php-return-target | `79b686def2ef284ddbdbcd2239010ae608639ffc` (on `main`) | `scripts/ci/check-per-cs-31-delta.php` `bfb44af5…`, `.php-cs-fixer.dist.php` | current main (RC1 preparation); the script only, no test file at this commit |
| php-rate-limiter | `98e9bb3990cc442e85224a9c0114e7a86d8653fb` (`main`) | `scripts/ci/check-per-cs-31-delta.php` `351f655e…`, `DEC-002`, `.php-cs-fixer.dist.php`, 33 fixtures `tests/Fixtures/PerCs31Delta/{valid,invalid}`, `PerCs31DeltaVerifierTest.php` | current main |
| php-eligibility | PR #52 `a257b4c9ddc5e35d685eafb5a03b25fe75c26638` | `tools/php-style-supplement.php`, three PHPUnit test files, `.php-cs-fixer.dist.php` | **draft and held** (open findings and P5-04 HOLD pending central #223): research and negative evidence only, not accepted, not reopened |

**Lineage.** The php-return-target and php-rate-limiter checkers are the same lineage: both are 1,012 lines and differ in exactly one line (the default scope paths at line 1009), so they are one piece of evidence, not two. Their fixer configs differ only in the Finder directories. **`DEC-002` of php-rate-limiter** (ACTIVE, local to that repository, supersedes its DEC-001) records the finding that a blanket `method_argument_space.on_multiline=ignore` also disabled part of the multi-line argument verification; it removed the override, forbids disabling a PER baseline rule to resolve a conflict, and asks to reshape the source instead. It is a "fix the source" decision, not a suppression mechanism, and it governs only that repository; here it is a warning, not a governing decision.

## 2. Strategies actually in use

| Donor | Fixer configuration | Strategy |
|---|---|---|
| php-slug | `no_break_comment` **disabled**; `method_argument_space` narrowed to `on_multiline=ignore`; `class_definition` untouched | **A** for `no_break_comment`, a **hybrid** (narrow plus re-implement) for `method_argument_space`, nothing for `class_definition` |
| php-eligibility (draft) | `no_break_comment` **disabled**; the other two untouched | **A** for `no_break_comment` only |
| php-persistence | preset unchanged | preset plus a supplemental checker, no workaround for the three false positives |
| php-return-target, php-rate-limiter | preset unchanged | preset plus a supplemental checker; false positives avoided by reshaping the source (`DEC-002`) |

No donor disables or narrows `class_definition`, and none re-implements its declaration-layout obligations (only anonymous-class attribute placement).

## 3. Reusable mechanisms mapped to the DEC-006 obligations

`R` reuse the idea or code shape, `A` adapt (rewrite on `PhpToken`, kit conventions), `Ref` reference only, `X` reject. "Reuse" never means importing a donor file or its conventions: the kit has its own namespace, paths and policy.

| Obligation | php-slug | php-persistence | return-target / rate-limiter | php-eligibility (draft) |
|---|---|---|---|---|
| O1 switch and label identity | **A**: `token_get_all(TOKEN_PARSE)`, switch body and direct case tokens at brace depth 0, ternary-aware colon | **A**: switch body by bracket matching, nested groups skipped, `endswitch` refused | Ref: brace-depth only, not guarded against `match` | Ref: handles `endswitch`, nested switches |
| O2 final case termination | **A**: only a top-level `break/continue/return/throw/goto/exit;`, the last case never rescued by a comment | **A**: same rule, comment never excuses the last case (specimen present) | not covered (a comment on the final case passes) | **A**: final case must terminate |
| O3 clear, ambiguous, contradictory comments | corpus is the most valuable asset (section 6); its natural-language code is **X** | **X** regex only; accepts `No break?` and `Do not fall through` (executed) | **X** whole-body regex; accepts `fall through?` (executed) | **X** regex; accepts `is this a fallthrough?` (executed) |
| O4 multi-line case condition | **A** | **A** | **A** | **A** |
| O5 multi-line anonymous-class attribute | **A** (`new` then attribute, indentation, `class` line) | **A** | A (indentation after `new`) | **A** |
| O6 attribute on the line after `new` | **A** | **A** | **A** | **A** |
| O7 parameter attribute context | partial, in the list checks | not covered | not covered | not covered |
| O8 multi-line token preservation | not applicable (read-only) | not applicable | not applicable | not applicable |
| O9 pipe `\|>` regressions | not covered (a pipe file passes, executed) | **A**: strongest (spacing, leading placement, comment before the pipe, continuation indent) | A: spacing, placement, indent | boundary tests only |
| O10 `yield from` arrays | partial (array bracket) | partial (array bracket) | not covered | not covered |
| O11 traversal and errors | **A**: `TOKEN_PARSE` with parse errors reported, sorted diagnostics; no CLI, fixed repository roots | A: standalone CLI, `file:line: message`; **no `TOKEN_PARSE`**: `<?php $a = (;` passes (executed) | **A**: exit 0/1/2 contract, sorted diagnostics; no `TOKEN_PARSE` | A: exit 0/1, depends on a sibling file not extracted |
| O12 record binding | **A**: four fields (file, case line, label, exact comment) with duplicate detection; no stale or unused detection, and keys depend on the working directory | not covered | not covered | not covered |

Obligations that no donor covers: **O7 blank-line-before-parameter-attribute, O8 token preservation, O9 in slug, O10 in full**. Donor-specific code the kit must not import: repository roots and namespaces, PSR-1 namespace, filename and enum-naming checks (persistence), `clone`, empty-closure and enum-constant checks, and every natural-language comment heuristic.

## 4. Execution on a bounded common set

[donor-matrix.sh](donor-matrix.sh) ([results](results-donor-matrix.tsv)) ran each donor's composed verification (its fixer rule set plus its checker) and the kit's strategy B on **53 specimens**: the 28 shared suite fixtures, the 16 probes and the 9 mixed specimens, on PHP 8.5.13 with the pinned tool. No run errored. The php-rate-limiter delta checker was also run on its own 33 fixtures ([run-delta-fixtures.sh](run-delta-fixtures.sh), [results](results-rate-limiter-fixtures.tsv)): 32 agree with the fixture directory, and `invalid/clone` exits 0 because the donor's test asserts that case as an advisory (`PerCs31DeltaVerifierTest.php` line 19). php-slug's own regression ran unmodified on a copy: **288 PASS, 0 FAIL** (118 named cases and 169 comment cases). The PHPUnit tests of php-persistence and php-eligibility were not run: they need the donors' autoloaders and dependencies, which are outside the extracted material.

| Composition (53 specimens) | correct | false positives | false negatives |
|---|---:|---:|---:|
| kit strategy B alone | 46 | 0 | 7 |
| php-slug (fixer rules plus verifier) | 45 | 2 | 6 |
| php-persistence (preset plus checker) | 43 | 10 | 0 |
| php-return-target lineage (preset plus checker) | 42 | 9 | 2 |
| php-eligibility draft (`no_break_comment` off plus supplement) | 43 | 5 | 5 |

- **A for `no_break_comment` works in the donors.** Under php-slug's configuration all nine fall-through suite fixtures are correct, including the missing, final-case and question fixtures. php-eligibility is correct on seven of the nine and rejects the reviewed and Arabic fixtures because it has no record mechanism.
- **The donors never solve the `class_definition` false positive**: the multi-line anonymous-class attribute is rejected in all four combinations, and `method_argument_space` keeps its blank-line false positive in every donor except php-slug.
- **php-slug's `method_argument_space` hybrid fixes the blank-line false positive but displaces an obligation it does not re-implement**: `parameter-attribute-inline-multiline` is a false negative in its combination, which is exactly the weakness `DEC-002` of php-rate-limiter describes.
- **What was executed and what is inferred.** The matrix runs each donor's composition and the kit's strategy B **separately**. It does not run strategy B together with a donor checker. The statement that a donor checker would cover the supplemental gaps (php-persistence rejects every one of them in its own run, php-slug all but the three pipe gaps) is an inference from those recorded outcomes, not a tested composition, and both donors add repository-convention false positives (the namespace rule, a narrower wording regex), so only the mechanisms are reusable, not the files. The donor results use each donor's actual checker with reconstructed fixer rule sets (from its config) and, for php-eligibility, a stub for the sibling file that its supplement requires and that was not extracted; they are observations, not a qualification of any proposed hybrid.

## 5. Where B is still needed, and where A is cheaper

- **`no_break_comment` → A.** One token-based owner of the switch, label, termination and claim logic, reusing suitable php-slug and php-persistence mechanisms and regression cases (adapted to the kit, not copied, and without their repository policy), rather than another diff-based comment matcher. It must replace the **whole** displaced obligation, including every case the upstream rule covered, under the composed command. Alternative switch syntax, real termination analysis, nested scopes and exact comment and record identity need production tests, and no heuristic or false-positive burden is accepted merely because a donor has it. The donors' wording heuristics are not reused.
- **`class_definition` → B stays.** No donor re-implements its obligations and no donor solves the false positive, so there is no prior art that lowers the cost of A. The kit's differential classification, with its token preservation still unproven (executable witness `known-limitations.sh`) and its Phase 4 `PhpToken` proof, remains the only measured approach.
- **`method_argument_space` → B stays.** The only A-style prior art (php-slug) has the measured gap above and the `DEC-002` warning. Its ~70 argument-layout specimens are a regression source for Phase 4, not something that lowers the cost of A without the gap.

## 6. The fall-through context contract against php-slug's adversarial corpus

[dump-slug-corpus.sh](dump-slug-corpus.sh) extracts php-slug's 169 comment cases, each with the donor's own expected verdict, from a temporary copy of its test. [corpus-worker.sh](corpus-worker.sh) puts each in the donor's template (made otherwise conformant) and runs the kit's strategy B. The donor's expectations are the donor's own, not an independent ruling of the standard.

**A proposal that is withdrawn.** The first version of this section proposed that a claim be the only comment of its adjacent group, with a record for every extra comment. That adds a restriction that PER-CS 3.1 does not require, so it is **withdrawn** and is not a candidate for default verification. Its recorded results are kept as history in [results-slug-comment-corpus.tsv](results-slug-comment-corpus.tsv), with a defect that the review exposed in the harness itself: the record line was computed one line too high (the conformant template puts the case label on line 6, not 7), so every record-bearing case was rejected as stale. The numbers of that file ("rejects 60 of 61") therefore overstated the strictness and must not be quoted.

**The narrow contract** (normative text in `DEC-006` part 2, prototype behavior in the main evidence README): three outcomes (accept, a proven violation, unresolved with exit 3 as a non-success gate that is not a proven violation); a clear claim, or an unusual explicit claim covered by its record, stays compliant next to ordinary comments, unrelated questions and quotations of the case's own literal; a known contradiction cannot pass with any record; adjacency alone is never a reason for rejection. **The prototype only approximates it**: its closed trigger set cannot tell a contradiction from an unrelated flow word, so it reports every flagged neighbor as unresolved, and its context record can resolve it, which the contract forbids for a contradiction (witnesses 2 to 4 in `known-limitations.sh`, withdrawn as acceptance criteria). The numbers below are therefore donor-relative measurements of the prototype, not a qualification of the policy.

Results with the corrected harness ([results](results-slug-comment-corpus-narrow-contract.tsv)):

| donor expects | kit accepts | kit unresolved (exit 3) | kit violation (exit 8) |
|---|---:|---:|---:|
| reject (108) | **0** | 96 | 12 |
| accept (61) | 15 | 44 | 2 |

- **No donor-rejected case is accepted.** Intermediate versions of the narrow contract had fail-open cases (9, then 2, then 3): a quotation equal to the case's own literal with no attributing words, a question about whether the case continues, and recorded claims whose own wording says the next case is skipped or must not execute. Each is now covered by a control and closed without a single-comment rule.
- **Adjudication of representative outcomes against the standard.** `Deliberate fall-through.` alone, with an unrelated comment, an unrelated question, or an `Output:` quotation of the case's own literal: accepted (the standard requires a clear comment and says nothing against neighbors). A clear claim next to `Break here.`, `Stop here before the next case.`, `Do not enter the next case.` or `The next case will not execute.`, in either order, wrapped, or across a blank line: unresolved, because the claim is no longer clear; a known contradiction never passes any record or reviewer attestation, and a record may only attest a genuinely clear and consistent interpretation (the measured prototype behavior, including its limits, is in the main evidence README and in `known-limitations.sh`). A clear claim next to an unrelated comment that happens to contain a flow word (`Return home immediately.`): the contract says accept, the prototype reports unresolved (the donor accepts); this is a prototype limitation and a measured burden, not a policy. An unusual explicit wording (`No break: continue to the next case.`) without a record: a violation (2 cases); with its exact record: accepted. A recorded claim that opposes the next case in its own words: unresolved in the prototype (the contract forbids a record to override it).
- **44 donor-accepted cases are unresolved**, and 2 are violations because their wording is not in the closed list and has no record. That is a material **non-success burden** of the prototype, not a set of false positives that it solved, and not a claim that those 46 cases violate PER-CS 3.1. Part of it is the prototype's inability to tell an unrelated flow word from a contradiction; the contract says such neighbors need no record.
- The full corpus remains valuable Phase 4 regression input. No heuristic of the donor's natural-language code is reused.

## 7. The token invariant: what is and is not proven

No donor rewrites source, so none has a token-preservation proof (O8 is a gap in all of them), and no donor mechanism changes the earlier counterexample. **The study does not prove token preservation.** The prototype's `class_definition` check only compares the added line with the expected join of the removed lines (line break and next line's indentation), and that comparison still accepts a join inside a multi-line string literal, which changes the literal's bytes. The executable witness is [known-limitations.sh](../known-limitations.sh) (the prototype exits 0 on it); it is preserved as a known false accept, together with the list of production negative controls that remain mandatory: an edit inside any literal, heredoc or nowdoc; token kind changes that keep the text (`1 . 2` and `1.2`); a recognized diff whose blocks are not all accounted for; alternative switch syntax; a string spanning lines in a case body; claims inside nested blocks; labels that belong to another construct. The architecture B is accepted only when real token kind and exact content and complete edit and context accounting are proven by the production checker on `PhpToken`. Two donor lessons are adopted into the specification: use `TOKEN_PARSE` and report parse errors (php-persistence's checker passes a syntactically invalid file), and bind approvals to the owning case line rather than to the working directory (php-slug's keys depend on `getcwd()`).

## Limitations

- The donor checkers were run on specimens, not on their own repositories' full source; repository-specific conventions produce false positives that are not defects of the donors.
- The donors' PHPUnit suites for php-persistence and php-eligibility and the php-return-target tests (none exist at that commit) were not run. php-slug's regression and php-rate-limiter's fixtures were.
- php-eligibility #52 is draft and held; nothing here accepts or reopens it.
- No donor repository was changed, no dependency was added, no code was ported, and the central suite and standard were not touched. All results are for tool 3.95.32 on PHP 8.5.13.
