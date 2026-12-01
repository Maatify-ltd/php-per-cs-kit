# Phase 3 evidence: strategy for the three false-positive workarounds

Evidence for [`DEC-006`](../../decisions/DEC-006-workaround-strategy-and-fall-through-comment-rule.md). It contains no production code. The scripts are study harnesses in shell and awk. The PHP files under `probes/` and `mixed/`, and the one-line stub tools that the controls write, are study specimens, not maintained library code, and no style waiver is introduced. Nothing here is a PER-CS conformance claim or a security qualification. The pinned tool is `friendsofphp/php-cs-fixer` 3.95.32 with `@PER-CS3x0`, run by PHP 8.5.13 (every suite fixture must parse). The suite is the shared PER-CS suite 2.0.0 at central `028ae94`, copied byte for byte into [suite/](suite/) (blob-checked by the harness). Exact executables: [toolchain.md](toolchain.md).

**Prior art.** Before the Owner decides `DEC-006`, the existing Maatify implementations were read, executed on a bounded common set and compared with strategy B: see [prior-art/README.md](prior-art/README.md). Its result changes one recommendation (section 5 of that file): `no_break_comment` is better served by strategy A with reused token machinery, while `class_definition` and `method_argument_space` stay on strategy B.

**History.** The first revision of this study (head `06e28b2`) is preserved unchanged in [history-R0-06e28b2/](history-R0-06e28b2/). The independent review of that head found defects in the prototype and in some evidence semantics. The R1 revision (head `a929e07`) fixed the first round of findings. The independent review of R1 found three more residuals (token preservation, claim scope and unclassifiable diff output); this revision (R2) fixes them, reruns the affected matrices and controls, and says where earlier numbers differ. The R1 prototype is described in its own commit; the R0 copies stay in `history-R0-06e28b2/`.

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
| **B: differential classification (R2)** | 21 | 0 | 7 | 0 |

- **Configuration narrowing eliminates no false positive in general.** No option of `class_definition` or `method_argument_space` removes a false positive without disabling an obligation (`on_multiline=ignore` fixes the blank-line case and loses the multi-line attribute control). `no_break_comment` **does** have one option, `comment_text`, but it is a single string: it accepts exactly one wording, so the three suite wordings that differ from it remain false positives (6 of 7), and the rule then rejects the other wording that the first revision wrongly called "no option". The R0 claim "no option" is corrected here.
- **A fixes every false positive and displaces 6 suite obligations** (13 false negatives in all). `class_definition` and `method_argument_space` also carry obligations that the suite does not exercise (section 2).
- **B (R2) fixes every false positive and its 7 false negatives are exactly the baseline's own gaps** (the supplemental checker's work). In R0, B scored 20/0/8: its extra false negative, `fall-through-final-case`, was "correct" in the baseline for the wrong reason and is now rejected correctly by the independent claim check (section 3).

## 2. Obligations that disabling a rule displaces

[probe-matrix.sh](probe-matrix.sh) runs 16 probes (a valid and invalid specimen per obligation, with the expected verdict from the PER-CS 3.1 section it exercises) through the whole preset, through the preset with one rule disabled, and through strategy B: [results-probe-matrix.tsv](results-probe-matrix.tsv). Every valid probe is accepted by the preset and by B. An invalid probe that the preset rejects (exit 8) and the disabled variant accepts is a displaced obligation. **B rejects all 10 invalid probes and accepts all 6 valid ones (16 of 16)**, including the 9 that the disabled variants lose. Probes are a sample, not an enumeration.

| Rule disabled | Displaced obligations shown | What A would have to re-implement |
|---|---|---|
| `class_definition` | 4 of 5 invalid probes: anonymous-class keyword spacing, space before the parenthesis, first `implements` item on the same line, two interfaces per line | §4.1 and §8 class and anonymous-class declaration layout |
| `method_argument_space` | 5 of 5: space before comma, none after, several after, partly multi-line call, declaration spacing | §4.5, §4.7 and §12.2 argument and parameter spacing, splitting and attribute placement |
| `no_break_comment` | 6 suite fixtures | §5.2 clear comment on every deliberate fall-through, and none on the final case |

[corpus-prevalence.sh](corpus-prevalence.sh) ([results](results-corpus-prevalence.tsv)) ran each rule alone, read-only, over the `src` of 21 consumer manifests' repositories (1,844 PHP files): `no_break_comment` flags 0 files, `class_definition` 52 files (60 blocks) and `method_argument_space` 5 files. The rules fire on real code. The run stops on any tool status other than 0 and 8.

## 3. Strategy B as a differential check (prototype, R2)

[differential-b.sh](differential-b.sh) and [classify.awk](classify.awk). Exit 0 accepts, 8 reports violations, 2 is an error. The project is only read. This is a research prototype in shell and awk that classifies the tool's own diff; it is not the production design and it implements no PHP lexer.

