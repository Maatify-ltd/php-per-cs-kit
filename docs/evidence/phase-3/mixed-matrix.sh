#!/usr/bin/env bash
set -euo pipefail

# Phase 3 evidence: mixed-violation controls. Each specimen puts a known false-positive pattern next to a real
# violation (in another construct, in the same construct, in the same hunk, or inside the pattern itself) or makes an
# almost-matching pattern. A strategy must reject every "reject" specimen and accept the "accept" one. Strategy B must
# not hide a real change because the file, the rule name or the hunk contains the permitted shape.
#   mixed-matrix.sh   (needs PHP_CS_FIXER)
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
fixer="${PHP_CS_FIXER:?set PHP_CS_FIXER}"
work="$(mktemp -d "${TMPDIR:-/tmp}/p3-mixed.XXXXXXXX")"; trap 'rm -rf -- "$work"' EXIT
mkdir -p "$work/src"
printf 'specimen\texpected\tbaseline_preset\tstrategy_A_disable_three\tstrategy_B_differential\n'
for f in "$here"/mixed/*.php; do
  name="$(basename "$f" .php)"; expected="$(cat "${f%.php}.expect")"; cp "$f" "$work/src/specimen.php"
  s0=0; (cd "$work" && php "$fixer" check --rules=@PER-CS3x0 --using-cache=no --no-ansi --show-progress=none src) >/dev/null 2>&1 || s0=$?
  sa=0; (cd "$work" && php "$fixer" check --rules='{"@PER-CS3x0":true,"no_break_comment":false,"class_definition":false,"method_argument_space":false}' --using-cache=no --no-ansi --show-progress=none src) >/dev/null 2>&1 || sa=$?
  sb=0; "$here/differential-b.sh" "$work" >/dev/null 2>&1 || sb=$?
  verdict() { # only exit 8 is a style violation; any other non-zero status is an ERROR with its raw status
    local s="$1"; if [[ "$s" == 3 ]]; then echo UNRESOLVED; elif [[ "$s" != 0 && "$s" != 8 ]]; then echo "ERROR($s)"
    elif [[ "$expected" == accept ]]; then [[ "$s" == 0 ]] && echo ok || echo FALSE-POSITIVE
    else [[ "$s" == 8 ]] && echo ok || echo FALSE-NEGATIVE; fi; }
  printf '%s\t%s\t%s\t%s\t%s\n' "$name" "$expected" "$(verdict "$s0")" "$(verdict "$sa")" "$(verdict "$sb")"
done
