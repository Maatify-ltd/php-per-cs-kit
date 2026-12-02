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
[[ "$failed" == 0 ]] || exit 1
echo 'PASS: evidence cases utility controls'
