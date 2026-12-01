#!/usr/bin/env bash
set -euo pipefail

# Phase 3 controls for F5-02: a review record binds to the exact relative file, the line of the OWNING case label (same
# switch and brace depth), that label's text and the exact comment, and nothing else; malformed and duplicate records
# are errors; a question is never made clear by a record; and a fall-through claim comment that the upstream fixer
# accepts silently still has to satisfy the wording policy. Real tool throughout.
#   review-controls.sh
source "$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)/control-lib.sh"
unusual='Continue under the next label as reviewed.'
sw() { # sw <comment>: a switch whose first case ends with the given comment
  printf 'switch ($value) {\n    case 1:\n        echo 1;\n        // %s\n    case 2:\n        echo 2;\n        break;\n}\n' "$1"
}
lineof() { grep -n -m"${2:-1}" '^ *case 1:' "$1" | tail -1 | cut -d: -f1; }
rec() { printf '%s\t%s\t%s\t%s\n' "$1" "$2" "$3" "$4"; }

# one unusual comment, one record bound to its case label line
project "$tmp/one" Probe.php "$H$(sw "$unusual")"
l="$(lineof "$tmp/one/src/Probe.php")"
rec Probe.php "$l" 'case 1:' "$unusual" > "$tmp/one.tsv"
expect "an unusual comment without a record is a violation" 8 "$tmp/one"
expect "the record bound to file, case label line, label text and comment is accepted" 0 "$tmp/one" "$tmp/one.tsv"
rec Probe.php "$((l + 1))" 'case 1:' "$unusual" > "$tmp/moved.tsv"; expect "a stale record (the case label moved by one line) is rejected" 8 "$tmp/one" "$tmp/moved.tsv"
rec Other.php "$l" 'case 1:' "$unusual" > "$tmp/wrongfile.tsv"; expect "a record for another file is rejected" 8 "$tmp/one" "$tmp/wrongfile.tsv"
rec Probe.php "$l" 'case 1:' "$unusual Changed." > "$tmp/wrongtext.tsv"; expect "a record with different comment text is rejected" 8 "$tmp/one" "$tmp/wrongtext.tsv"
rec Probe.php "$l" 'case 9:' "$unusual" > "$tmp/wronglabel.tsv"; expect "a record with a different label text is rejected" 8 "$tmp/one" "$tmp/wronglabel.tsv"

# the same label text and the same comment in two switches: one record authorizes exactly one comment
project "$tmp/two" Repeated.php "$H$(sw "$unusual")"$'\n\n'"$(sw "$unusual")"
l1="$(lineof "$tmp/two/src/Repeated.php" 1)"; l2="$(grep -n '^ *case 1:' "$tmp/two/src/Repeated.php" | tail -1 | cut -d: -f1)"
rec Repeated.php "$l1" 'case 1:' "$unusual" > "$tmp/two1.tsv"
expect "one record does not authorize an unreviewed second comment with the same label text" 8 "$tmp/two" "$tmp/two1.tsv"
{ rec Repeated.php "$l1" 'case 1:' "$unusual"; rec Repeated.php "$l2" 'case 1:' "$unusual"; } > "$tmp/two2.tsv"
expect "a record per occurrence authorizes both" 0 "$tmp/two" "$tmp/two2.tsv"

# a nested switch: the record must name the INNER label that owns the comment
nested=$'switch ($a) {\n    case 1:\n        switch ($b) {\n            case 1:\n                echo 1;\n                // '"$unusual"$'\n            case 2:\n                echo 2;\n                break;\n        }\n\n        break;\n    case 2:\n        break;\n}'
project "$tmp/nested" Nested.php "$H$nested"
outer="$(grep -n '^    case 1:' "$tmp/nested/src/Nested.php" | cut -d: -f1)"; inner="$(grep -n '^            case 1:' "$tmp/nested/src/Nested.php" | cut -d: -f1)"
rec Nested.php "$outer" 'case 1:' "$unusual" > "$tmp/outer.tsv"; rec Nested.php "$inner" 'case 1:' "$unusual" > "$tmp/inner.tsv"
expect "a record naming the OUTER case label does not authorize an inner-switch comment" 8 "$tmp/nested" "$tmp/outer.tsv"
expect "a record naming the inner owning label is accepted" 0 "$tmp/nested" "$tmp/inner.tsv"

# malformed and duplicate records are errors
rec Probe.php "$l" 'case 1:' "$unusual" > "$tmp/dup.tsv"; rec Probe.php "$l" 'case 1:' "$unusual" >> "$tmp/dup.tsv"
expect "a duplicate record is an error" 2 "$tmp/one" "$tmp/dup.tsv"
printf 'Probe.php\t%s\tcase 1:\n' "$l" > "$tmp/three.tsv"; expect "a record with three fields is an error" 2 "$tmp/one" "$tmp/three.tsv"
printf 'Probe.php\tx\tcase 1:\t%s\n' "$unusual" > "$tmp/nonnum.tsv"; expect "a record with a non-numeric line is an error" 2 "$tmp/one" "$tmp/nonnum.tsv"

