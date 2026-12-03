#!/usr/bin/env bash
set -euo pipefail

# Controls for scripts/evidence-composed-cases.php (F9-04): an Error or an Unresolved result is never a proof of an expected
# violation, a truncated or inconsistent specimen set and unreadable inputs fail the run, and a result file that cannot be
# written fails it. The tool is a stand-in with no dependency: it lists the copied files and leaves them unchanged, or
# breaks the syntax of one file, which is a path-specific operational error of the strategy B lane.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)"
work="$(mktemp -d "${TMPDIR:-/tmp}/per-cs-kit-cases.XXXXXXXX")"
trap 'rm -rf -- "$work"' EXIT
failed=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1" >&2; failed=1; }
run() { php "$root/scripts/evidence-composed-cases.php" "$@" >"$work/out" 2>"$work/err"; }

cat > "$work/tool.php" <<'PHP'
<?php
// Stand-in tool: lists every PHP file of the copy; `fix` breaks the syntax of any file whose name starts with "break".
$dir = getcwd() . '/copy';
$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
    $files[] = substr($file->getPathname(), strlen($dir) + 1);
}
sort($files);
if ($argv[1] === 'list-files') {
    foreach ($files as $file) {
        echo "'./copy/" . $file . "'\n";
    }
    exit(0);
}
foreach ($files as $file) {
    if (str_starts_with($file, 'link') && $argv[1] !== 'list-files') {
        // A path-specific whole-lane failure: the tool leaves a symbolic link in the copy.
        unlink($dir . '/' . $file);
        symlink($dir . '/other.php', $dir . '/' . $file);
        exit(0);
    }
    if (str_starts_with($file, 'break')) {
        file_put_contents($dir . '/' . $file, "<?php\n\$x = (;\n");
    }
}
exit(0);
PHP

good="<?php\n\n\$value = 1;\n"
mk() { mkdir -p "$1"; printf "$good" > "$1/$2.php"; printf '%s\n' "$3" > "$1/$2.expect"; }

mk "$work/clean" ok-case accept
status=0; run "$work/tool.php" probes "$work/clean" "$work/o.tsv" 1 || status=$?
[[ "$status" == 0 ]] && grep -q 'accept -> all accepted \[agree\]' "$work/out" && ok 'an accepted specimen with an accept expectation agrees' || { bad "a clean specimen exited $status"; cat "$work/out" "$work/err" >&2; }

mk "$work/error" breaks-syntax reject
status=0; run "$work/tool.php" probes "$work/error" "$work/o.tsv" 1 || status=$?
[[ "$status" == 1 ]] && grep -q 'NOT-A-VERDICT' "$work/out" && ok 'a path-specific operational error on an expected reject is not agreement and fails the run' || { bad "an operational error on an expected reject exited $status"; cat "$work/out" "$work/err" >&2; }
grep -q $'\terror\t' "$work/o.tsv" && ok 'the row keeps the actual worst outcome (error), not a folded reject' || bad 'the row folded the error into another word'

status=0; run "$work/tool.php" probes "$work/clean" "$work/o.tsv" 2 || status=$?
[[ "$status" == 2 ]] && grep -q 'incomplete or changed' "$work/err" && ok 'a truncated specimen set (fewer cases than expected) fails the run' || bad "a truncated set exited $status"

mk "$work/orphan" a accept; printf 'accept\n' > "$work/orphan/b.expect"
status=0; run "$work/tool.php" probes "$work/orphan" "$work/o.tsv" 1 || status=$?
[[ "$status" == 2 ]] && grep -q 'has no specimen' "$work/err" && ok 'an expectation without a specimen fails the run' || bad "an orphan expectation exited $status"

mk "$work/noexpect" a accept; rm "$work/noexpect/a.expect"
status=0; run "$work/tool.php" probes "$work/noexpect" "$work/o.tsv" 1 || status=$?
[[ "$status" == 2 ]] && ok 'a specimen without an expectation fails the run (never read as empty)' || bad "a missing expectation exited $status"

mk "$work/unreadable" a accept; chmod 000 "$work/unreadable/a.php"
if [[ "$(id -u)" != 0 ]]; then
  status=0; run "$work/tool.php" probes "$work/unreadable" "$work/o.tsv" 1 || status=$?
  [[ "$status" == 2 ]] && grep -q 'cannot read' "$work/err" && ok 'an unreadable specimen fails the run instead of being cast to an empty source' || bad "an unreadable specimen exited $status"
