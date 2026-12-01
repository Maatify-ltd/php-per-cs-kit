# Phase 3 evidence: strategy for the three false-positive workarounds

Evidence for [`DEC-006`](../../decisions/DEC-006-workaround-strategy-and-fall-through-comment-rule.md). It contains no production code. The scripts are study harnesses in shell and awk. The PHP files under `probes/` and `mixed/`, and the one-line stub tools that the controls write, are study specimens, not maintained library code, and no style waiver is introduced. Nothing here is a PER-CS conformance claim or a security qualification. The pinned tool is `friendsofphp/php-cs-fixer` 3.95.32 with `@PER-CS3x0`, run by PHP 8.5.13 (every suite fixture must parse). The suite is the shared PER-CS suite 2.0.0 at central `028ae94`, copied byte for byte into [suite/](suite/) (blob-checked by the harness). Exact executables: [toolchain.md](toolchain.md).

**History.** The first revision of this study (head `06e28b2`) is preserved unchanged in [history-R0-06e28b2/](history-R0-06e28b2/). The independent review of that head found defects in the prototype and in some evidence semantics. This revision (R1) fixes them, reruns the affected matrices, and says where the earlier numbers differ.

## Question

The base preset rejects valid PER-CS 3.1 code in three rules (`no_break_comment`, `class_definition`, `method_argument_space`) and accepts violations elsewhere. DEC-062 allows a narrow workaround per false positive provided that every obligation it displaces stays verified through the composed command. Which strategy: **A** (disable the rule and re-implement its obligations), **B** (keep the rule and suppress only the exact false-positive pattern), **configuration narrowing**, or a mix per rule?

## Status semantics of the evidence

Only exit 8 is a style violation of `php-cs-fixer check` and of the composed prototype; exit 0 is a clean result; **any other non-zero status is an error and is reported as `ERROR` with its raw status**, never as a verdict. This corrects the first revision, in which the suite matrix counted exit 1 as a rejection, the probe matrix counted any non-zero preset status as a rejection, the corpus script hid every failure with `|| true`, and the mixed matrix mapped every non-zero status on an accept to a false positive. Rerun results are unchanged for the raw tool (it only ever returned 0 or 8 here) and no run produced an `ERROR`; the corpus run now stops on any other status.

## 1. The suite through the baseline and the variants

[suite-matrix.sh](suite-matrix.sh) runs every fixture through one composed command and records the verdict of each one (the suite's own runner stops at the first mismatch). The baseline reproduces the central suite's table exactly: 7 false positives (five fall-through wordings, the multi-line anonymous-class attribute, the blank line before a parameter attribute) and 7 false negatives (final case without termination, bare multi-line case condition, `|>` without spaces, two pipe regressions, anonymous-class attribute on the `new` line, invalid `yield from` array). Raw rows: [baseline](results-suite-baseline-preset.tsv) and [variants/](variants/).

| Variant | correct | false positives | false negatives | errors |
|---|---:|---:|---:|---:|
| baseline preset | 14 | 7 | 7 | 0 |
| disable `no_break_comment` | 14 | 2 | 12 | 0 |
| disable `class_definition` | 15 | 6 | 7 | 0 |
| disable `method_argument_space` | 14 | 6 | 8 | 0 |
| **A: disable all three** | 15 | 0 | 13 | 0 |
| narrow `method_argument_space` `attribute_placement=ignore` | 13 | 7 | 8 | 0 |
| narrow `method_argument_space` `attribute_placement=same_line` | 14 | 7 | 7 | 0 |
| narrow `method_argument_space` `on_multiline=ignore` | 14 | 6 | 8 | 0 |
| narrow `class_definition` `inline_constructor_arguments=true` | 14 | 7 | 7 | 0 |
| narrow `no_break_comment` `comment_text="Deliberate fall-through"` | 14 | 6 | 8 | 0 |
| narrow `no_break_comment` `comment_text="Falls through intentionally."` | 14 | 6 | 8 | 0 |
| **B: differential classification (R1)** | 21 | 0 | 7 | 0 |

- **Configuration narrowing eliminates no false positive in general.** No option of `class_definition` or `method_argument_space` removes a false positive without disabling an obligation (`on_multiline=ignore` fixes the blank-line case and loses the multi-line attribute control). `no_break_comment` **does** have one option, `comment_text`, but it is a single string: it accepts exactly one wording, so the three suite wordings that differ from it remain false positives (6 of 7), and the rule then rejects the other wording that the first revision wrongly called "no option". The R0 claim "no option" is corrected here.
- **A fixes every false positive and displaces 6 suite obligations** (13 false negatives in all). `class_definition` and `method_argument_space` also carry obligations that the suite does not exercise (section 2).
- **B (R1) fixes every false positive and its 7 false negatives are exactly the baseline's own gaps** (the supplemental checker's work). In R0, B scored 20/0/8: its extra false negative, `fall-through-final-case`, was "correct" in the baseline for the wrong reason and is now rejected correctly by the independent claim check (section 3).

