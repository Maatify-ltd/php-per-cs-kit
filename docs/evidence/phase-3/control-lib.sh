#!/usr/bin/env bash
# Shared helpers of the Phase 3 controls (sourced). Requires: PHP_CS_FIXER; optional B_SCRIPT (the checker under test,
# default differential-b.sh, so a control can be pointed at an older copy to show that it fails against it).
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
real="${PHP_CS_FIXER:?set PHP_CS_FIXER}"
B_SCRIPT="${B_SCRIPT:-$here/differential-b.sh}"
tmp="$(mktemp -d "${TMPDIR:-/tmp}/p3-ctl.XXXXXXXX")"; trap 'chmod -R u+rwx "$tmp" 2>/dev/null; rm -rf -- "$tmp"' EXIT
failed=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1" >&2; failed=1; }
H=$'<?php\n\ndeclare(strict_types=1);\n\n'
# project <dir> <file> <content> ...: writes src files with exactly one final newline (command substitution drops it)
project() { local d="$1"; shift; mkdir -p "$d/src"; while (($#)); do printf '%s\n' "${2%$'\n'}" > "$d/src/$1"; shift 2; done; }
b() { PHP_CS_FIXER="${FIXER:-$real}" "$B_SCRIPT" "$@"; }
verdict() { # verdict <project> [review] -> prints exit code
  local st=0; b "$@" >"$tmp/out.log" 2>&1 || st=$?; echo "$st"
}
expect() { # expect <name> <expected exit> <project> [review]
  local name="$1" want="$2"; shift 2
  local got; got="$(verdict "$@")"
  [[ "$got" == "$want" ]] && ok "$name (exit $got)" || { bad "$name: expected exit $want, got $got"; sed 's/^/    /' "$tmp/out.log" >&2; }
}
stub() { printf '<?php\n%s\n' "$2" > "$tmp/$1"; } # a stub tool is a PHP script
switch() { printf 'switch ($value) {\n    case 1:\n        echo 1;\n%s    case 2:\n        echo 2;\n        break;\n}\n' "$1"; }