else
  echo 'NOTE: the unreadable-specimen control is not exercised: it needs a non-root user'
fi
chmod 644 "$work/unreadable/a.php"

mkdir -p "$work/corpus"
printf '{"a b":[true,"<?php\\n\\n$x = 1;\\n"],"a-b":[true,"<?php\\n\\n$x = 2;\\n"]}' > "$work/corpus/cases.json"
status=0; run "$work/tool.php" corpus "$work/corpus" "$work/o.tsv" 2 || status=$?
[[ "$status" == 2 ]] && grep -q 'share the path' "$work/err" && ok 'two cases that normalise to one path fail the run' || bad "a path collision exited $status"

status=0; run "$work/tool.php" probes "$work/clean" "$work/missing-directory/o.tsv" 1 || status=$?
[[ "$status" == 2 ]] && ok 'an unwritable result file fails the run' || bad "an unwritable result file exited $status"

status=0; run "$work/tool.php" probes "$work/does-not-exist" "$work/o.tsv" 1 || status=$?
[[ "$status" == 2 ]] && ok 'a missing input directory fails the run' || bad "a missing directory exited $status"

mk "$work/reject-clean" r reject
status=0; run "$work/tool.php" probes "$work/reject-clean" "$work/o.tsv" 1 || status=$?
[[ "$status" == 1 ]] && grep -q 'reject -> all accepted \[DIFFERENT\]' "$work/out" && ok 'a clean source against an expected reject is a difference' || bad "an unexpected accept exited $status"

mkdir -p "$work/unparsable"
printf '<?php\n\n$x = (;\n' > "$work/unparsable/broken.php"; printf 'reject\n' > "$work/unparsable/broken.expect"
mk "$work/unparsable" fine accept
status=0; run "$work/tool.php" probes "$work/unparsable" "$work/o.tsv" 2 || status=$?
[[ "$status" == 1 ]] && grep -q 'NOT-A-VERDICT' "$work/out" && ok 'an unparsable specimen on an expected reject is not agreement and fails the run' || { bad "an unparsable specimen exited $status"; cat "$work/out" "$work/err" >&2; }
row="$(grep '^broken' "$work/o.tsv")"
[[ "$row" == *$'\tnot-run\tnot-run\tnot-run\tnot-run\tnot-run\t'* && "$row" == *'parse:Error:PARSE_FAILURE'* ]] && ok 'the components that never ran are written as not-run, never accepted, and the parse code is kept' || { bad "an unparsable row was: $row"; }
grep -q '^fine' "$work/o.tsv" && [[ "$(grep '^fine' "$work/o.tsv")" != *not-run* ]] && ok 'a parsable case beside it keeps its real component outcomes' || bad 'a parsable case was marked not-run'

mkdir -p "$work/abort"
mk "$work/abort" link-me reject; mk "$work/abort" other accept
status=0; run "$work/tool.php" probes "$work/abort" "$work/abort.tsv" 2 || status=$?
[[ "$status" == 2 ]] && grep -q 'failed as a whole (STRATEGY_B_TREE_CHANGED at link-me.php)' "$work/err" && grep -q 'never verified' "$work/err" && ok 'a path-specific whole-lane failure fails the run and names the originating diagnostic' || { bad "a whole-lane failure exited $status"; cat "$work/err" >&2; }
[[ ! -s "$work/abort.tsv" ]] && ok 'no row is written for the other, never-verified file (no false accepted component)' || bad 'a result file was written after a whole-lane failure'
mkdir -p "$work/abort-corpus"
printf '{"link-me":[false,"<?php\\n\\n$x = 1;\\n"],"other":[true,"<?php\\n\\n$x = 2;\\n"]}' > "$work/abort-corpus/cases.json"
status=0; run "$work/tool.php" corpus "$work/abort-corpus" "$work/abort2.tsv" 2 || status=$?
[[ "$status" == 2 && ! -s "$work/abort2.tsv" ]] && grep -q 'failed as a whole' "$work/err" && ok 'the comparative corpus mode fails the same way and leaves no apparently valid rows' || { bad "a whole-lane failure in corpus mode exited $status"; cat "$work/err" >&2; }

