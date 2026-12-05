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
printf 'index\thuman_class\tbasis\n' > "$work/adjudication.tsv"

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

# F9-06-R9: aliases of one file are one file, and an input is never a result path (nothing is deleted before the check).
status=0; run "$work/clean" "$work/c.tsv" "$work/s.tsv" "$work/adjudication.tsv" || status=$?
[[ "$status" == 0 && -s "$work/c.tsv" ]] || bad "the baseline attempt before the alias controls exited $status"
for alias in "$work/./same2.tsv" "$work/../$(basename "$work")/same2.tsv"; do
  status=0; run "$work/clean" "$work/same2.tsv" "$alias" "$work/adjudication.tsv" || status=$?
  [[ "$status" == 2 && ! -e "$work/same2.tsv" ]] && grep -q 'same file' "$work/err" && ok "two spellings of one result path ($alias) are the same file and are refused" || bad "an alias of the other result path was accepted (status $status)"
done
sum_before="$(cksum < "$work/adjudication.tsv")"
status=0; run "$work/clean" "$work/adjudication.tsv" "$work/s.tsv" "$work/adjudication.tsv" || status=$?
[[ "$status" == 2 && "$(cksum < "$work/adjudication.tsv")" == "$sum_before" ]] && ok 'the human adjudication file is never a result path and is untouched' || bad "the adjudication file was deleted or replaced (status $status)"
cases_before="$(cksum < "$work/clean/cases.json")"
status=0; run "$work/clean" "$work/c.tsv" "$work/clean/./cases.json" "$work/adjudication.tsv" || status=$?
[[ "$status" == 2 && "$(cksum < "$work/clean/cases.json")" == "$cases_before" ]] && ok 'the structural corpus input is never a result path, not even through an alias, and is untouched' || bad "cases.json was deleted or replaced (status $status)"
ln "$work/adjudication.tsv" "$work/hard-adj.tsv"
status=0; run "$work/clean" "$work/hard-adj.tsv" "$work/s.tsv" "$work/adjudication.tsv" || status=$?
[[ "$status" == 2 && "$(cksum < "$work/adjudication.tsv")" == "$sum_before" ]] && ok 'a hard link to an input is refused untouched' || bad "a hard link to an input was used (status $status)"

# F9-07-R10: the companion corpus applies the donor's real input contract, never skipping or defaulting a malformed case.
sw='"<?php\\nswitch ($a) {\\n    case 1:\\n        break;\\n}\\n"'
input_case() { # input_case <label> <comment-cases json> <cases json> <expected status> <stderr pattern>
  local d="$work/in-$(printf '%s' "$1" | cksum | cut -d' ' -f1)"
  mkdir -p "$d"; printf '%s' "$2" > "$d/comment-cases.json"; printf '%s' "$3" > "$d/cases.json"
  rm -f "$d.c.tsv" "$d.s.tsv"
  local status=0
  run "$d" "$d.c.tsv" "$d.s.tsv" "$work/adjudication.tsv" || status=$?
  if [[ "$status" == "$4" ]] && { [[ "$5" == - ]] || grep -q -- "$5" "$work/err"; } && { [[ "$4" != 2 ]] || { [[ ! -e "$d.c.tsv" && ! -e "$d.s.tsv" ]]; }; }; then ok "$1"
  else bad "$1 (status $status)"; cat "$work/err" >&2; fi
}
input_case 'a null expectation of a structural case is refused, not turned into a reject' '[]' "{\"bad\":[null,$sw]}" 2 'not exactly'
input_case 'a source that is not a string is refused, not dropped' '[]' '{"bad":[true,123]}' 2 'not exactly'
input_case 'a structural case with three members is refused' '[]' "{\"bad\":[true,$sw,1]}" 2 'not exactly'
input_case 'a structural case that is an object is refused' '[]' "{\"bad\":{\"0\":true,\"1\":$sw}}" 2 'not exactly'
input_case 'a list as the structural root is refused' '[]' "[[true,$sw]]" 2 'not a JSON object'
input_case 'a key given twice in the structural corpus is refused' '[]' "{\"a\":[true,$sw],\"a\":[false,$sw]}" 2 'more than once'
input_case 'a control character in a structural case name is refused' '[]' "{\"a\\tb\":[true,$sw]}" 2 'control character'
input_case 'an empty structural case name is refused' '[]' "{\"\":[true,$sw]}" 2 'control character'
input_case 'invalid JSON is refused' '[]' '{"a":' 2 'not valid JSON'
input_case 'a well-formed case of another construct is skipped and counted, not refused' '[]' '{"other":[true,"<?php\n$x = 1;\n"]}' 0 -
grep -q 'structural cases of other constructs, not examined: 1' "$work/out" && ok 'the skipped case is counted in the output' || bad 'the skipped case is not counted'
input_case 'an object as the comment root is refused' '{"a":["x",null,3,true]}' "{\"fine\":[true,$sw]}" 2 'not a JSON list'
input_case 'a comment case that is not a list is refused' '["text"]' "{\"fine\":[true,$sw]}" 2 'comment case 0'
input_case 'a comment case with three members is refused' '[["x",null,3]]' "{\"fine\":[true,$sw]}" 2 'comment case 0'
input_case 'a comment case with six members is refused' '[["x",null,3,true,"s",1]]' "{\"fine\":[true,$sw]}" 2 'comment case 0'
input_case 'a missing donor boolean in a comment case is refused' '[["x",null,3,null]]' "{\"fine\":[true,$sw]}" 2 'comment case 0'
input_case 'a line that is not an integer is refused' '[["x",null,"3",true]]' "{\"fine\":[true,$sw]}" 2 'comment case 0'
input_case 'a label that is neither a string nor null is refused' '[["x",5,3,true]]' "{\"fine\":[true,$sw]}" 2 'comment case 0'
input_case 'a statement that is not a string is refused' '[["x",null,3,true,7]]' "{\"fine\":[true,$sw]}" 2 'comment case 0'
input_case 'a label with a control character is refused' '[["x","case 1:\tz",3,true]]' "{\"fine\":[true,$sw]}" 2 'control character'
input_case 'the four-member and five-member donor shapes are accepted' '[["No break: continue to the next case.",null,3,true],["Deliberate fall-through.",null,3,true,"echo 2;"]]' "{\"fine\":[true,$sw]}" 0 -

