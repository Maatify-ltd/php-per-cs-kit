#!/usr/bin/env bash
set -euo pipefail

# Phase 3 prototype of strategy B ("keep the rules, suppress only an exact false-positive pattern"), as a DIFFERENTIAL
# check, not a hunk filter:
#   1. run the pinned tool on a disposable copy with the preset MINUS the three overridden rules; any change it would
#      make is an ordinary violation (exit 8), so a real violation next to a false-positive pattern is never hidden;
#   2. for each overridden rule alone, on a disposable copy of the unchanged source, diff the result with -U1 and
#      classify every changed block. A block is suppressed only if it matches that rule's exact false-positive pattern;
#      any other block is a violation (exit 8).
# The project directory is only read. Tool errors, an unknown rule or any unclassifiable output exit non-zero.
#
#   differential-b.sh <project-dir> [review-file]       (needs PHP_CS_FIXER; exit 0 accept, 8 violations, 2 error)
# review-file: lines "relative/path<TAB>case label line<TAB>comment text" for reviewer-confirmed unusual wording.
dir="$1" review="${2:-}"
fixer="${PHP_CS_FIXER:?set PHP_CS_FIXER to the pinned php-cs-fixer binary}"
fail() { echo "differential-b: $*" >&2; exit 2; }
[[ -d "$dir/src" ]] || fail "no src directory in $dir"
work="$(mktemp -d "${TMPDIR:-/tmp}/p3-diffb.XXXXXXXX")"; trap 'rm -rf -- "$work"' EXIT
preset='@PER-CS3x0'
tool() { php "$fixer" "$@"; }
violations=0

# 1. every rule of the preset except the three overridden ones
cp -R "$dir/src" "$work/others"
st=0; (cd "$work" && tool fix --rules='{"@PER-CS3x0":true,"no_break_comment":false,"class_definition":false,"method_argument_space":false}' --using-cache=no --no-ansi --show-progress=none others) >"$work/out" 2>"$work/err" || st=$?
[[ "$st" == 0 ]] || fail "the tool failed on the other rules (exit $st): $(head -c 200 "$work/err")"
# `fix` exits 0 even when a file could not be linted and was left unfixed: that is an input error, never an accept
if grep -q 'not fixed due to errors' "$work/out" "$work/err"; then fail "a source file could not be linted"; fi
if ! diff -r "$dir/src" "$work/others" >/dev/null; then echo "VIOLATION: rules of the preset other than the three overridden ones"; violations=1; fi

