# Study classifier for differential-b.sh. Two modes, selected by -v mode=...
#   mode=blocks  : read `diff -U1 original fixed` from stdin; print one verdict line per changed block.
#   mode=claims  : read nothing (BEGIN only); print a VIOLATION line for every fall-through CLAIM comment of the
#                  original file that breaks the wording and position policy, independently of any tool diff.
# Variables: rule, file (relative path), orig (original file path), review (record file or empty), usedfile (where
# consumed review records are appended, or empty).
# The original file is loaded once; structural questions (which case owns a comment, whether a blank line is inside a
# parameter list, whether an attribute belongs to an anonymous class) are answered from it, never from the diff alone.
# Brace and parenthesis scanning ignores quoted strings and // comments. Anything it cannot place is not suppressed.

function trim(s) { gsub(/^[ \t]+|[ \t]+$/, "", s); return s }
function stripquoted(s) { gsub(/'[^']*'/, "", s); gsub(/"[^"]*"/, "", s); sub(/\/\/.*$/, "", s); return s }
# whitespace is removed OUTSIDE quoted strings only, so a changed string literal never compares equal
function normalize(s,   out, i, c, q) {
  out = ""; q = ""
  for (i = 1; i <= length(s); i++) {
    c = substr(s, i, 1)
    if (q != "") { out = out c; if (c == "\\") { i++; out = out substr(s, i, 1) } else if (c == q) q = ""; continue }
    if (c == "'" || c == "\"") { q = c; out = out c; continue }
    if (c != " " && c != "\t") out = out c
  }
  return out
}
# a question has a question mark (ASCII, Arabic or full-width) OUTSIDE quoted text, or starts with a quote. A question
# mark that is itself quoted ("the ? token") does not make a sentence a question.
function question(c,   t) { t = trim(c); sub(/^\/\/[ \t]*/, "", t)
  if (t ~ /^("|\047|“)/) return 1
  gsub(/“[^”]*”/, "", t); gsub(/"[^"]*"/, "", t); gsub(/\047[^\047]*\047/, "", t)
  return (t ~ /\?/ || t ~ /؟/ || t ~ /？/) }
function clear(c,   t) { t = tolower(trim(c)); sub(/^\/\/[ \t]*/, "", t); sub(/[.!]+$/, "", t)
  return (t ~ /^(deliberate |intentional |intentionally )?(fall[- ]?through|falls through|falling through)( intentionally| on purpose)?$/ || t == "no break") }
function islabel(s) { return (s ~ /^[ \t]*case .*:[ \t]*$/ || s ~ /^[ \t]*default[ \t]*:[ \t]*$/) }
function iscomment(s) { return (s ~ /^[ \t]*\/\// || s ~ /^[ \t]*\/\*.*\*\/[ \t]*$/) }

# owner[i] = line number of the case or default label that owns line i (same brace depth, same switch), or 0
function load(   line, i, d, k, code, ch, n) {
  N = 0
  while ((getline line < orig) > 0) L[++N] = line
  close(orig)
  d = 0
  for (i = 1; i <= N; i++) {
    code = stripquoted(L[i])
    depthAt[i] = d
    if (islabel(L[i])) cur[d] = i
    owner[i] = (d in cur) ? cur[d] : 0
    n = length(code)
    for (k = 1; k <= n; k++) { ch = substr(code, k, 1); if (ch == "{") d++; else if (ch == "}") { d--; for (j in cur) if (j + 0 > d) delete cur[j] } }
  }
  if (review != "") {
    while ((getline rl < review) > 0) { split(rl, p, "\t"); if (p[1] == file) rec[p[2] SUBSEP p[3] SUBSEP p[4]] = 1 }
    close(review)
  }
}
function reviewed(c, lineno,   o) {
  if (review == "" || owner[lineno] == 0) return 0
  o = owner[lineno]
  if ((o SUBSEP trim(L[o]) SUBSEP substr(trim(c), 4)) in rec) {
    if (usedfile != "") printf "%s\t%d\t%s\t%s\n", file, o, trim(L[o]), substr(trim(c), 4) >> usedfile
    return 1 }
  return 0
}
function nextSignificant(lineno,   n) {
  for (n = lineno + 1; n <= N; n++) { if (L[n] ~ /^[ \t]*$/ || iscomment(L[n])) continue; return n }
  return 0
}
function beforeNextCase(lineno,   n) { n = nextSignificant(lineno); return (n > 0 && islabel(L[n])) }

# is the blank line at `lineno` directly inside a function or fn parameter list?
function inParameterList(lineno,   i, k, ch, code, sp, stack, n, top) {
  sp = 0
  for (i = 1; i < lineno; i++) {
    code = stripquoted(L[i]); n = length(code)
    for (k = 1; k <= n; k++) { ch = substr(code, k, 1); if (ch == "(") stack[++sp] = i; else if (ch == ")" && sp > 0) sp-- }
  }
  if (sp == 0) return 0
  top = L[stack[sp]]
  return (top ~ /(^|[^A-Za-z0-9_])(function|fn)[ \t]*[A-Za-z0-9_&]*[ \t]*\(/)
}
# does the attribute block that starts at `first` and ends at `last` belong to an anonymous class?
function anonymousClassAttribute(first, last,   n) {
  n = first - 1
  while (n >= 1 && L[n] ~ /^[ \t]*#\[/) n--
  if (n < 1 || L[n] !~ /(^|[^A-Za-z0-9_])new[ \t]*$/) return 0
  n = last + 1
  while (n <= N && L[n] ~ /^[ \t]*#\[/) n++
  return (n <= N && L[n] ~ /^[ \t]*class([ \t({]|$)/)
}

function flush(   joined, i, v, why) {
  if (nrem == 0 && nadd == 0) return
  verdict = "VIOLATION"; why = "no pattern matches"
  if (rule == "method_argument_space") {
    if (nrem == 1 && trim(rem[1]) == "" && nadd == 0 && after ~ /^[ \t]*#\[/ && before ~ /,[ \t]*$/ && inParameterList(startline)) { verdict = "suppressed"; why = "blank line before a parameter attribute" }
  } else if (rule == "class_definition") {
    if (nrem >= 2 && nadd == 1 && rem[1] ~ /^[ \t]*#\[/ && rem[nrem] ~ /\)\][ \t]*$/ && anonymousClassAttribute(startline, startline + nrem - 1)) {
      joined = ""; for (i = 1; i <= nrem; i++) joined = joined rem[i]
      if (normalize(joined) == normalize(add[1])) { verdict = "suppressed"; why = "multi-line anonymous-class attribute joined, tokens preserved" } }
  } else if (rule == "no_break_comment") {
    if (nrem == 0 && nadd == 1 && trim(add[1]) == "// no break" && before ~ /^[ \t]*\/\//) {
      if (!question(before) && (clear(before) || reviewed(trim(before), beforeno)) && beforeNextCase(beforeno)) { verdict = "suppressed"; why = "clear or reviewed comment before the next case" } }
    else if (nrem == 1 && nadd == 1 && trim(add[1]) == "// no break" && rem[1] ~ /^[ \t]*\/\// && !question(rem[1]) && clear(rem[1]) && beforeNextCase(startline)) { verdict = "suppressed"; why = "case-only difference of a clear comment" }
  }
  printf "%s\t%s\tblock at original line %d\t%s\t%s\n", rule, file, startline, verdict, why
  nrem = 0; nadd = 0
}

BEGIN {
  load()
  if (mode == "claims") {
    for (i = 1; i <= N; i++) {
      if (!iscomment(L[i]) || tolower(L[i]) !~ /(no break|fall(s|ing)?[- ]?through)/) continue
      if (!beforeNextCase(i)) { printf "claims\t%s\tfall-through claim at original line %d\tVIOLATION\tnot directly before another case (final case or misplaced)\n", file, i; continue }
      if (question(L[i])) { printf "claims\t%s\tfall-through claim at original line %d\tVIOLATION\tquestion wording is never clear\n", file, i; continue }
      if (clear(L[i]) || reviewed(trim(L[i]), i)) continue
      printf "claims\t%s\tfall-through claim at original line %d\tVIOLATION\twording is neither clear nor reviewed\n", file, i
    }
    for (k in used) { printf "record\t%s\tused\n", k > "/dev/stderr" }
    exit 0
  }
}
mode == "blocks" {
  if ($0 ~ /^@@/) { flush(); split($0, h, /[ ,+-]+/); lineno = h[2] - 1; before = ""; beforeno = 0; next }
  if ($0 ~ /^---|^\+\+\+/) next
  c = substr($0, 1, 1); text = substr($0, 2)
  if (c == " ") { if (nrem || nadd) { after = text; flush() } lineno++; before = text; beforeno = lineno; next }
  if (c == "-") { if (!nrem && !nadd) startline = lineno + 1; rem[++nrem] = text; lineno++; next }
  if (c == "+") { if (!nrem && !nadd) startline = lineno + 1; add[++nadd] = text; next }
}
END { if (mode == "blocks") { after = ""; flush() } }
