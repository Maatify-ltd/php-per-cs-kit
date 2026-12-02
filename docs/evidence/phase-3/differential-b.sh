#!/usr/bin/env bash
set -euo pipefail

# Phase 3 prototype of strategy B ("keep the rules, suppress only the exact false-positive pattern") as a DIFFERENTIAL
# check, not a hunk filter:
#   1. the preset MINUS the three overridden rules runs on a disposable copy; any change it would make is an ordinary
#      violation, so a real violation next to a false-positive pattern is never hidden;
#   2. each overridden rule runs alone on a copy of the unchanged source, the result is diffed with -U1, and every
#      changed block is classified by classify.awk: it is suppressed only if it matches that rule's pattern in its
#      structural context (a parameter list, an anonymous class, a case boundary) and preserves every non-whitespace
#      token; anything else is a violation;
#   3. independent of any tool diff, every fall-through CLAIM comment of the original must satisfy the wording and
#      position policy. The upstream fixer accepts "// no break?" and "// no break maybe" without a diff, so this
#      check cannot depend on changed blocks.
# The project is only read. File universe: every regular file of src (symlinks are refused); a file added or removed
# by the tool is an error. Exit 0 accepts, 8 reports violations, 2 is an error (tool, diff, traversal, record or input).
#
#   differential-b.sh <project-dir> [review-file]       (needs PHP_CS_FIXER)
# review-file: lines "relative/path<TAB>line of the owning case label<TAB>case label text<TAB>comment text" (a claim record) or
# the same plus a fifth field, a neighbor comment (a context record that resolves exactly that claim and neighbor).
dir="$1" review="${2:-}"
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
fixer="${PHP_CS_FIXER:?set PHP_CS_FIXER to the pinned php-cs-fixer binary}"
fail() { echo "differential-b: $*" >&2; exit 2; }
[[ -d "$dir/src" && ! -L "$dir/src" ]] || fail "no src directory (or src is a symlink) in $dir"
work="$(mktemp -d "${TMPDIR:-/tmp}/p3-diffb.XXXXXXXX")"; trap 'rm -rf -- "$work"' EXIT
# Bounded inputs: only directories and regular files with plain names. A symbolic link, a special file, a name with a
# newline or a tab, or a file with a NUL byte is refused (exit 2), and a failing traversal is an error, not an empty tree.
find "$dir/src" \( ! -type f ! -type d -o -name $'*\n*' -o -name $'*\t*' \) -print > "$work/unsupported" 2>"$work/ferr" || fail "traversal of src failed: $(head -c 200 "$work/ferr")"
[[ ! -s "$work/unsupported" ]] || fail "unsupported entry in src (symlink, special file, or a name with a newline or tab): $(head -n 1 "$work/unsupported")"
tool() { php "$fixer" "$@"; }
violations=0
unresolved=0

# review records: exactly four tab-separated fields, a numeric line, no duplicate key
if [[ -n "$review" ]]; then
  [[ -f "$review" ]] || fail "review file not found"
  awk -F'\t' '(NF != 4 && NF != 5) || $2 !~ /^[1-9][0-9]*$/ || $1 == "" || $4 == "" || (NF == 5 && $5 == "") { bad = 1 } END { exit bad }' "$review" || fail "malformed review record (need: path, label line, label text, comment[, neighbor comment])"
  [[ -z "$(cut -f1,2,4,5 "$review" | sort | uniq -d)" ]] || fail "duplicate review record"
fi
: > "$work/used"

universe() { (cd "$1" && find . -type f | sed 's|^\./||' | LC_ALL=C sort; exit "${PIPESTATUS[0]}"); }
universe "$dir/src" > "$work/universe" || fail "cannot list src"
[[ -s "$work/universe" ]] || fail "src contains no regular file"
while IFS= read -r f; do
  tr -d '\000' < "$dir/src/$f" 2>/dev/null | cmp -s - "$dir/src/$f" || fail "unsupported file (unreadable or containing a NUL byte): $f"
done < "$work/universe"

