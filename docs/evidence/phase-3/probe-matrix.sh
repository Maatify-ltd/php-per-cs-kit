#!/usr/bin/env bash
set -euo pipefail

# Phase 3 evidence: which obligations does a preset rule carry? For every probe (a small PHP specimen with an expected
# verdict taken from the PER-CS 3.1 obligation it exercises), run the pinned tool with the whole preset and with ONE rule
# disabled. A probe that the preset rejects but the disabled variant accepts is an obligation that disabling the rule
# displaces. Probes are study specimens, not maintained library code.
#
#   probe-matrix.sh   (needs PHP_CS_FIXER)
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
fixer="${PHP_CS_FIXER:?set PHP_CS_FIXER to the pinned php-cs-fixer binary}"
work="$(mktemp -d "${TMPDIR:-/tmp}/p3-probe.XXXXXXXX")"; trap 'rm -rf -- "$work"' EXIT
mkdir -p "$work/src"
run() { # run <rules-json> <probe-file> -> exit status
  cp "$2" "$work/src/probe.php"; local s=0
  (cd "$work" && php "$fixer" check --rules="$1" --using-cache=no --no-ansi --show-progress=none src) > /dev/null 2>&1 || s=$?
  echo "$s"
}
printf 'probe\texpected\tpreset\tno_break_comment_off\tclass_definition_off\tmethod_argument_space_off\tdisplaced_by\n'
for probe in "$here"/probes/*.php; do
  name="$(basename "$probe" .php)"; expected="$(cat "${probe%.php}.expect")"
  base="$(run '@PER-CS3x0' "$probe")"
  a="$(run '{"@PER-CS3x0":true,"no_break_comment":false}' "$probe")"
  b="$(run '{"@PER-CS3x0":true,"class_definition":false}' "$probe")"
  c="$(run '{"@PER-CS3x0":true,"method_argument_space":false}' "$probe")"
  displaced=""
  if [[ "$expected" == reject && "$base" != 0 ]]; then
    [[ "$a" == 0 ]] && displaced="$displaced no_break_comment"
    [[ "$b" == 0 ]] && displaced="$displaced class_definition"
    [[ "$c" == 0 ]] && displaced="$displaced method_argument_space"
  fi
  displaced="${displaced# }"
  printf '%s\t%s\t%s\t%s\t%s\t%s\t%s\n' "$name" "$expected" "$base" "$a" "$b" "$c" "${displaced:-none}"
done