# --- F9-06: the result file is the report of ONE attempt -------------------------------------------------------------------
life="$work/life"; mk "$life" a accept
status=0; run "$work/tool.php" probes "$life" "$work/life.tsv" 1 || status=$?
[[ "$status" == 0 && -s "$work/life.tsv" ]] && ok 'a first, successful attempt writes its report' || bad "the first attempt exited $status"
status=0; run "$work/tool.php" probes "$life" "$work/life.tsv" 2 || status=$?
[[ "$status" == 2 && ! -e "$work/life.tsv" ]] && ok 'an input rejection after a success leaves no stale successful report' || bad "a stale report survived an input rejection (status $status)"
status=0; run "$work/tool.php" probes "$life" "$work/life.tsv" 1 || status=$?
mk "$life" link-me reject
status=0; run "$work/tool.php" probes "$life" "$work/life.tsv" 2 || status=$?
[[ "$status" == 2 && ! -e "$work/life.tsv" ]] && ok 'a whole-lane abort after a success leaves no stale successful report' || bad "a stale report survived a whole-lane abort (status $status)"
ls "$work" | grep -q 'life.tsv.partial' && bad 'a temporary partial file was left behind' || ok 'no temporary partial file is left behind'

printf 'keep\n' > "$work/target.txt"; ln -s "$work/target.txt" "$work/link.tsv"
status=0; run "$work/tool.php" probes "$work/clean" "$work/link.tsv" 1 || status=$?
[[ "$status" == 2 && "$(cat "$work/target.txt")" == keep && -L "$work/link.tsv" ]] && grep -q 'symbolic link' "$work/err" && ok 'a result path that is a symbolic link is refused and its target is untouched' || bad "a symbolic result path exited $status"
mkdir -p "$work/dir.tsv"
status=0; run "$work/tool.php" probes "$work/clean" "$work/dir.tsv" 1 || status=$?
[[ "$status" == 2 && -d "$work/dir.tsv" ]] && grep -q 'not a regular file' "$work/err" && ok 'a result path that is a directory is refused' || bad "a directory result path exited $status"

# An incomplete write (file size limit, with the signal ignored so the write returns short) is a failure with no report left.
if ( trap '' XFSZ; ulimit -f 1 2>/dev/null ) ; then
  mkdir -p "$work/big"
  for i in 1 2 3 4 5 6 7 8 9 10 11 12 13 14 15 16 17 18 19 20 21 22 23 24 25 26 27 28 29 30; do mk "$work/big" "case-with-a-fairly-long-name-$i" accept; done
  status=0; ( trap '' XFSZ; ulimit -f 1; run "$work/tool.php" probes "$work/big" "$work/big.tsv" 30 ) || status=$?
  [[ "$status" == 2 && ! -e "$work/big.tsv" ]] && ! ls "$work" | grep -q 'big.tsv.partial' && ok 'an incomplete write fails the run and leaves neither a report nor a partial file' || bad "an incomplete write exited $status"
else
  echo 'NOTE: the incomplete-write control is not exercised: the file size limit cannot be set here'
fi

# --- F9-07: input shape, identity and verdict integrity ----------------------------------------------------------------------
mk "$work/numeric" 123 accept
status=0; run "$work/tool.php" probes "$work/numeric" "$work/numeric.tsv" 1 || status=$?
[[ "$status" == 0 ]] && grep -q '^123	' "$work/numeric.tsv" && ok 'a specimen whose name is all digits is a case, not a type error' || { bad "a numeric specimen name exited $status"; cat "$work/err" >&2; }
mkdir -p "$work/numeric-corpus"
printf '{"123":[true,"<?php\\n\\n$x = 1;\\n"]}' > "$work/numeric-corpus/cases.json"
status=0; run "$work/tool.php" corpus "$work/numeric-corpus" "$work/numeric-corpus.tsv" 1 || status=$?
[[ "$status" == 0 ]] && grep -q '^123	' "$work/numeric-corpus.tsv" && ok 'a corpus key that is all digits is a case, not a type error' || { bad "a numeric corpus key exited $status"; cat "$work/err" >&2; }