# F9-07-R11: the human adjudication file's identity is validated, never coerced.
adj_case() { # adj_case <label> <file content (printf format)> <expected stderr pattern> [expected status, default 2]
  local f="$work/adj-$(printf '%s' "$1" | cksum | cut -d' ' -f1).tsv" d="$work/clean" status=0
  printf "$2" > "$f"; rm -f "$work/ac.tsv" "$work/as.tsv"
  run "$d" "$work/ac.tsv" "$work/as.tsv" "$f" || status=$?
  if [[ "$status" == "${4:-2}" ]] && grep -q -- "$3" "$work/err"; then ok "$1"; else bad "$1 (status $status)"; cat "$work/err" >&2; fi
}
H='index\thuman_class\tbasis\n'
adj_case 'an index with trailing characters is refused, not read as its leading digits' "${H}22garbage\tCONTRADICTORY\tbasis\n" 'malformed adjudication row'
adj_case 'a signed index is refused' "${H}-1\tCONTRADICTORY\tbasis\n" 'malformed adjudication row'
adj_case 'an index with a leading zero is refused' "${H}07\tCONTRADICTORY\tbasis\n" 'malformed adjudication row'
adj_case 'an index too large for the case range is refused' "${H}99999999999999999999\tCONTRADICTORY\tbasis\n" 'malformed adjudication row'
adj_case 'an empty index is refused' "${H}\tCONTRADICTORY\tbasis\n" 'malformed adjudication row'
adj_case 'an empty basis is refused' "${H}22\tCONTRADICTORY\t\n" 'malformed adjudication row'
adj_case 'a blank basis is refused' "${H}22\tCONTRADICTORY\t  \n" 'malformed adjudication row'
adj_case 'a wrong header is refused' "index\tclass\tbasis\n22\tCONTRADICTORY\tbasis\n" 'header must be exactly'
adj_case 'a data row in place of the header is refused' "22\tCONTRADICTORY\tbasis\n" 'header must be exactly'
adj_case 'an empty file is refused' "" 'header must be exactly'
adj_case 'a duplicate index is refused' "${H}22\tCONTRADICTORY\tb\n22\tAMBIGUOUS\tb\n" 'duplicate adjudication row'
adj_case 'valid indexes 0 and 22 parse and are then judged stale against an empty corpus' "${H}0\tUNRELATED\tb\n22\tCONTRADICTORY\tb\n" 'out of range): 0,22' 1
adj_case 'an out-of-range valid index is stale' "${H}5000\tAMBIGUOUS\tb\n" 'out of range): 5000' 1

# F9-10-R13: a previous report that cannot be removed (no permission) refuses the run, unchanged on disk.
if [[ "$(id -u)" != 0 ]]; then
  mkdir -p "$work/locked"; printf 'previous report\n' > "$work/locked/c.tsv"; chmod 555 "$work/locked"
  status=0; run "$work/clean" "$work/locked/c.tsv" "$work/s.tsv" "$work/adjudication.tsv" || status=$?
  chmod 755 "$work/locked"
  [[ "$status" == 2 && "$(cat "$work/locked/c.tsv")" == 'previous report' ]] && grep -q 'cannot be removed' "$work/err" \
    && ok 'a previous report that cannot be removed refuses the run (exit 2) and stays unchanged on disk' \
    || bad "an unremovable previous report: exit $status, content $(cat "$work/locked/c.tsv" 2>/dev/null)"
else
  echo 'NOTE: the unremovable-report control is not exercised: it needs a non-root user'
fi

[[ "$failed" == 0 ]] || exit 1
echo 'PASS: evidence corpus utility controls'
