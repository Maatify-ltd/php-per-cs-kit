#!/usr/bin/env bash
set -euo pipefail

# Phase 3 evidence: run every fixture of the shared PER-CS conformance suite 2.0.0 through one composed command and
# record the verdict of EACH fixture. The suite's own runner stops at the first mismatch; this harness never stops, so a
# strategy can be compared fixture by fixture. The suite files are read-only inputs pinned in suite/ (blob-checked).
#
#   suite-matrix.sh <label> <rules-json-or-preset> [extra php-cs-fixer args...]
#   MATRIX_COMMAND=<script> suite-matrix.sh <label> -   (a composed command, e.g. differential-b.sh, instead of one rule set)
#
# Needs: PHP 8.5 or later (every fixture must parse), jq, and PHP_CS_FIXER (path to the pinned php-cs-fixer binary).
label="$1" rules="$2"; shift 2
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
fixer="${PHP_CS_FIXER:?set PHP_CS_FIXER to the pinned php-cs-fixer binary}"
php -r 'exit(PHP_VERSION_ID >= 80500 ? 0 : 1);' || { echo "PHP 8.5 or later is required to parse every fixture" >&2; exit 1; }
[[ "$(git hash-object "$here/suite/fixtures.php")" == 648a66b8066b57d466dee60dd2e967daebd8662e ]] || { echo "suite fixtures.php is not the pinned blob" >&2; exit 1; }
work="$(mktemp -d "${TMPDIR:-/tmp}/p3-matrix.XXXXXXXX")"; trap 'rm -rf -- "$work"' EXIT
mkdir -p "$work/src"
php -r 'echo json_encode(require $argv[1]);' "$here/suite/fixtures.php" > "$work/fixtures.json"
printf 'label\tfixture\trule\texpected\texit\tverdict\n'
jq -r 'to_entries[] | [.key, .value.rule, (if .value.passes then "accept" else "reject" end)] | @tsv' "$work/fixtures.json" | while IFS=$'\t' read -r id rule expected; do
  file="$work/src/per-cs-fixture-$id.php"
  jq -j --arg id "$id" '.[$id].source' "$work/fixtures.json" > "$file"
  status=0
  if [[ -n "${MATRIX_COMMAND:-}" ]]; then # a composed command that takes the project directory (it contains src/)
    jq -r --arg id "$id" '.[$id] | select(.review != null) | [("per-cs-fixture-" + $id + ".php"), (.review.line | tostring), .review.case, .review.comment] | @tsv' "$work/fixtures.json" > "$work/review.tsv"
    "$MATRIX_COMMAND" "$work" "$work/review.tsv" > "$work/out.log" 2>&1 || status=$?
  else
    (cd "$work" && php "$fixer" check --rules="$rules" --using-cache=no --no-ansi --show-progress=none "$@" src) > "$work/out.log" 2>&1 || status=$?
  fi
  rm -f "$file"
  # Only exit 8 is a style violation (php-cs-fixer `check`, and differential-b.sh). Any other non-zero status is an
  # operational, lint or configuration error and is reported as ERROR with its raw status, never as a verdict.
  if [[ "$status" == 3 && -n "${MATRIX_COMMAND:-}" ]]; then verdict=UNRESOLVED # a context that needs a review: a non-success gate, not a proven violation
  elif [[ "$status" != 0 && "$status" != 8 ]]; then verdict=ERROR
  elif [[ "$expected" == accept ]]; then [[ "$status" == 0 ]] && verdict=correct || verdict=FALSE-POSITIVE
  else [[ "$status" == 8 ]] && verdict=correct || verdict=FALSE-NEGATIVE; fi
  printf '%s\t%s\t%s\t%s\t%s\t%s\n' "$label" "$id" "$rule" "$expected" "$status" "$verdict"
done