# a question is never made clear by a record, whatever the punctuation or script
n=0
for q in 'Does this continue?' 'Does this continue？' 'هل نكمل؟' '"Continue"' 'Does this continue?!' 'Does this continue? (yes)' 'Does this continue?”'; do
  n=$((n + 1)); project "$tmp/q$n" Q.php "$H$(sw "$q")"; lq="$(lineof "$tmp/q$n/src/Q.php")"; rec Q.php "$lq" 'case 1:' "$q" > "$tmp/q$n.tsv"
  expect "a question is not made clear by a record: $q" 8 "$tmp/q$n" "$tmp/q$n.tsv"
done

# the upstream fixer accepts these without any diff; the wording policy still applies
for c in 'no break?' 'no break maybe'; do
  project "$tmp/silent" S.php "$H$(sw "$c")"
  st=0; (cd "$tmp/silent" && php "$real" check --rules='{"no_break_comment":true}' --using-cache=no --no-ansi --show-progress=none src) >/dev/null 2>&1 || st=$?
  [[ "$st" == 0 ]] && ok "the upstream fixer is silent on \"// $c\" (exit 0)" || bad "the upstream fixer reported \"// $c\" (exit $st): the control premise changed"
  expect "the independent claim check rejects \"// $c\"" 8 "$tmp/silent"
done
project "$tmp/silent2" S.php "$H$(sw 'no break maybe')"; ls2="$(lineof "$tmp/silent2/src/S.php")"; rec S.php "$ls2" 'case 1:' 'no break maybe' > "$tmp/s2.tsv"
expect "a record cannot make uncertain wording (maybe) clear" 8 "$tmp/silent2" "$tmp/s2.tsv"
for u in 'no break, perhaps' 'no break since this might be wanted' "we don't fall through here" 'ربما نترك break هنا'; do
  project "$tmp/unc" U.php "$H$(sw "$u")"; lu="$(lineof "$tmp/unc/src/U.php")"; rec U.php "$lu" 'case 1:' "$u" > "$tmp/unc.tsv"
  expect "a record cannot make uncertain or negated wording clear: $u" 8 "$tmp/unc" "$tmp/unc.tsv"
done
explicit='no break because the next case continues the same work'
project "$tmp/explicit" E.php "$H$(sw "$explicit")"; le="$(lineof "$tmp/explicit/src/E.php")"; rec E.php "$le" 'case 1:' "$explicit" > "$tmp/explicit.tsv"
st=0; (cd "$tmp/explicit" && php "$real" check --rules='{"no_break_comment":true}' --using-cache=no --no-ansi --show-progress=none src) >/dev/null 2>&1 || st=$?
[[ "$st" == 0 ]] && ok "the upstream fixer is silent on an unusual explicit wording that starts with no break (exit 0)" || bad "the upstream fixer reported the explicit wording (exit $st)"
expect "the claim check rejects the unusual explicit wording without a record" 8 "$tmp/explicit"
expect "a record authorizes the unusual explicit wording at a valid position" 0 "$tmp/explicit" "$tmp/explicit.tsv"
project "$tmp/silent3" S.php "$H$(sw 'no break?')"; ls3="$(lineof "$tmp/silent3/src/S.php")"; rec S.php "$ls3" 'case 1:' 'no break?' > "$tmp/s3.tsv"
expect "a record cannot make '// no break?' clear" 8 "$tmp/silent3" "$tmp/s3.tsv"
project "$tmp/final" F.php "$H"$'switch ($value) {\n    case 1:\n        echo 1;\n        break;\n    case 2:\n        echo 2;\n        // Deliberate fall-through\n}'
expect "a fall-through claim on the final case is a violation even though the fixer reports nothing about it" 8 "$tmp/final"

