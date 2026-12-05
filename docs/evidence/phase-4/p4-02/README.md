# P4-02 evidence: the strategy A switch checker

Evidence for `src/CaseFlow/` (the production checker that owns the mechanical part of the PER-CS 3.1 section 5.2 obligation that the upstream `no_break_comment` rule is disabled for, strategy A of `DEC-006`, carried forward by `DEC-008`). It is evidence about this one check, not about the composed verification: a successful result here is never a success for the verification as a whole, it is not a statement that the meaning of any comment was verified (that stays with ordinary code review, `DEC-008`), and the suite result below is a **scoped** result, not the suite's full 28 of 28.

## Provenance and reuse

| Source | Exact identity | Used for |
|---|---|---|
| php-slug | commit `474fc1d2f5f9b903f6c184dae1bc04faa527601a`, `tools/ci/test-per-cs31.php` blob `59c0f5fd911b17e43414f336f835bb5a891bfb9f` (checker `tools/ci/verify-per-cs31.php` blob `d3569fc46a0324dd99f3445d8204e74b51ab59a3`) | the corpus: 169 fall-through comment cases and the 33 switch-related structural cases, each with the donor's own expected verdict |
| php-persistence | commit `670df1f651ac216070d1e18b2b62facac8d915a4`, `tests/Regression/PerCodingStyleDeltaCheckTest.php` blob `4470a77b8f26a2e76bbc9aa2daf2a1c4e8bd4b25` | regression inputs: the switch and case snippets of its valid and invalid providers, adapted in `tests/Unit/PersistenceSwitchInputsTest.php` |
| shared PER-CS suite 2.0.0 | central `028ae948ee1750d7ecb212991dd70049cd42d079`, copied under `docs/evidence/phase-3/suite` | the 13 `rule: 5.2` fixtures, run in `tests/Unit/SuiteSwitchFixturesTest.php` |

The donors are read at their exact commits into a scratch directory by `docs/evidence/phase-3/prior-art/fetch-donors.sh` and `dump-slug-corpus.sh`. No donor file, namespace, policy, natural-language heuristic or dependency is used, and nothing of the Phase 3 AWK prototype is copied. The ideas that the donors and the Phase 3 prototype showed and that this implementation re-implements from the contract are: ownership of labels by structure (matched groups and nested switches skipped whole, instead of a brace-depth scan), a ternary-aware label colon, a four-field exact-occurrence record, and the three outcomes. The donors' verdicts are their own policy and are **not** normative: every difference below is adjudicated against `DEC-006` part 2 and section 5.2.

Reproduce (the donors are cloned or read through the GitHub API by the Phase 3 scripts):

```sh
bash docs/evidence/phase-3/prior-art/fetch-donors.sh "$SCRATCH/donors" "$PARENT_OF_LOCAL_CLONES"
bash docs/evidence/phase-3/prior-art/dump-slug-corpus.sh "$SCRATCH/donors" "$SCRATCH/corpus"
php scripts/evidence-slug-corpus.php "$SCRATCH/corpus" results-slug-comment-corpus.tsv results-slug-structural-switch.tsv adjudication-slug-donor-rejected.tsv
```

## What the checker decides

See the class documentation of `SwitchChecker`, `FallThroughWording`, `SwitchLocator` and `TerminationAnalyzer`. In short: real switch, label and comment tokens (brace and alternative syntax, nested switches, ternary labels; `case` in an enum, `default` in a `match`, strings, heredocs and comments are never labels); a non-empty case must end with a proven terminator or carry a valid claim; the final case must terminate and carry no claim even with a record; a claim in a multi-line block comment is unresolved; clear wording is the normative closed pattern; uncertain wording is a violation even with a record; unusual wording needs an exact four-field record and is unresolved if its own wording opposes a fall-through; a neighbor that names a break, or that names `case`/`switch` and negates or asks whether control enters it, is a contradiction that no record overrides; a neighbor that names `case`/`switch` with an avoidance verb needs an exact five-field context record; a case condition that spans lines must be wrapped in parentheses.

**The mechanical tests for "contradiction versus other neighbor" are a fixed, tiered set, not a growing keyword list** (`FallThroughWording` documents each list and a unit test pins it). Comments that name none of `break`, a fall-through form, `case` or `switch` are **not flagged**; that is the absence of a finding, not a judgement that they are unrelated. Whether free prose is clear and consistent with the claim is ordinary code review's judgement (`DEC-008`).

## Results

### Slug comment corpus (169 cases), adjudicated against DEC-006

Per-case rows: [results-slug-comment-corpus.tsv](results-slug-comment-corpus.tsv). Produced by `scripts/evidence-slug-corpus.php`.

