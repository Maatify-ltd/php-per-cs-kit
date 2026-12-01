# Phase 3 evidence: strategy for the three false-positive workarounds

Evidence for [`DEC-006`](../../decisions/DEC-006-workaround-strategy-and-fall-through-comment-rule.md). It contains no production code. The scripts are study harnesses in shell and awk, and the PHP files under `probes/` and `mixed/` are study specimens, not maintained library code. Nothing here is a PER-CS conformance claim or a security qualification. The pinned tool is `friendsofphp/php-cs-fixer` 3.95.32 with `@PER-CS3x0`, run by PHP 8.5.13 (every suite fixture must parse). The suite is the shared PER-CS suite 2.0.0 at central `028ae94`, copied byte for byte into [suite/](suite/) (blob-checked by the harness).

## Question

The base preset rejects valid PER-CS 3.1 code in three rules (`no_break_comment`, `class_definition`, `method_argument_space`) and accepts violations elsewhere. DEC-062 allows a narrow workaround per false positive provided that every obligation it displaces stays verified through the composed command. Which strategy: **A** (disable the rule and re-implement its obligations), **B** (keep the rule and suppress only the exact false-positive pattern), **configuration narrowing**, or a mix per rule?

## 1. The suite through the baseline and the variants

[suite-matrix.sh](suite-matrix.sh) runs every fixture through one composed command and records the verdict of each one (the suite's own runner stops at the first mismatch). The baseline reproduces the central suite's table exactly: 7 false positives (five fall-through wordings, the multi-line anonymous-class attribute, the blank line before a parameter attribute) and 7 false negatives (final case without termination, bare multi-line case condition, `|>` without spaces, two pipe regressions, anonymous-class attribute on the `new` line, invalid `yield from` array). Raw rows: [baseline](results-suite-baseline-preset.tsv) and [variants/](variants/).

| Variant | correct | false positives | false negatives |
|---|---:|---:|---:|
| baseline preset | 14 | 7 | 7 |
| disable `no_break_comment` | 14 | 2 | 12 |
| disable `class_definition` | 15 | 6 | 7 |
| disable `method_argument_space` | 14 | 6 | 8 |
| **A: disable all three** | 15 | 0 | 13 |
| narrow `method_argument_space` `attribute_placement=ignore` | 13 | 7 | 8 |
| narrow `method_argument_space` `attribute_placement=same_line` | 14 | 7 | 7 |
| narrow `method_argument_space` `on_multiline=ignore` | 14 | 6 | 8 |
| narrow `class_definition` `inline_constructor_arguments=true` | 14 | 7 | 7 |
| **B: differential classification** | 20 | 0 | 8 |

- **Configuration narrowing eliminates nothing.** No option of the two configurable rules removes a false positive without disabling an obligation (`on_multiline=ignore` fixes the blank-line case and loses the multi-line attribute control). `no_break_comment` has no option for the comment wording.
- **A fixes every false positive and displaces 6 suite obligations** (five fall-through checks and one parameter-attribute control, 13 false negatives in all): the suite itself shows A's cost. `class_definition` and `method_argument_space` also carry obligations that the suite does not exercise, shown next.
- **B fixes every false positive and displaces nothing it had caught.** Of its 8 false negatives, 7 are the baseline's own gaps (the supplemental checker's work). The eighth, `fall-through-final-case`, was "correct" in the baseline for the wrong reason: the preset rejected its first case, which is valid, and never saw the real violation in its final case (the suite README says so). B removes that false positive, and the final-case obligation then belongs to the supplemental checker.

## 2. Obligations that disabling a rule displaces

[probe-matrix.sh](probe-matrix.sh) runs 16 probes (a valid and invalid specimen per obligation, with the expected verdict from the PER-CS 3.1 section it exercises) through the whole preset and through the preset with one rule disabled: [results-probe-matrix.tsv](results-probe-matrix.tsv). Every valid probe is accepted by the preset. An invalid probe that the preset rejects and the disabled variant accepts is a displaced obligation.