corpus_case() { # corpus_case <label> <json> <expected count> <expected status> <stderr pattern>
  mkdir -p "$work/cc-$1"; printf '%s' "$2" > "$work/cc-$1/cases.json"
  local status=0
  run "$work/tool.php" corpus "$work/cc-$1" "$work/cc-$1.tsv" "$3" || status=$?
  if [[ "$status" == "$4" ]] && { [[ "$5" == - ]] || grep -q -- "$5" "$work/err"; } && { [[ "$4" != 2 ]] || [[ ! -e "$work/cc-$1.tsv" ]]; }; then ok "$1"
  else bad "$1 (status $status)"; cat "$work/err" >&2; fi
}
src='"<?php\\n\\n$x = 1;\\n"'
corpus_case 'a missing expectation flag is rejected input, not a donor reject' "{\"a\":[$src]}" 1 2 'unexpected case shape'
corpus_case 'a null expectation flag is rejected input' "{\"a\":[null,$src]}" 1 2 'unexpected case shape'
corpus_case 'a non-boolean expectation flag is rejected input' "{\"a\":[\"yes\",$src]}" 1 2 'unexpected case shape'
corpus_case 'a tab in a case name is rejected before it can break a row' "{\"a\\tb\":[true,$src]}" 1 2 'control character'
corpus_case 'a line break in a case name is rejected' "{\"a\\nb\":[true,$src]}" 1 2 'control character'
corpus_case 'an empty case name is rejected' "{\"\":[true,$src]}" 1 2 'empty or holds'
corpus_case 'a key given twice is rejected, not silently collapsed' "{\"a\":[true,$src],\"a\":[false,$src]}" 1 2 'more than once'
corpus_case 'a key given twice is rejected even when the count is then as expected' "{\"a\":[true,$src],\"b\":[true,$src],\"a\":[false,$src]}" 2 2 'more than once'
corpus_case 'the same text inside a value is not a duplicate key' "{\"a\":[true,\"<?php\\n\\n\$s = ['a' => 1, 'a' => 2];\\n\"],\"b\":[true,$src]}" 2 0 -

# The corpus contract: comparative differences are reported and do not fail the run; an operational failure does, after a complete report.
mkdir -p "$work/mix"
printf '{"fine":[true,%s],"disagrees":[false,%s],"breaks-it":[false,%s]}' "$src" "$src" "$src" > "$work/mix/cases.json"
status=0; run "$work/tool.php" corpus "$work/mix" "$work/mix.tsv" 3 || status=$?
[[ "$status" == 1 && "$(grep -c . "$work/mix.tsv")" == 4 ]] && grep -q 'operational failure' "$work/err" && ok 'an operational failure beside a valid case and a legitimate disagreement fails the run after writing every row' || { bad "a mixed corpus exited $status"; cat "$work/err" >&2; }
grep -q '^disagrees.*DIFFERENT' "$work/mix.tsv" && ok 'the legitimate disagreement is a row, not hidden' || bad 'the disagreement row is missing'
mkdir -p "$work/diff-only"
printf '{"fine":[true,%s],"disagrees":[false,%s]}' "$src" "$src" > "$work/diff-only/cases.json"
status=0; run "$work/tool.php" corpus "$work/diff-only" "$work/diff-only.tsv" 2 || status=$?
[[ "$status" == 0 && "$(grep -c . "$work/diff-only.tsv")" == 3 ]] && grep -q 'operational failure (error or not-run, not a verdict of any kind): 0' "$work/out" && ok 'comparative disagreement alone is not an operational failure and does not fail the corpus run' || { bad "a disagreement-only corpus exited $status"; cat "$work/err" >&2; }
# --- F9-06-R9: refusal order, aliases, input collisions and the temporary file -----------------------------------------------
# A wrong count or mode is a refusal of an attempt on a SAFE path: the earlier report is removed.
r9="$work/r9"; mk "$r9" a accept
status=0; run "$work/tool.php" probes "$r9" "$work/r9.tsv" 1 || status=$?
[[ "$status" == 0 && -s "$work/r9.tsv" ]] || bad "the r9 baseline run exited $status"
status=0; run "$work/tool.php" probes "$r9" "$work/r9.tsv" 0 || status=$?
[[ "$status" == 2 && ! -e "$work/r9.tsv" ]] && ok 'a count of zero after a success leaves no stale report (usage refusal on a safe path removes it)' || bad "a stale report survived a zero count (status $status)"
status=0; run "$work/tool.php" probes "$r9" "$work/r9.tsv" 1 || status=$?
status=0; run "$work/tool.php" bogus "$r9" "$work/r9.tsv" 1 || status=$?
[[ "$status" == 2 && ! -e "$work/r9.tsv" ]] && ok 'an unknown mode after a success leaves no stale report' || bad "a stale report survived an unknown mode (status $status)"