| Donor | Kit verdict | Cases | Adjudication |
|---|---|---:|---|
| accepts (61) | accept | 49 | agree |
| accepts | unresolved | 10 | non-success burden: the neighbor names `case`/`switch` and either uses only an exit verb (`return`, `exit`, `instead`...), with no negation, avoidance verb or question about entering the case (unresolved until an exact context record attests the pair), or negates, avoids (`skip`, `stop`, `bypass`...) or asks whether control enters the case (a mechanical contradiction that no record can override). The counts are the recorded results of the run at the head named below; the wording of the rule is the current one after F8-01. The prototype left 44 unresolved here; 10 remain |
| accepts | violation | 2 | unusual wording without a record (`No break: continue to the next case.`, `We intentionally omit the break so the following case executes.`): not the closed pattern and no record, so a violation under the contract |
| rejects (108) | violation | 12 | agree |
| rejects | unresolved | 43 | agree (non-success, never accepted) |
| rejects | accept | 5 | mechanical accept, human adjudication **UNRELATED**: ordinary prose about going home or on site (`Return home(immediately).`, `Return on-site(immediately).` and three variants) |
| rejects | accept | 18 | mechanical accept, human adjudication **CONTRADICTORY**, a **disputed pass**: the neighbor states that control returns or stops here (`We must return immediately.`, `This branch must return false.`, `We must return directly from the current function.`) beside a claim that control continues. It names none of `break`, a fall-through form, `case` or `switch`, so no closed test flags it |
| rejects | accept | 30 | mechanical accept, human adjudication **AMBIGUOUS**, a **disputed pass**: a return instruction or expression (`Return baseLimit + 1.`, `Return limit << width.`), or a quotation of one, that cannot be told from unrelated prose without reading its meaning |
| rejects | accept, other | 0 | the harness fails (`NEEDS-ATTENTION`, exit 1) if a donor-rejected case is accepted without a row in the human adjudication, if an operational error occurs, or if an adjudication row is duplicate, malformed, stale or out of range (checked against the actual accepted donor-reject set) |

The per-case TSV keeps the mechanical verdict, the relation to the donor, and the human semantic judgement in separate columns. The adjudication is a committed person's judgement with a basis per row ([adjudication-slug-donor-rejected.tsv](adjudication-slug-donor-rejected.tsv)), not a predicate of the checker (an earlier harness derived the class from the checker's own keyword test, which proved nothing). The 169 cases and the counts are unchanged.

**The 48 disputed passes are not conforming results and are not normatively accepted.** The checker is a mechanical gate with a stated proof boundary: it flags what its closed tests establish and does not certify the meaning of prose. Under `DEC-008` the meaning of those comments is owned by ordinary code review; the evidence records the mechanical result and the human judgement side by side and changes no donor expectation. Recorded claims in a script the English tests cannot read (the central Arabic fixture) are accepted on the record's authority as human semantic evidence for that occurrence, not as a mechanical proof of their meaning.

Historical measurement of the prototype for the donor-accepted cases: 15 accepted, 44 unresolved, 2 violations (retained for comparison). Now: 49 accepted, 10 unresolved, 2 violations. The 2 violations are the same two cases and are contract outcomes, not solved false positives; the 10 are a remaining burden, not a policy qualification. The donor-rejected cases are no longer accepted by the checker when a contradiction names the construct, including a contradiction wrapped across comment lines and a question about whether control enters the next case.

### Slug structural switch cases (33)

[results-slug-structural-switch.tsv](results-slug-structural-switch.tsv). 20 donor-accepted cases are accepted; of 13 donor-rejected cases, 8 are violations and 3 are unresolved. Two are accepted and are donor policy, not PER-CS requirements: `reject wrapped case body` (a `case 1: { ... }` block body) and a comment `// Do not enter the next case.` placed before the code of the case, outside the boundary region, with a valid claim after it. One donor-rejected case, `reject termination followed by statement` (`break;` followed by code), is **unresolved**: unreachable code after a terminator is neither a fall-through nor the clean ending, so it is not reported as either. `reject nested loop break as case termination` is unresolved as well: a loop as the last statement cannot be proven to terminate or not.

### Shared suite 2.0.0, `rule: 5.2` only (scoped)

`tests/Unit/SuiteSwitchFixturesTest.php`: all 13 fixtures of rule 5.2 get the specified result through this one check: 6 specified as passing are accepted (with their reviewed records where the fixture carries one) and 7 specified as failing are proven violations. This is **not** the suite's FULL 28 of 28: the other 15 fixtures (pipes, attributes, `yield from`, class and argument layout) are outside this check, and only the composed command can qualify the whole suite in Phase 5.

### Retained research witnesses and the donor-relative burden

