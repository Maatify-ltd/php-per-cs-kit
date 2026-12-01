#!/usr/bin/env bash
set -euo pipefail

# Phase 3: KNOWN LIMITATIONS of the prototype, preserved as executable witnesses. Nothing here is a passing control: each
# witness shows a case that a correct production checker MUST reject or refuse, and prints what the prototype does. They are
# the mandatory production negative controls for Phase 4 and 5. The script always exits 0.
#   known-limitations.sh   (needs PHP_CS_FIXER)
source "$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)/control-lib.sh"
write_stub() { { printf '<?php\n$d = end($argv); $rules = implode(" ", $argv);\n'; printf 'if (!str_contains($rules, "\\"%s\\":{") && !str_contains($rules, "\\"%s\\":true")) { exit(0); }\n' "$2" "$2"; cat
  printf 'foreach (glob($d . "/*.php") as $f) { file_put_contents($f, preg_replace($pattern, $replacement, file_get_contents($f))); }\n'; } > "$tmp/$1"; }

# Witness 1: a join inside a quoted literal. The attribute holds a string literal that spans two lines. Joining the lines the
# way expectedJoin() does turns the literal "a<newline>b" into "a b": the token bytes change, yet the edit equals the expected
# join, so the prototype accepts it. "Exact by construction" does NOT hold for a multi-line literal. Production must compare
# real token kind and exact content (T_CONSTANT_ENCAPSED_STRING and every other token) and refuse an edit inside a literal.
project "$tmp/literal" L.php "$H"$'$a = new\n    #[Marker(\n        value: \'a\nb\',\n    )]\n    class {\n        public int $value = 1;\n    };'
write_stub stub-join-literal class_definition <<'PHP'
$pattern = '~#\[Marker\(\s+value: \'a\nb\',\s+\)\]~'; $replacement = "#[Marker(value: 'a b', )]";
PHP
st=0; FIXER="$tmp/stub-join-literal" b "$tmp/literal" >"$tmp/out.log" 2>&1 || st=$?
echo "KNOWN-LIMITATION 1 (multi-line string literal joined): the prototype exits $st; a correct checker exits 8 or refuses the shape."
sed 's/^/    /' "$tmp/out.log"
echo
# Witnesses 2 to 4: the prototype lets a five-field context record resolve any flagged neighbor, because its closed trigger set
# cannot tell an actual contradiction from an unrelated comment that merely contains a flow word. The contract says a record is
# evidence of a genuinely clear, consistent meaning and NEVER an override for a contradiction, an uncertainty or an invalid
# position. These runs were acceptance controls in an earlier revision; they are withdrawn as acceptance criteria and kept as
# negative witnesses that the production checker must not reproduce (witnesses 2 and 3) and as the measured non-success burden
# (witness 4).
sw2() { printf 'switch ($value) {\n    case 1:\n        echo 1;\n%s    case 2:\n        echo 2;\n        break;\n}\n' "$1"; }
project "$tmp/w2" W.php "$H$(sw2 $'        // Deliberate fall-through.\n        // Break here.\n')"
l2="$(grep -n '^    case 1:' "$tmp/w2/src/W.php" | cut -d: -f1)"
printf 'W.php\t%s\tcase 1:\tDeliberate fall-through.\tBreak here.\n' "$l2" > "$tmp/w2.tsv"
st=0; b "$tmp/w2" "$tmp/w2.tsv" >"$tmp/out.log" 2>&1 || st=$?
echo "KNOWN-LIMITATION 2 (contradiction waived by a matching context record): the prototype exits $st; a correct checker must NOT exit 0 for a known contradiction with any record."
project "$tmp/w3" W.php "$H$(sw2 $'        // We intentionally omit the break so the next case is skipped.\n')"
l3="$(grep -n '^    case 1:' "$tmp/w3/src/W.php" | cut -d: -f1)"; selfc='We intentionally omit the break so the next case is skipped.'
{ printf 'W.php\t%s\tcase 1:\t%s\n' "$l3" "$selfc"; printf 'W.php\t%s\tcase 1:\t%s\t%s\n' "$l3" "$selfc" "$selfc"; } > "$tmp/w3.tsv"
st=0; b "$tmp/w3" "$tmp/w3.tsv" >"$tmp/out.log" 2>&1 || st=$?
echo "KNOWN-LIMITATION 3 (an opposing claim attested by its own context record): the prototype exits $st; a correct checker must NOT exit 0."
project "$tmp/w4" W.php "$H$(sw2 $'        // Deliberate fall-through.\n        // Return home immediately.\n')"
l4="$(grep -n '^    case 1:' "$tmp/w4/src/W.php" | cut -d: -f1)"
st0=0; b "$tmp/w4" >"$tmp/out.log" 2>&1 || st0=$?
printf 'W.php\t%s\tcase 1:\tDeliberate fall-through.\tReturn home immediately.\n' "$l4" > "$tmp/w4.tsv"
st4=0; b "$tmp/w4" "$tmp/w4.tsv" >"$tmp/out.log" 2>&1 || st4=$?
echo "MEASURED NON-SUCCESS BURDEN (witness 4): an unrelated comment that merely contains a flow word exits $st0 without a record (unresolved) and $st4 with one. The contract says such a neighbor needs no record; the prototype cannot tell it from a contradiction, so it is non-success until reworded or recorded. This is not a solved false positive."
echo
echo "Production negative controls still required (not implemented in the prototype): an edit inside any literal, heredoc or"
echo "nowdoc; token kind changes that keep the text (1 . 2 and 1.2); a recognized diff whose blocks are not all accounted for;"
echo "alternative switch syntax (endswitch); a string spanning lines inside a case body; claims inside nested blocks of a case"
echo "body; labels that belong to a different construct. Each must be rejected or refused, never accepted."
exit 0
