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
echo "Production negative controls still required (not implemented in the prototype): an edit inside any literal, heredoc or"
echo "nowdoc; token kind changes that keep the text (1 . 2 and 1.2); a recognized diff whose blocks are not all accounted for;"
echo "alternative switch syntax (endswitch); a string spanning lines inside a case body; claims inside nested blocks of a case"
echo "body; labels that belong to a different construct. Each must be rejected or refused, never accepted."
exit 0