run_tool() { # run_tool <label> <rules-json> -> $work/<label> holds the tool's result on a copy of src
  local label="$1" json="$2" st=0
  cp -R "$dir/src" "$work/$label" || fail "cannot copy src (an unreadable file?)"
  (cd "$work" && tool fix --rules="$json" --using-cache=no --no-ansi --show-progress=none "$label") >"$work/out" 2>"$work/err" || st=$?
  [[ "$st" == 0 ]] || fail "the tool failed on $label (exit $st): $(head -c 200 "$work/err")"
  # `fix` exits 0 even when a file could not be linted and was left unfixed: that is an input error, never an accept
  if grep -q 'not fixed due to errors' "$work/out" "$work/err"; then fail "a source file could not be linted"; fi
  [[ -z "$(find "$work/$label" -type l -print -quit)" ]] || fail "the tool produced a symbolic link"
  universe "$work/$label" | cmp -s - "$work/universe" || fail "the tool added or removed a file ($label)"
}

# 1. every rule of the preset except the three overridden ones
run_tool others '{"@PER-CS3x0":true,"no_break_comment":false,"class_definition":false,"method_argument_space":false}'
st=0; diff -r -q "$dir/src" "$work/others" >/dev/null 2>&1 || st=$?
case "$st" in 0) ;; 1) echo "VIOLATION: rules of the preset other than the three overridden ones"; violations=1 ;; *) fail "comparison with the other rules failed (diff exit $st)" ;; esac

# 2. each overridden rule alone, on an untouched copy, then block classification
classify_blocks() { # classify_blocks <rule> <fixed-dir>
  local rule="$1" fixed="$2" f ds
  while IFS= read -r f; do
    ds=0; diff -U1 "$dir/src/$f" "$fixed/$f" > "$work/d.txt" 2>"$work/derr" || ds=$?
    case "$ds" in 0) continue ;; 1) ;; *) fail "diff failed on $f (exit $ds)" ;; esac
    # diff status 1 must come with at least one recognized hunk and at least one classified block
    grep -q '^@@ ' "$work/d.txt" || fail "diff reported a change on $f without a recognized hunk (binary or unsupported content)"
    awk -v mode=blocks -v rule="$rule" -v file="$f" -v orig="$dir/src/$f" -v review="$review" -v usedfile="$work/used" -f "$here/classify.awk" "$work/d.txt" > "$work/v.txt" 2>"$work/aerr" \
      || fail "the classifier failed on $f: $(head -c 200 "$work/aerr")"
    [[ -s "$work/v.txt" ]] || fail "diff reported a change on $f but no block was classified"
    while IFS=$'\t' read -r r ff b v why; do
      echo "$r $ff $b: $v ($why)"
      case "$v" in suppressed) ;; UNRESOLVED) unresolved=1 ;; *) violations=1 ;; esac
    done < "$work/v.txt"
  done < "$work/universe"
}
for entry in 'no_break_comment|{"no_break_comment":true}' \
             'class_definition|{"class_definition":{"inline_constructor_arguments":false,"space_before_parenthesis":true}}' \
             'method_argument_space|{"method_argument_space":{"after_heredoc":false}}'; do
  rule="${entry%%|*}"
  run_tool "$rule" "${entry#*|}"
  classify_blocks "$rule" "$work/$rule"
done

# 3. fall-through claim comments, independent of any tool diff
while IFS= read -r f; do
  [[ "$f" == *.php ]] || continue
  awk -v mode=claims -v file="$f" -v orig="$dir/src/$f" -v review="$review" -v usedfile="$work/used" -f "$here/classify.awk" /dev/null > "$work/v.txt" || fail "the claim check failed on $f"
  while IFS=$'\t' read -r r ff b v why; do
    echo "$r $ff $b: $v ($why)"
    case "$v" in UNRESOLVED) unresolved=1 ;; *) violations=1 ;; esac
  done < "$work/v.txt"
done < "$work/universe"

# review records that no block or claim consumed are reported, never silently accepted
if [[ -n "$review" ]]; then
  sort -u "$work/used" > "$work/used.sorted"
  while IFS=$'\t' read -r p l t c; do
    grep -qxF "$p"$'\t'"$l"$'\t'"$t"$'\t'"$c" "$work/used.sorted" || echo "INFO unused review record: $p line $l: $c"
  done < "$review"
fi
# 8 = a proven violation; 3 = unresolved context that needs a review (a non-success gate, not a proven violation)
if (( violations )); then exit 8; elif (( unresolved )); then exit 3; fi
exit 0