# scope: only real comments at the top level of a real case body are claims
project "$tmp/doc" D.php "$H"$'// Explain the fall-through policy in our documentation.
function documented(): void
{
    echo 1;
}'
expect "an ordinary documentation comment outside any switch is not a claim" 0 "$tmp/doc"
project "$tmp/nowdoc" N.php "$H"$'switch ($value) {
    case 1:
        $text = <<<'TEXT'
        // no break
        TEXT;
        echo $text;
        break;
    case 2:
        break;
}'
expect "a line inside a nowdoc body is data, not a comment" 0 "$tmp/nowdoc"
project "$tmp/enum" EN.php "$H"$'enum Status: string
{
    case Active = 'active';
    // no break needed for enum cases
    case Inactive = 'inactive';
}'
expect "enum cases are not switch labels and a comment between them is not a claim" 0 "$tmp/enum"
project "$tmp/hash-bad" H.php "$H$(switch '')"; sed -i.bak 's|^        echo 1;$|        echo 1;\n        # no break?|' "$tmp/hash-bad/src/H.php"; rm -f "$tmp/hash-bad/src/H.php.bak"
st=0; (cd "$tmp/hash-bad" && php "$real" check --rules='{"no_break_comment":true}' --using-cache=no --no-ansi --show-progress=none src) >/dev/null 2>&1 || st=$?
[[ "$st" == 0 ]] && ok 'the upstream fixer is silent on "# no break?" (exit 0)' || bad "the upstream fixer reported the hash form (exit $st)"
expect "a hash comment claim with a question is rejected by the claim check" 8 "$tmp/hash-bad"
project "$tmp/hash-ok" H2.php "$H$(switch '')"; sed -i.bak 's|^        echo 1;$|        echo 1;\n        # Deliberate fall-through|' "$tmp/hash-ok/src/H2.php"; rm -f "$tmp/hash-ok/src/H2.php.bak"
expect "a clear hash comment claim at a valid position is accepted" 0 "$tmp/hash-ok"
project "$tmp/final-reviewed" FR.php "$H"$'switch ($value) {
    case 1:
        echo 1;
        break;
    case 2:
        echo 2;
        // نتعمّد تجاوز break حتى تكمل الحالة التالية.
}'
lf="$(grep -n '^    case 2:' "$tmp/final-reviewed/src/FR.php" | cut -d: -f1)"; rec FR.php "$lf" 'case 2:' 'نتعمّد تجاوز break حتى تكمل الحالة التالية.' > "$tmp/fr.tsv"
expect "a record cannot make a reviewed claim on the FINAL case acceptable (the record is recognized as a claim; the position is invalid)" 8 "$tmp/final-reviewed" "$tmp/fr.tsv"
project "$tmp/blockc" B.php "$H"$'switch ($value) {
    case 1:
        echo 1;
        /*
         * no break
         */
    case 2:
        echo 2;
        break;
}'
expect "a fall-through claim in a multi-line block comment is an unsupported form: unresolved (exit 3), not a proven violation" 3 "$tmp/blockc"