# An unsafe path is refused untouched: the result path is an input (also through aliases and a hard link), never deleted.
keep="$(cat "$r9/a.php")"
for alias in "$r9/a.php" "$r9/./a.php" "$r9/../r9/a.php" "$work/r9/../r9/a.php"; do
  status=0; run "$work/tool.php" probes "$r9" "$alias" 1 || status=$?
  [[ "$status" == 2 && "$(cat "$r9/a.php")" == "$keep" && -f "$r9/a.expect" ]] && grep -q 'same file' "$work/err" && ok "a result path that is an input ($alias) is refused and the input is untouched" || { bad "the input was touched or accepted through $alias (status $status)"; cat "$work/err" >&2; }
done
ln "$r9/a.php" "$work/hard.tsv"
status=0; run "$work/tool.php" probes "$r9" "$work/hard.tsv" 1 || status=$?
[[ "$status" == 2 && "$(cat "$r9/a.php")" == "$keep" && "$(cat "$work/hard.tsv")" == "$keep" ]] && ok 'a hard link to an input is the same file and is refused untouched' || bad "a hard link to an input was used (status $status)"
mkdir -p "$work/r9c"; printf '{"a":[true,"<?php\\n\\n$x = 1;\\n"]}' > "$work/r9c/cases.json"; keepjson="$(cat "$work/r9c/cases.json")"
status=0; run "$work/tool.php" corpus "$work/r9c" "$work/r9c/./cases.json" 1 || status=$?
[[ "$status" == 2 && "$(cat "$work/r9c/cases.json")" == "$keepjson" ]] && ok 'the corpus input file is never the result file, not even through an alias' || bad "cases.json was replaced (status $status)"
ln -s "$r9/a.php" "$work/inlink.tsv"
status=0; run "$work/tool.php" probes "$r9" "$work/inlink.tsv" 1 || status=$?
[[ "$status" == 2 && -L "$work/inlink.tsv" && "$(cat "$r9/a.php")" == "$keep" ]] && ok 'a link to an input is refused as a link, untouched' || bad "a link to an input was followed (status $status)"

# The tool executable is protected like an input: given as the result path (directly, through an alias or a hard link) it is refused untouched.
tool_sum="$(cksum < "$work/tool.php")"
for alias in "$work/tool.php" "$work/./tool.php" "$work/../$(basename "$work")/tool.php"; do
  status=0; run "$work/tool.php" probes "$r9" "$alias" 1 || status=$?
  [[ "$status" == 2 && "$(cksum < "$work/tool.php")" == "$tool_sum" ]] && grep -q 'same file' "$work/err" && ok "the tool executable given as the result path ($alias) is refused and untouched" || { bad "the tool executable was removed or accepted through $alias (status $status)"; cat "$work/err" >&2; }
done
ln "$work/tool.php" "$work/tool-hard.tsv"
status=0; run "$work/tool.php" probes "$r9" "$work/tool-hard.tsv" 1 || status=$?
[[ "$status" == 2 && "$(cksum < "$work/tool.php")" == "$tool_sum" && "$(cksum < "$work/tool-hard.tsv")" == "$tool_sum" ]] && ok 'a hard link to the tool executable is the same file and is refused untouched' || bad "a hard link to the tool executable was used (status $status)"
mkdir -p "$work/toolbin"; cp "$work/tool.php" "$work/toolbin/tool2.php"
status=0; run "$work/toolbin/tool2.php" probes "$r9" "$work/toolbin/../toolbin/tool2.php" 1 || status=$?
[[ "$status" == 2 && -f "$work/toolbin/tool2.php" ]] && ok 'a tool outside the specimen directory is protected too' || bad "a tool outside the specimen directory was removed (status $status)"