## 2. Obligations that disabling a rule displaces

[probe-matrix.sh](probe-matrix.sh) runs 16 probes (a valid and invalid specimen per obligation, with the expected verdict from the PER-CS 3.1 section it exercises) through the whole preset, through the preset with one rule disabled, and through strategy B: [results-probe-matrix.tsv](results-probe-matrix.tsv). Every valid probe is accepted by the preset and by B. An invalid probe that the preset rejects (exit 8) and the disabled variant accepts is a displaced obligation. **B rejects all 10 invalid probes and accepts all 6 valid ones (16 of 16)**, including the 9 that the disabled variants lose. Probes are a sample, not an enumeration.

| Rule disabled | Displaced obligations shown | What A would have to re-implement |
|---|---|---|
| `class_definition` | 4 of 5 invalid probes: anonymous-class keyword spacing, space before the parenthesis, first `implements` item on the same line, two interfaces per line | §4.1 and §8 class and anonymous-class declaration layout |
| `method_argument_space` | 5 of 5: space before comma, none after, several after, partly multi-line call, declaration spacing | §4.5, §4.7 and §12.2 argument and parameter spacing, splitting and attribute placement |
| `no_break_comment` | 6 suite fixtures | §5.2 clear comment on every deliberate fall-through, and none on the final case |

[corpus-prevalence.sh](corpus-prevalence.sh) ([results](results-corpus-prevalence.tsv)) ran each rule alone, read-only, over the `src` of 21 consumer manifests' repositories (1,844 PHP files): `no_break_comment` flags 0 files, `class_definition` 52 files (60 blocks) and `method_argument_space` 5 files. The rules fire on real code. The run stops on any tool status other than 0 and 8.

## 3. Strategy B as a differential check (prototype, R1)

[differential-b.sh](differential-b.sh) and [classify.awk](classify.awk). Exit 0 accepts, 8 reports violations, 2 is an error. The project is only read.