# 2. each overridden rule alone, on an untouched copy
classify() { # classify <rule> <original-dir> <fixed-dir> : prints one verdict line per changed block
  local rule="$1" orig="$2" fixed="$3" f
  while IFS= read -r f; do
    diff -U1 "$orig/$f" "$fixed/$f" | awk -v rule="$rule" -v file="$f" -v orig="$orig/$f" -v review="$review" '
      function trim(s) { gsub(/^[ \t]+|[ \t]+$/, "", s); return s }
      function squash(s) { gsub(/[ \t]+/, "", s); return s }
      function question(c,   t) { t = trim(c); sub(/^\/\/[ \t]*/, "", t); return (t ~ /\?$/ || t ~ /؟$/ || t ~ /^("|\047|“)/) }
      function clear(c,   t) { t = tolower(trim(c)); sub(/^\/\/[ \t]*/, "", t); sub(/[.!]+$/, "", t)
        return (t ~ /^(deliberate |intentional |intentionally )?(fall[- ]?through|falls through|falling through)( intentionally| on purpose)?$/ || t == "no break") }
      # a fall-through comment is only meaningful before ANOTHER case: the next significant line must be a case or default
      function beforeNextCase(lineno,   n, line, answer) {
        n = 0; answer = 0
        while ((getline line < orig) > 0) {
          n++; if (n <= lineno) continue
          if (line ~ /^[ 	]*$/ || line ~ /^[ 	]*(\/\/|\/\*|\*)/) continue
          answer = (line ~ /^[ 	]*case .*:[ 	]*$/ || line ~ /^[ 	]*default:[ 	]*$/); break
        }
        close(orig); return answer
      }
      function reviewed(c, lineno,   caseline, n, line, found, rl, parts) {
        if (review == "") return 0
        caseline = ""; n = 0
        while ((getline line < orig) > 0) { n++; if (n >= lineno) break; if (line ~ /^[ \t]*case .*:[ \t]*$/ || line ~ /^[ \t]*default:[ \t]*$/) caseline = trim(line) }
        close(orig); found = 0
        while ((getline rl < review) > 0) { split(rl, parts, "\t"); if (parts[1] == file && parts[2] == caseline && "// " parts[3] == trim(c)) found = 1 }
        close(review); return found
      }
      function flush(   joined, i) {
        if (nrem == 0 && nadd == 0) return
        verdict = "VIOLATION"
        if (rule == "method_argument_space" && nrem == 1 && trim(rem[1]) == "" && nadd == 0 && after ~ /^[ \t]*#\[/) verdict = "suppressed"
        else if (rule == "class_definition" && nrem >= 2 && nadd == 1 && rem[1] ~ /^[ \t]*#\[/ && rem[nrem] ~ /\)\][ \t]*$/) {
          joined = ""; for (i = 1; i <= nrem; i++) joined = joined rem[i]
          if (squash(joined) == squash(add[1])) verdict = "suppressed" }
        else if (rule == "no_break_comment" && nrem == 1 && nadd == 1 && trim(add[1]) == "// no break" && rem[1] ~ /^[ 	]*\/\// && !question(rem[1]) && clear(rem[1]) && beforeNextCase(startline)) verdict = "suppressed"
        else if (rule == "no_break_comment" && nrem == 0 && nadd == 1 && trim(add[1]) == "// no break" && before ~ /^[ \t]*\/\//) {
          if (!question(before) && (clear(before) || reviewed(trim(before), beforeno)) && beforeNextCase(beforeno)) verdict = "suppressed" }
        printf "%s\t%s\tblock at original line %d\t%s\n", rule, file, startline, verdict
        nrem = 0; nadd = 0 }
      /^@@/ { flush(); split($0, h, /[ ,+-]+/); lineno = h[2] - 1; before = ""; next }
      /^---|^\+\+\+/ { next }
      { c = substr($0, 1, 1); text = substr($0, 2) }
      c == " " { if (nrem || nadd) { after = text; flush() } lineno++; before = text; beforeno = lineno; next }
      c == "-" { if (!nrem && !nadd) startline = lineno + 1; rem[++nrem] = text; lineno++; next }
      c == "+" { if (!nrem && !nadd) startline = lineno + 1; add[++nadd] = text; next }
      END { after = ""; flush() }'
  done < <(cd "$fixed" && find . -type f -name '*.php' | sed 's|^\./||' | sort)
}
for entry in 'no_break_comment|{"no_break_comment":true}' \
             'class_definition|{"class_definition":{"inline_constructor_arguments":false,"space_before_parenthesis":true}}' \
             'method_argument_space|{"method_argument_space":{"after_heredoc":false}}'; do
  rule="${entry%%|*}" json="${entry#*|}"
  cp -R "$dir/src" "$work/$rule"
  st=0; (cd "$work" && tool fix --rules="$json" --using-cache=no --no-ansi --show-progress=none "$rule") >"$work/out" 2>"$work/err" || st=$?
  [[ "$st" == 0 ]] || fail "the tool failed on $rule (exit $st): $(head -c 200 "$work/err")"
  if grep -q 'not fixed due to errors' "$work/out" "$work/err"; then fail "a source file could not be linted"; fi
  while IFS=$'\t' read -r r f b v; do
    echo "$r $f $b: $v"
    [[ "$v" == suppressed ]] || violations=1
  done < <(classify "$rule" "$dir/src" "$work/$rule")
done
exit $(( violations ? 8 : 0 ))