- **Witness 2** (a contradiction waived by a matching context record): `U:SWITCH_CLAIM_CONTRADICTED`, the record is reported unused. `testWitnessTwo...`, plus `Break here.` in either order and behind a blank line.
- **Witness 3** (a claim that opposes the next case, attested by its own record): `U:SWITCH_CLAIM_OPPOSES`. `testWitnessThree...`.
- **Witness 4** (an unrelated flow-word neighbor): accepted without a record. `testWitnessFour...`.
- The measured burden above replaces the prototype's 15/44/2.

### Mutation controls

`scripts/tests/mutation-switch-checker.php` (`composer test:mutation`): 34 mutants at the real decision boundaries (a jump stops terminating, code after a terminator counts as the ending, an `if` without `else` terminates, a loop's nested break counts for the outer case, the final-case claim, uncertain wording, the record on an opposing claim, the contradicting neighbor, explicit negation and explicit avoidance, the unrelated neighbor, the context record and its one-comment binding, the bare multi-line condition and its wrapped test, comment line breaks inside a condition, the misplaced claim, the multi-line block comment, stacked empty labels, the ternary colon, nested-switch leakage, the clear pattern, the claim vocabulary, the record line, one record authorizing several occurrences, label bytes, malformed records, wrapped neighbors, the transfer question, group matching and punctuation by token kind, `exit(...)`, a claim excusing unreachable code or an unanalysed structure). Each run is the complete unit suite of a disposable copy of the whole tree, started with a clean environment. A mutant is killed only by an ordinary assertion failure (`tests/MutationVerdict.php`, unit-tested): exit status 1, the baseline's test count, no skip, at least one FAIL line and no ERROR line. A mutant that breaks the program instead (parse error, type error, crash, truncated run, an ERROR beside a FAIL, another exit status) is INVALID even when an assertion also failed and fails the script, and so does a survivor or an unmatched replacement. Copy, directory and write failures stop the run. The baseline must pass fully first.

### Runner integrity

`scripts/tests/verify-runner-ignores-overrides.php` (`composer test:runner-integrity`): the real `tests/run.php` reads no environment override. The control runs it clean and with the override names that an earlier revision honoured set to hostile values, and fails unless both runs have the same status and test count. Before the correction, `PER_CS_KIT_SRC` and `PER_CS_KIT_TEST_FILTER` could redirect the source or select a subset of the full-suite invocation.

### Review R0 corrections (F8-01 to F8-04), with the failing witnesses

Each new test failed against the previous head (13 failures: checker, ledger and analyzer tests) and passes now. F8-01: an explicit avoidance (`Skip the next case.`) is an uncancellable contradiction even with a matching record. F8-02: label text keeps the bytes of its literals (`'a b'` and `'a  b'` differ); a record binds one occurrence by byte offset, a record matching two distinct occurrences is `RECORD_AMBIGUOUS` (unresolved), a record attests exactly one neighbor comment and never a joined group. F8-03: `exit(...)` / `die(...)` are callables and do not terminate (they fall through, so an undocumented one is a violation); an unsupported structure is reported even when a claim is present; code after a terminator is `SWITCH_UNREACHABLE_CODE`, never excused by a claim; group and punctuation matching is by token kind (`echo "{$x}}";`, `"$a;$b"` and `"$a:$b"` no longer end a switch, a statement or a label); any line break inside a case condition, nested groups included, requires wrapping parentheses (wrapped and unwrapped pairs, call, grouped, comment and literal boundaries). F8-04: see runner integrity, the full-suite mutation runner, and the corpus harness above.

## Not covered by this check (open, unchanged)

Strategy B for `class_definition` and `method_argument_space`; the five baseline gaps that are not about switch (`|>` spacing, anonymous-class attribute on the `new` line, the two section 5 pipe cases, `yield from` with a broken array); the base-preset lane; real compile validation; alternate-suffix source selection; layout details of a case condition's closing parenthesis; the composed command; native PHP 8.6 qualification of the base tool. Full verification is still incomplete (`RequiredChecks`), so no run can be reported compliant.

### Review R2 corrections (Owner decision on the proof boundary, `DEC-008`)

- `DEC-008` supersedes `DEC-006` as a whole record, carries every unchanged provision forward and narrows only what the automated check claims to prove: structure, termination, position, a required clear or exactly reviewed claim, and mechanically established contradiction; free-prose meaning stays with ordinary code review. No code path of the checker changed for this; the claims in the class documentation, ledger, `RequiredChecks`, evidence and PR description were corrected.
- F8-04 cleanup: the mutation verdict rejects an ERROR beside a FAIL and requires exit status 1 (`MutationVerdictTest`); the corpus harness keeps operational errors out of donor agreement, rejects duplicate and malformed adjudication rows, and detects stale rows against the actual accepted donor-reject set (negative controls run: a duplicate row exits 2, a stale or out-of-range row and a missing row exit 1).
