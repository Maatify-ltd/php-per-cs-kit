#!/usr/bin/env bash
set -euo pipefail

# Controls for scripts/evidence-slug-corpus.php (F8-N2): a structural case that ends in an operational failure (a source
# the parser cannot read) is counted on its own and fails the run, and a result file that cannot be written fails the run.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)"
work="$(mktemp -d "${TMPDIR:-/tmp}/per-cs-kit-corpus.XXXXXXXX")"
trap 'rm -rf -- "$work"' EXIT
failed=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1" >&2; failed=1; }
run() { php "$root/scripts/evidence-slug-corpus.php" "$@" >"$work/out" 2>"$work/err"; }

mkdir -p "$work/clean" "$work/broken"
printf '[]' > "$work/clean/comment-cases.json"
printf '[]' > "$work/broken/comment-cases.json"
printf '{"fine":[true,"<?php\\nswitch ($a) {\\n    case 1:\\n        break;\\n}\\n"]}' > "$work/clean/cases.json"
printf '{"fine":[true,"<?php\\nswitch ($a) {\\n    case 1:\\n        break;\\n}\\n"],"broken":[false,"<?php\\nswitch ($a = ;\\n"]}' > "$work/broken/cases.json"
printf 'index\tclass\tbasis\n' > "$work/adjudication.tsv"

status=0; run "$work/clean" "$work/c.tsv" "$work/s.tsv" "$work/adjudication.tsv" || status=$?
[[ "$status" == 0 ]] && grep -q '^structural operational failures: 0$' "$work/out" && ok 'a clean corpus succeeds and reports zero operational failures' || { bad "a clean corpus exited $status"; cat "$work/out" "$work/err" >&2; }

status=0; run "$work/broken" "$work/c.tsv" "$work/s.tsv" "$work/adjudication.tsv" || status=$?
[[ "$status" == 1 ]] && grep -q '^structural operational failures: 1$' "$work/out" && grep -q 'operational failure' "$work/err" && ok 'an unparsable structural case is counted separately and fails the run' || { bad "an operational structural failure exited $status"; cat "$work/out" "$work/err" >&2; }
grep -q "^broken	reject	parse-failure" "$work/s.tsv" && ok 'the failed case is recorded as a parse failure, not as a verdict' || bad 'the failed case is not recorded as a parse failure'

status=0; run "$work/clean" "$work/missing-directory/c.tsv" "$work/s.tsv" "$work/adjudication.tsv" || status=$?
[[ "$status" == 2 ]] && ok 'an unwritable comment-case result file fails the run' || bad "an unwritable comment result exited $status"
status=0; run "$work/clean" "$work/c.tsv" "$work/missing-directory/s.tsv" "$work/adjudication.tsv" || status=$?
[[ "$status" == 2 ]] && ok 'an unwritable structural result file fails the run' || bad "an unwritable structural result exited $status"

# The two result files are the reports of ONE attempt: a refusal after an earlier success leaves neither of them behind.
status=0; run "$work/clean" "$work/c.tsv" "$work/s.tsv" "$work/adjudication.tsv" || status=$?
[[ "$status" == 0 && -s "$work/c.tsv" && -s "$work/s.tsv" ]] || bad "the earlier successful attempt exited $status"
mkdir -p "$work/no-structural"; printf '[]' > "$work/no-structural/comment-cases.json"
status=0; run "$work/no-structural" "$work/c.tsv" "$work/s.tsv" "$work/adjudication.tsv" || status=$?
[[ "$status" == 2 && ! -e "$work/c.tsv" && ! -e "$work/s.tsv" ]] && ok 'a refusal after a success leaves no stale report of either kind' || bad "a stale report survived a refusal (status $status)"
status=0; run "$work/clean" "$work/same.tsv" "$work/same.tsv" "$work/adjudication.tsv" || status=$?
[[ "$status" == 2 && ! -e "$work/same.tsv" ]] && grep -q 'same file' "$work/err" && ok 'the two result paths must differ' || bad "identical result paths exited $status"
printf 'keep\n' > "$work/target.txt"; ln -s "$work/target.txt" "$work/link.tsv"
status=0; run "$work/clean" "$work/link.tsv" "$work/s.tsv" "$work/adjudication.tsv" || status=$?
[[ "$status" == 2 && "$(cat "$work/target.txt")" == keep ]] && grep -q 'symbolic link' "$work/err" && ok 'a symbolic result path is refused and its target untouched' || bad "a symbolic result path exited $status"

[[ "$failed" == 0 ]] || exit 1
echo 'PASS: evidence corpus utility controls'