1. **Other rules.** The preset **without** the three rules runs on a disposable copy. Any change is an ordinary violation, so a real violation next to a false-positive pattern is never hidden.
2. **Each overridden rule alone**, on a copy of the unchanged source, diffed with `-U1`. A changed block is suppressed only if it matches that rule's pattern **in its structural context** and preserves every non-whitespace token:
   - `method_argument_space`: exactly one deleted blank line, between a line ending in `,` and a `#[` line, and **inside a `function` or `fn` parameter list** (found by scanning the original source's parentheses).
   - `class_definition`: a multi-line `#[...]` attribute joined into one line, where the original attribute chain follows a line ending in `new` and precedes `class` (an anonymous class), and the removed and added text are equal after removing whitespace **only outside quoted strings**.
   - `no_break_comment`: a replaced or inserted `// no break` where the existing comment is clear or reviewed under the policy, directly before another `case`/`default`, and not on the final case.
3. **Independent fall-through claim check**, not based on any tool diff. Every comment of the original that claims a fall-through must satisfy the wording and position policy. This is needed because the upstream fixer is silent on some ambiguous comments (see below).
4. **File universe and errors.** Every regular file of `src` is examined in a deterministic order; a symbolic link is refused; a file added or removed by the tool, a diff status above 1, a classifier failure, an unreadable file or a tool error is exit 2. The R0 prototype lost this property (next section).

**Upstream behavior shown with the real tool.** `no_break_comment` on `// no break?` and on `// no break maybe` exits 0 (the fixer reports nothing), while `// No break`, `// Falls through intentionally.` and `// something else` exit 8. Its `comment_text` option is one string. Source: [NoBreakCommentFixer](https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/blob/v3.95.32/src/Fixer/ControlStructure/NoBreakCommentFixer.php), and the executed result is in [review-controls.sh](review-controls.sh).

**Review records.** A record is four tab-separated fields: relative file, the **line of the owning case label**, that label's text, and the exact comment text. The owning label is the nearest preceding label at the same brace depth in the same switch, so the same label text in another switch or in a nested switch never matches. Records with the wrong field count, a non-numeric line or a duplicate key are errors (exit 2). A record that no block or claim consumed is reported as `INFO unused review record`, never silently accepted (a stale record cannot authorize anything because it no longer matches). A question is never made clear by a record: a question mark, ASCII, Arabic or full-width, outside quoted text, or a comment that starts with a quote. A record can authorize unusual non-question wording, including wording the fixer accepts silently.

## 4. Controls

All controls pass in [results-controls.txt](results-controls.txt) (61 passes in four scripts; the file also records the 9 expected failures of the traversal controls against the R0 script) (real tool throughout, except the one-line stub tools that inject tool misbehavior or an edit in a wrong context, deterministically):

| Script | Covers |
|---|---|
| [traversal-controls.sh](traversal-controls.sh) (F5-01) | a violation in the first, middle or last file is reported even after a suppressed block in an earlier file; several files with only permitted patterns are accepted; an unreadable file, a symlinked file or `src`, a file added or removed by the tool, a comparison failure and a diff failure are each exit 2. **Against the R0 script it fails 9 of 11 controls**, including the reviewer's reproduction (`A.php` permitted pattern plus `Z.php` real violation: exit 0 instead of 8) |
| [review-controls.sh](review-controls.sh) (F5-02) | a record binds to file, case line, label text and comment; a stale, wrong-file, wrong-text or wrong-label record is rejected; one record does not authorize a second comment with the same label text; a record for the outer label does not authorize a nested-switch comment; malformed and duplicate records are errors; 7 question variants are never made clear by a record; the fixer's silence on `// no break?` and `// no break maybe` is shown and both are still rejected; the claim on the final case is rejected |
| [structure-controls.sh](structure-controls.sh) (F5-03) | a blank-line deletion outside a parameter list and a joined attribute on a named class are violations; a join that changes a string literal is a violation while the same join keeping it is accepted; an extra change in the same block is a violation; a project configuration that disables a rule does not hide a violation |
| [operational-controls.sh](operational-controls.sh) | non-mutating on pass and fail, no cache file, exit-code contract, deterministic output, paths with spaces, fail-closed on 8 kinds of tool or input error |
| [mixed-matrix.sh](mixed-matrix.sh) ([results](results-mixed-matrix.tsv)) | 9 specimens that put a false-positive pattern next to a real violation or make an almost-matching pattern: A accepts 7 wrongly, B (R1) is correct on all 9 |

Interaction between rule lanes: B's verdict is compared with the combined preset on the same inputs (28 suite fixtures, 16 probes and 9 mixed specimens): B rejects everything the baseline rejected for a real obligation, with no regression, and the controls above exercise the lane boundaries (other-rules lane, per-rule lane, claim lane). This is measured scope, not a proof for obligations outside those sets.

## Limitations

- The prototype is shell and awk over the tool's own diff. It is a research artifact and the design basis for Phase 4, not the production checker (which the Roadmap builds on `PhpToken`). Brace and parenthesis scanning ignores quoted strings and `//` comments only, and what it cannot place is not suppressed.
- Everything ran on PHP 8.5.13 with tool 3.95.32. B depends on the tool's output shapes for that version, so a later tool version needs the suite, probes, mixed specimens and controls rerun (the compatible-range decision in `DEC-005` already requires lowest and latest requalification).
- The probe set (16) and the mixed set (9) show displaced obligations and boundaries, not all of them. The kit still owes its own fixtures per displaced obligation under DEC-062, and any production proof of the classification is Phase 4 and 5 work. No uncovered obligation is waived.
- The wording list for clear fall-through comments is a deliberate closed English list; other wording, including Arabic, needs a review record.
- The suite is finite and does not prove PER-CS 3.1 conformance, and this study retires no workaround.
