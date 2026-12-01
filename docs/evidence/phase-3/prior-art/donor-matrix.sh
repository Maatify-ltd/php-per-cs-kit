#!/usr/bin/env bash
set -euo pipefail

# Phase 3 prior-art evidence: runs the donors' composed verification (the donor's fixer rule set plus the donor's checker)
# and the kit's strategy B over a bounded common set: the 28 shared suite fixtures, the 16 probes and the 9 mixed
# specimens. Each specimen is judged by exit status: a fixer status 8 or a checker status 1 is a rejection, 0 and 0 is an
# acceptance, anything else is ERROR. The donors are read from a scratch directory made by fetch-donors.sh and are never
# modified. Donor checkers carry repository conventions the kit does not share, so the first diagnostic is recorded to
# separate a relevant finding from donor-specific noise.
#
#   donor-matrix.sh <donors directory>      (needs PHP_CS_FIXER, PHP 8.5, jq)
donors="$1"
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"; p3="$(cd "$here/.." && pwd -P)"
fixer="${PHP_CS_FIXER:?set PHP_CS_FIXER}"
php -r 'exit(PHP_VERSION_ID >= 80500 ? 0 : 1);' || { echo "PHP 8.5 or later is required" >&2; exit 1; }
work="$(mktemp -d "${TMPDIR:-/tmp}/p3-donors.XXXXXXXX")"; trap 'rm -rf -- "$work"' EXIT
mkdir -p "$work/src" "$work/tools"
php -r 'echo json_encode(require $argv[1]);' "$p3/suite/fixtures.php" > "$work/fixtures.json"
# the eligibility supplement requires a sibling file that is not part of the extracted material; this stub only lists the given files
cat > "$work/tools/php-source-directories.php" <<'PHP'
<?php

namespace Maatify\Eligibility\Tools;

function packagePhpSourceRoots(string $root): array { return [$root . '/src']; }
function packagePhpSourceFiles(array $roots): array { $files = []; foreach ($roots as $r) { if (is_file($r)) { $files[] = new \SplFileInfo($r); } } return $files; }
PHP
cp "$donors/php-eligibility/tools/php-style-supplement.php" "$work/tools/"

PRESET='{"@PER-CS3x0":true}'
# the donor's config also sets declare_strict_types, a risky rule that its own config leaves inactive (riskyAllowed false); every specimen already declares strict types
SLUG_RULES='{"@PER-CS3x0":true,"method_argument_space":{"on_multiline":"ignore"},"no_break_comment":false}'
ELIG_RULES='{"@PER-CS3x0":true,"no_break_comment":false}'

# one specimen: write it, run each combination
run_fixer() { local st=0; (cd "$work" && php "$fixer" check --rules="$1" --using-cache=no --no-ansi --show-progress=none src) >/dev/null 2>&1 || st=$?; echo "$st"; }
checker() { # checker <combo> -> sets $c_exit and $c_msg
  local out; c_exit=0
  case "$1" in
    slug) out="$(cd "$work" && php -r 'require $argv[1]; $v = new PerCs31Verifier(); $r = $v->verifyFiles(["src/specimen.php"], is_file("approval.json") ? "approval.json" : null); foreach ($r as $m) { echo $m, "\n"; } exit($r === [] ? 0 : 1);' "$donors/php-slug/tools/ci/verify-per-cs31.php" 2>&1)" || c_exit=$? ;;
    persistence) out="$(cd "$work" && php "$donors/php-persistence/scripts/check-per-cs-3-1.php" src/specimen.php 2>&1)" || c_exit=$? ;;
    return-target) out="$(cd "$work" && php "$donors/php-return-target/scripts/ci/check-per-cs-31-delta.php" src/specimen.php 2>&1)" || c_exit=$? ;;
    eligibility) out="$(cd "$work" && php tools/php-style-supplement.php src/specimen.php 2>&1)" || c_exit=$? ;;
    kit-B) out="$(PHP_CS_FIXER="$fixer" "$p3/differential-b.sh" "$work" "$work/review.tsv" 2>&1)" || c_exit=$? ;;
  esac
  c_msg="$(printf '%s' "$out" | { grep -vE '^(PER-CS|INFO)' || true; } | head -n 1 | tr '\t' ' ' | cut -c1-110)"
}
printf 'group\tspecimen\texpected\tcombination\tfixer_exit\tchecker_exit\tverdict\tfirst_diagnostic\n'
judge() { # judge <group> <id> <expected>
  local group="$1" id="$2" expected="$3" combo rules fx
  for combo in slug persistence return-target eligibility kit-B; do
    case "$combo" in slug) rules="$SLUG_RULES" ;; eligibility) rules="$ELIG_RULES" ;; *) rules="$PRESET" ;; esac
    if [[ "$combo" == kit-B ]]; then fx="-"; else fx="$(run_fixer "$rules")"; fi
    checker "$combo"
    local verdict
    if [[ "$combo" == kit-B ]]; then
      if [[ "$c_exit" == 0 ]]; then r=accept; elif [[ "$c_exit" == 8 ]]; then r=reject; else r=error; fi
    elif [[ "$fx" != 0 && "$fx" != 8 ]] || [[ "$c_exit" != 0 && "$c_exit" != 1 ]]; then r=error
    elif [[ "$fx" == 8 || "$c_exit" == 1 ]]; then r=reject; else r=accept; fi
    if [[ "$r" == error ]]; then verdict=ERROR; elif [[ "$r" == "$expected" ]]; then verdict=correct; else [[ "$expected" == accept ]] && verdict=FALSE-POSITIVE || verdict=FALSE-NEGATIVE; fi
    printf '%s\t%s\t%s\t%s\t%s\t%s\t%s\t%s\n' "$group" "$id" "$expected" "$combo" "$fx" "$c_exit" "$verdict" "${c_msg:--}"
  done
}
# suite fixtures (reviewed fixtures get a record for the kit and an approval for the slug verifier)
for id in $(jq -r 'keys_unsorted[]' "$work/fixtures.json"); do
  rm -f "$work/src/"* "$work/approval.json" "$work/review.tsv"
  jq -j --arg id "$id" '.[$id].source' "$work/fixtures.json" > "$work/src/specimen.php"
  jq -r --arg id "$id" '.[$id] | select(.review != null) | [ "specimen.php", (.review.line | tostring), .review.case, .review.comment ] | @tsv' "$work/fixtures.json" > "$work/review.tsv"
  jq --arg id "$id" '.[$id] | select(.review != null) | [{file: "src/specimen.php", line: .review.line, case: .review.case, comment: .review.comment}]' "$work/fixtures.json" > "$work/approval.json"
  [[ -s "$work/approval.json" ]] || rm -f "$work/approval.json"
  exp="$(jq -r --arg id "$id" 'if .[$id].passes then "accept" else "reject" end' "$work/fixtures.json")"
  judge suite "$id" "$exp"
done
rm -f "$work/approval.json" "$work/review.tsv"; : > "$work/review.tsv"
for f in "$p3"/probes/*.php "$p3"/mixed/*.php; do
  rm -f "$work/src/"*; cp "$f" "$work/src/specimen.php"; g=probe; [[ "$f" == */mixed/* ]] && g=mixed
  judge "$g" "$(basename "$f" .php)" "$(cat "${f%.php}.expect")"
done