| Rule disabled | Displaced obligations shown | What A would have to re-implement |
|---|---|---|
| `class_definition` | 4 of 5 invalid probes: anonymous-class keyword spacing, space before the parenthesis, first `implements` item on the same line, two interfaces per line | §4.1 and §8 class and anonymous-class declaration layout |
| `method_argument_space` | 5 of 5: space before comma, none after, several after, partly multi-line call, declaration spacing | §4.5, §4.7 and §12.2 argument and parameter spacing, splitting and attribute placement |
| `no_break_comment` | 6 suite fixtures (above) | §5.2 clear comment on every deliberate fall-through, and none on the final case |

[corpus-prevalence.sh](corpus-prevalence.sh) ([results](results-corpus-prevalence.tsv)) ran each rule alone, read-only, over the `src` of 21 consumer manifests' repositories (1,844 PHP files): `no_break_comment` flags 0 files, `class_definition` 52 files (60 blocks) and `method_argument_space` 5 files. The rules fire on real code, so the obligations are not hypothetical.

## 3. Strategy B as a differential check (prototype)

[differential-b.sh](differential-b.sh) first runs the preset **without** the three rules on a disposable copy: any change is an ordinary violation, so a real violation next to a false-positive pattern is never hidden. It then runs each of the three rules alone on a copy of the unchanged source, diffs with `-U1`, and classifies every changed block: only a block that matches that rule's exact false-positive pattern is suppressed (a deleted blank line before a `#[` line; a multi-line attribute joined into one line; a replaced or inserted fall-through comment that is clear, not a question, directly before another `case`, and not on the final case). Anything else is a violation. It never uses a file name, a rule name or a hunk as the reason to suppress.

[mixed-matrix.sh](mixed-matrix.sh) ([results](results-mixed-matrix.tsv)) puts a false-positive pattern next to a real violation (in another construct, the same hunk, inside the pattern itself) or makes an almost-matching pattern:

| Specimen | A (disable three) | B (differential) |
|---|---|---|
| M1 false-positive attribute plus a real anonymous-class spacing violation | accepted (wrong) | rejected |
| M2 blank-line pattern plus an adjacent argument-spacing violation | accepted (wrong) | rejected |
| M3 clear comment plus a missing comment in the same switch | accepted (wrong) | rejected |
| M4 attribute pattern with bad indentation inside the attribute | rejected | rejected |
| M5 several false-positive patterns only | accepted | accepted |
| M6 blank-line pattern with two blank lines | accepted (wrong) | rejected |
| M7 fall-through comment on the final case | accepted (wrong) | accepted (wrong): a supplemental-checker gap |
| M8 question comment | accepted (wrong) | rejected |
| M9 comment not at the case boundary | accepted (wrong) | rejected |

[operational-controls.sh](operational-controls.sh) proves, for the composed prototype: the project is byte-identical after a pass and a fail run and no cache or tool file is left in it; exit 0 accepts, 8 reports violations, and 2 is an error; the output is identical across working directories and `TMPDIR`; paths with spaces work; and every tool or input error exits 2, never 0 or 8 (a crash, a tool that refuses the PHP version, a lint error, a configuration error, a signal kill, a missing binary, a missing `src`, a syntax error). The syntax-error control found a real defect: `php-cs-fixer fix` exits 0 when a file could not be linted and was left unfixed, so the prototype now scans for that report. 15 controls pass.

## Limitations

- The prototype is shell and awk over the tool's own diff. It is a research artifact and the design basis for Phase 4, not the production checker (which the Roadmap builds on `PhpToken`).
- Everything ran on PHP 8.5.13 with tool 3.95.32. B depends on the tool's output shapes for that version, so a later tool version needs the suite, the probes and the mixed controls rerun (the compatible-range decision in `DEC-005` already requires lowest and latest requalification).
- The probe set is small (16 probes) and shows displaced obligations, not all of them. The kit still owes its own fixtures per displaced obligation under DEC-062.
- The wording list for clear fall-through comments is a deliberate closed English list. Other wording, including Arabic, needs a review record.
- The suite is finite and does not prove PER-CS 3.1 conformance, and this study retires no workaround.