# the claim's case-boundary context. Contract (narrow, deterministic, no linguistic parser): a claim that is clear, or
# unusual and recorded, stays compliant next to ordinary comments and next to quotations of the case's own string
# literals. A neighbor that names case control flow is not judged: the context is UNRESOLVED (exit 3, a non-success gate and
# not a proven violation) until a context record names the claim and that neighbor at that occurrence. Blank lines do not
# split the context, and an isolated record never waives a contradictory neighbor.
grp() { printf 'switch ($value) {\n    case 1:\n        echo 1;\n%s    case 2:\n        echo 2;\n        break;\n}\n' "$1"; }
project "$tmp/g-ordinary" G.php "$H$(grp $'        // Deliberate fall-through.\n        // Explain the billing rules here.\n')"
expect "a clear claim next to an ordinary unrelated comment is accepted" 0 "$tmp/g-ordinary"
project "$tmp/g-question" G.php "$H$(grp $'        // Deliberate fall-through.\n        // Which report contains the total?\n')"
expect "a clear claim next to an unrelated question is accepted (only the claim itself must not be a question)" 0 "$tmp/g-question"
project "$tmp/g-literal" G.php "$H"$'switch ($value) {\n    case 1:\n        echo \'Do not enter the next case.\';\n        // Deliberate fall-through.\n        // Output: "Do not enter the next case."\n    case 2:\n        echo 2;\n        break;\n}'
expect "a quotation of the case's own string literal is not a contradiction" 0 "$tmp/g-literal"
project "$tmp/g-literal-other" G.php "$H"$'switch ($value) {\n    case 1:\n        echo \'One.\';\n        // Deliberate fall-through.\n        // Output: "Do not enter the next case."\n    case 2:\n        echo 2;\n        break;\n}'
expect "a quotation that is NOT the case's own literal is judged as a statement (unresolved)" 3 "$tmp/g-literal-other"
project "$tmp/g-after" G.php "$H$(grp $'        // Deliberate fall-through.\n        // Break here.\n')"
expect "a clear claim followed by an actual contradiction is unresolved, not accepted" 3 "$tmp/g-after"
project "$tmp/g-before" G.php "$H$(grp $'        // Break here.\n        // Deliberate fall-through.\n')"
expect "the same contradiction BEFORE the claim (the donor corpus's fail-open case) is unresolved, not accepted" 3 "$tmp/g-before"
project "$tmp/g-will-not" G.php "$H$(grp $'        // Deliberate fall-through.\n        // The next case will not execute.\n')"
expect "a statement that the next case will not execute is unresolved" 3 "$tmp/g-will-not"
project "$tmp/g-wrapped" G.php "$H$(grp $'        // Deliberate fall-through.\n        // Do not enter\n        // the next case.\n')"
expect "a contradiction wrapped across comment lines is unresolved" 3 "$tmp/g-wrapped"
project "$tmp/g-blank" G.php "$H$(grp $'        // Break here.\n\n        // Deliberate fall-through.\n')"
expect "a blank line does not hide a contradiction" 3 "$tmp/g-blank"
lg="$(grep -n '^    case 1:' "$tmp/g-after/src/G.php" | cut -d: -f1)"
rec G.php "$lg" 'case 1:' 'Deliberate fall-through.' > "$tmp/g-claim.tsv"
expect "a record for the claim alone does not waive the contradictory neighbor" 3 "$tmp/g-after" "$tmp/g-claim.tsv"
rec G.php "$lg" 'case 1:' 'Break here.' > "$tmp/g-neighbor.tsv"
expect "an isolated record for the neighbor alone does not waive it" 3 "$tmp/g-after" "$tmp/g-neighbor.tsv"
printf 'G.php\t%s\tcase 1:\tDeliberate fall-through.\tBreak here.\n' "$lg" > "$tmp/g-pair.tsv"
# Retired as an acceptance criterion: see known-limitations.sh (witness 2). A record must never waive a contradiction.
printf 'G.php\t%s\tcase 1:\tDeliberate fall-through.\tBreak here!\n' "$lg" > "$tmp/g-pair-text.tsv"
expect "a context record with a different neighbor text is stale and resolves nothing" 3 "$tmp/g-after" "$tmp/g-pair-text.tsv"
printf 'G.php\t%s\tcase 1:\tDeliberate fall-through.\tBreak here.\n' "$((lg + 1))" > "$tmp/g-pair-line.tsv"
expect "a context record for another case line is stale and resolves nothing" 3 "$tmp/g-after" "$tmp/g-pair-line.tsv"
project "$tmp/g-return-home" G.php "$H$(grp $'        // Deliberate fall-through.\n        // Return home immediately.\n')"
expect "an unrelated comment that happens to name control flow words is unresolved, not a violation (a review is needed)" 3 "$tmp/g-return-home"
printf 'G.php\t%s\tcase 1:\tDeliberate fall-through.\tReturn home immediately.\n' "$lg" > "$tmp/g-pair-home.tsv"
# Retired as an acceptance criterion: see known-limitations.sh (witness 4). The prototype cannot tell this from a contradiction.
project "$tmp/g-two-clear" G.php "$H$(grp $'        // Deliberate fall-through.\n        // Falls through intentionally.\n')"
expect "two clear claims are not a violation" 0 "$tmp/g-two-clear"
project "$tmp/g-quote-only" G.php "$H"$'switch ($value) {\n    case 1:\n        echo \'Do not enter the next case.\';\n        // Deliberate fall-through.\n        // "Do not enter the next case."\n    case 2:\n        echo 2;\n        break;\n}'
expect "a comment that is only a quotation of the case's own literal is not an attribution: it is judged (unresolved)" 3 "$tmp/g-quote-only"
project "$tmp/g-continue-question" G.php "$H$(grp $'        // Deliberate fall-through.\n        // Does this case continue?\n')"
expect "a question about whether the case continues is a control-flow neighbor (unresolved), unlike an unrelated question" 3 "$tmp/g-continue-question"
explicit_cap='No break because the next case continues the same work'
project "$tmp/explicit-cap" E.php "$H$(sw "$explicit_cap")"; lec="$(lineof "$tmp/explicit-cap/src/E.php")"; rec E.php "$lec" 'case 1:' "$explicit_cap" > "$tmp/explicit-cap.tsv"
expect "an unusual explicit wording that starts with a capital No break (the fixer rewrites its case) is rejected without a record" 8 "$tmp/explicit-cap"
expect "and accepted with its exact record" 0 "$tmp/explicit-cap" "$tmp/explicit-cap.tsv"
selfc='We intentionally omit the break so the next case is skipped.'
project "$tmp/self-flow" S.php "$H$(sw "$selfc")"; lsf="$(lineof "$tmp/self-flow/src/S.php")"; rec S.php "$lsf" 'case 1:' "$selfc" > "$tmp/self-flow.tsv"
expect "a recorded claim whose own wording opposes the next case (skip, prevent, not execute) is unresolved: the record attests the wording, not its consistency" 3 "$tmp/self-flow" "$tmp/self-flow.tsv"
{ rec S.php "$lsf" 'case 1:' "$selfc"; printf 'S.php\t%s\tcase 1:\t%s\t%s\n' "$lsf" "$selfc" "$selfc"; } > "$tmp/self-pair.tsv"
# Retired as an acceptance criterion: see known-limitations.sh (witness 3). A record must never waive an opposing claim.
exit "$failed"