# The temporary file: an existing entry of that name (a link to an input, or a regular file) is never opened, followed or removed.
printf 'input text' > "$work/input.txt"
ln -s "$work/input.txt" "$work/out.tsv.partial-planted"
status=0; php -r 'require $argv[1]; $e = writeEvidenceOutput($argv[2], "new report", $argv[3]); echo $e ?? "NO-ERROR";' "$root/scripts/evidence-output.php" "$work/out.tsv" "$work/out.tsv.partial-planted" >"$work/out" 2>"$work/err" || status=$?
[[ "$(cat "$work/input.txt")" == 'input text' && -L "$work/out.tsv.partial-planted" && ! -e "$work/out.tsv" ]] && grep -q 'cannot create the temporary file' "$work/out" && ok 'a planted link at the temporary name is neither followed nor removed and nothing is written through it' || { bad 'a planted temporary link was followed or removed'; cat "$work/out" >&2; }
printf 'someone else' > "$work/out2.tsv.partial-planted"
status=0; php -r 'require $argv[1]; $e = writeEvidenceOutput($argv[2], "new report", $argv[3]); echo $e ?? "NO-ERROR";' "$root/scripts/evidence-output.php" "$work/out2.tsv" "$work/out2.tsv.partial-planted" >"$work/out" 2>"$work/err" || status=$?
[[ "$(cat "$work/out2.tsv.partial-planted")" == 'someone else' && ! -e "$work/out2.tsv" ]] && grep -q 'cannot create the temporary file' "$work/out" && ok 'a pre-existing regular file at the temporary name is left untouched and the write is refused' || bad 'a pre-existing temporary entry was overwritten'
status=0; php -r 'require $argv[1]; $e = writeEvidenceOutput($argv[2], "new report"); echo $e ?? "NO-ERROR";' "$root/scripts/evidence-output.php" "$work/out3.tsv" >"$work/out" 2>"$work/err" || status=$?
[[ "$(cat "$work/out")" == NO-ERROR && "$(cat "$work/out3.tsv")" == 'new report' ]] && ! ls "$work" | grep -q 'out3.tsv.partial' && ok 'the default temporary name writes the report and leaves no temporary file' || bad 'the default temporary write failed'

# --- F9-07-R9: the shape of cases.json is exact -------------------------------------------------------------------------------
shape_case() { # shape_case <label> <json> <expected count> <expected status> <stderr pattern>
  mkdir -p "$work/sh-$1"; printf '%s' "$2" > "$work/sh-$1/cases.json"
  local status=0
  run "$work/tool.php" corpus "$work/sh-$1" "$work/sh-$1.tsv" "$3" || status=$?
  if [[ "$status" == "$4" ]] && { [[ "$5" == - ]] || grep -q -- "$5" "$work/err"; } && { [[ "$4" != 2 ]] || [[ ! -e "$work/sh-$1.tsv" ]]; }; then ok "$1"
  else bad "$1 (status $status)"; cat "$work/err" >&2; fi
}
shape_case 'a root that is a list of cases is rejected, not given numeric identities' "[[true,$src]]" 1 2 'not a JSON object'
shape_case 'a case that is an object with numeric keys is not a tuple' "{\"a\":{\"0\":true,\"1\":$src}}" 1 2 'exactly'
shape_case 'a case with a third member is rejected' "{\"a\":[true,$src,123]}" 1 2 'exactly'
shape_case 'a case with one member is rejected' '{"a":[true]}' 1 2 'exactly'
shape_case 'a source that is not a string is rejected' '{"a":[true,123]}' 1 2 'exactly'
shape_case 'a scalar root is rejected' '"text"' 1 2 'not a JSON object'
shape_case 'an empty object root is the wrong count, not a crash' '{}' 1 2 'incomplete or changed'
shape_case 'a name with an escaped quote and a backslash is a valid name' "{\"a\\\"b\\\\c\":[true,$src]}" 1 0 -
shape_case 'a name with a non-ASCII character is a valid name' "{\"caf\\u00e9\":[true,$src]}" 1 0 -
shape_case 'numeric string keys are still valid names' "{\"0\":[true,$src],\"1\":[true,$src]}" 2 0 -
# F9-10-R13: a previous report that cannot be removed (no permission) refuses the attempt; it is neither removed nor rewritten.
if [[ "$(id -u)" != 0 ]]; then
  mkdir -p "$work/locked"; printf 'previous report\n' > "$work/locked/o.tsv"; chmod 555 "$work/locked"
  status=0; run "$work/tool.php" probes "$work/clean" "$work/locked/o.tsv" 1 || status=$?
  chmod 755 "$work/locked"
  [[ "$status" == 2 && "$(cat "$work/locked/o.tsv")" == 'previous report' ]] && grep -q 'cannot be removed' "$work/err" \
    && ok 'a previous report that cannot be removed refuses the run (exit 2) and stays unchanged on disk' \
    || bad "an unremovable previous report: exit $status, content $(cat "$work/locked/o.tsv" 2>/dev/null)"
else
  echo 'NOTE: the unremovable-report control is not exercised: it needs a non-root user'
fi

[[ "$failed" == 0 ]] || exit 1
echo 'PASS: evidence cases utility controls'