1. **Other rules.** The preset **without** the three rules runs on a disposable copy. Any change is an ordinary violation, so a real violation next to a false-positive pattern is never hidden.
2. **Each overridden rule alone**, on a copy of the unchanged source, diffed with `-U1`. A changed block is suppressed only if it matches that rule's pattern in its structural context:
   - `method_argument_space`: exactly one deleted blank line (a whitespace-only edit), between a line ending in `,` and a `#[` line, inside a `function` or `fn` parameter list (found by scanning the original source's parentheses).
   - `class_definition`: a multi-line `#[...]` attribute joined into one line, where the attribute chain follows a line ending in `new` and precedes `class` (an anonymous class). **Token preservation is by construction, not by whitespace-normalized equality:** the added line must equal the removed lines joined with only the line break and the next line's leading indentation replaced (by nothing after `(` or `[`, by one space otherwise); every byte inside a line, strings, comments, numbers and operator spacing included, is kept exactly. Any other join is a violation. The R1 prototype removed whitespace outside quoted strings before comparing, which accepted `value: 1 . 2` becoming `value: 1.2` (a concatenation turned into a float) and changed whitespace inside comments; that is fixed and both are controls.
   - `no_break_comment`: a **separately specified, comment-only edit exception** that adds or rewrites one comment line. It is not claimed to preserve every token: the exception applies only to a claim comment that satisfies the policy below, directly before another case of the same switch, not on the final case.
3. **Independent fall-through claim check**, not based on any tool diff, because the upstream fixer is silent on some ambiguous comments.
4. **Bounded inputs and no silent accept.** Every regular file of `src` is examined in a deterministic order. Refused with exit 2: a symbolic link, a special file, a name with a newline or a tab, a file with a NUL byte, an unreadable file or directory, a failing traversal, a file added or removed by the tool, a diff status above 1, a diff that reports a change without a recognized hunk or whose block yields no verdict, and any unrecognized diff line (a `Binary files ... differ` notice, the no-newline marker, truncated output).

**Claim scope (what counts as a claim).** The original file is scanned once. Lines inside heredoc and nowdoc bodies and inside multi-line block comments are data, never comments. A case label counts only directly inside the body of a `switch` (enum cases, `match` arms and nested blocks are not labels). A claim candidate is a PHP line comment (`//` or `#`, not `#[`) or a one-line block comment at the top level of a case body that mentions a fall-through (`no break`, `fall through` and variants) **or** has a matching review record (so a reviewed claim in any language is subject to the position check). Ordinary comments elsewhere, documentation comments, and strings are not claims. A claim in a multi-line block comment is an unsupported form and is a violation. Each violation prints its witness (the owning case label line and the next case label line). A claim must sit directly before the next case label of the same switch; a claim on the final case or elsewhere is a violation **even with a record**. **The claim must be the only comment of its adjacent group** (consecutive comment lines with no blank line between them), unless every additional comment has its own record and is not uncertain; two claims in a group are a violation (found by the prior-art comparison, which exposed a contradictory comment placed before a clear claim).

**Wording and record authority.** A comment is clear when it equals `no break` or matches the closed English pattern in `DEC-006`. A claim with a question mark outside quoted text (ASCII, Arabic or full-width), a leading quote, or a word of the closed uncertainty and negation list (`maybe`, `perhaps`, `possibly`, `probably`, `might`, `could`, `unsure`, `unclear`, `not sure`, `todo`, `fixme`, `do not`, `don't`, `never`, `shouldn't`, `should not`, `unintentional`, and the Arabic `ربما`, `لعل`, `غير متأكد`) is never clear, **even with a record**. A record authorizes only unusual, explicit, non-uncertain wording at a valid position. It never rescues an invalid position, a question or uncertain meaning, and a record that matches nothing is reported as `INFO unused review record`. A record is four tab-separated fields (relative file, the line of the owning case label, that label's text, the exact comment text); the owning label is the nearest preceding label at the same switch body depth, so repeated label text and nested switches do not match. Malformed or duplicate records are errors. The list is not an NLP project and not exhaustive: it is a mechanical refusal of listed markers, and unlisted ambiguity is the reviewer's responsibility when writing a record.

**Upstream behavior shown with the real tool.** `no_break_comment` on `// no break?`, `// no break maybe`, `# no break?` and an explicit wording that starts with `no break` exits 0 (the fixer reports nothing), while `// No break`, `// Falls through intentionally.` and `// something else` exit 8. Its `comment_text` option is one string. Source: [NoBreakCommentFixer](https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/blob/v3.95.32/src/Fixer/ControlStructure/NoBreakCommentFixer.php), and the executed results are in [review-controls.sh](review-controls.sh).

## 4. Controls

All 95 controls pass in [results-controls.txt](results-controls.txt) (real tool throughout, except the one-line stub tools and stub `diff` that inject tool misbehavior, an edit in a wrong context or a changed token, deterministically). The same file records the controls failing against the earlier heads, as evidence that they detect the defects.

| Script | Controls | Covers |
|---|---:|---|
| [traversal-controls.sh](traversal-controls.sh) (F5-01) | 18 | a violation in the first, middle or last file is reported after a suppressed block in an earlier file; several files with only permitted patterns are accepted; an unreadable file or directory, a symlinked file or `src`, a named pipe, a name with a newline, a NUL-byte file, a file added or removed by the tool, a comparison failure, a diff failure, a diff that only says `Binary files differ`, a status 1 with no recognized hunk and an unrecognized diff line are each exit 2 |
| [review-controls.sh](review-controls.sh) (F5-02 and the prior-art group contract) | 49 | record binding (file, owning case line, label text, comment); stale, wrong-file, wrong-text, wrong-label, outer-label and repeated-label records; malformed and duplicate records; 7 question variants and 5 uncertain or negated wordings (English and Arabic) never made clear by a record; the fixer's silence on `// no break?`, `// no break maybe`, `# no break?` and an explicit unusual wording shown and still judged by the claim check; an ordinary documentation comment, a nowdoc body line and enum cases are not claims; a clear `#` claim is accepted; a reviewed Arabic claim on the final case is rejected; a claim in a multi-line block comment is refused; the claim's adjacent comment group (a contradictory comment before or after a clear claim, an unrelated extra comment with and without its own record, an extra question that no record can authorize, two claims in a group, and a comment separated by a blank line) |
| [structure-controls.sh](structure-controls.sh) (F5-03) | 13 | a blank-line deletion outside a parameter list and a joined attribute on a named class are violations; a join that changes a string literal, fuses `1 . 2` into `1.2`, changes whitespace inside a comment, or changes operator spacing inside a line is a violation, while the real tool's joins of the same attributes are accepted; an extra change in the same block is a violation; a project configuration that disables a rule does not hide a violation |
| [operational-controls.sh](operational-controls.sh) | 15 | non-mutating on pass and fail, no cache file, exit-code contract, deterministic output, paths with spaces, fail-closed on 8 kinds of tool or input error |
| [mixed-matrix.sh](mixed-matrix.sh) ([results](results-mixed-matrix.tsv)) | 9 specimens | a false-positive pattern next to a real violation, or an almost-matching pattern: A accepts 7 wrongly, B is correct on all 9 |

**Detection evidence.** Against the R2 classifier (head `e924b02`) the two controls that exercise the group contract fail (a contradictory comment before a clear claim, and two claims in one group); the earlier rounds' controls still pass there. Against the R1 classifier (head `a929e07`) the controls of that round failed 20 times, and against the R0 script the traversal controls fail 16 of 18.

Interaction between rule lanes: B's verdict is compared with the combined preset on the same inputs (28 suite fixtures, 16 probes and 9 mixed specimens): B rejects everything the baseline rejected for a real obligation, with no regression, and the controls exercise the lane boundaries. This is measured scope, not a proof for obligations outside those sets.

## Unresolved production obligations (not claimed by this study)

- **Token proof.** The prototype proves preservation for the one permitted attribute shape by construction and refuses everything else. A production checker must compare PhpToken streams (token kind and exact content, whitespace tokens excluded, comment and literal bytes included) at the structural boundary. Shapes the prototype refuses, such as a `//` comment inside a multi-line attribute, stay refused until that proof exists.
- **Switch and label identity.** Ownership is a brace-depth and `switch`-keyword scan, not a parsed switch. Strings that span lines, `switch` alternative syntax (`endswitch`), and labels inside nested constructs are not modeled; what the scan cannot place is not suppressed, and a claim comment it cannot place is not examined. A production checker must use real tokens for comments, labels and switch bodies.
- **Comment forms.** `#` and one-line block comments are claims, but the fixer's rewrite for them is not suppressed (a violation); multi-line block comments are refused.
- The seven suite fixtures that no rule covers remain the supplemental checker's work. No uncovered obligation is waived.

## Limitations

- The prototype is shell and awk over the tool's own diff. It is a research artifact and the design basis for Phase 4, not the production checker (which the Roadmap builds on `PhpToken`). Brace and parenthesis scanning ignores quoted strings and `//` comments only, and what it cannot place is not suppressed.
- Everything ran on PHP 8.5.13 with tool 3.95.32. B depends on the tool's output shapes for that version, so a later tool version needs the suite, probes, mixed specimens and controls rerun (the compatible-range decision in `DEC-005` already requires lowest and latest requalification).
- The probe set (16) and the mixed set (9) show displaced obligations and boundaries, not all of them. The kit still owes its own fixtures per displaced obligation under DEC-062, and any production proof of the classification is Phase 4 and 5 work. No uncovered obligation is waived.
- The wording list for clear fall-through comments is a deliberate closed English list; other wording, including Arabic, needs a review record.
- The suite is finite and does not prove PER-CS 3.1 conformance, and this study retires no workaround.
