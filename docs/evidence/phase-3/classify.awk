# Study classifier for differential-b.sh (research artifact; the production design is a PhpToken-based checker).
#   mode=blocks : read `diff -U1 original fixed` and print one verdict line per changed block. Every input line must be
#                 a recognized diff line; anything else (a "Binary files ... differ" notice, "\ No newline at end of
#                 file", truncated output) is an error (exit 3), never an accept.
#   mode=claims : print a VIOLATION line for every fall-through CLAIM comment of the original that breaks the wording
#                 and position policy, independently of any tool diff.
# Variables: rule, file (relative path), orig (original file path), review (record file or empty), usedfile (where
# consumed review records are appended, or empty).
#
# What it can place, and what it refuses. The original file is loaded once. Lines inside heredoc and nowdoc bodies and
# inside multi-line block comments are DATA: they are never counted for braces and never treated as comments. A case
# label counts only directly inside the body of a `switch` (brace depth of a switch body), so enum cases, match arms and
# nested blocks are not labels. A comment is a claim candidate only when it is a PHP line comment (// or #, not #[ ) or a
# one-line block comment that sits at the top level of a case body. A claim in a multi-line block comment is an
# unsupported form and is a violation. Whatever the scanner cannot place is NOT suppressed (fail closed).

function trim(s) { gsub(/^[ \t]+|[ \t]+$/, "", s); return s }
function stripcode(s) { gsub(/'[^']*'/, "", s); gsub(/"[^"]*"/, "", s); sub(/\/\/.*$/, "", s); sub(/#([^\[].*)?$/, "", s); return s }
function islabel(s) { return (s ~ /^[ \t]*case .*:[ \t]*$/ || s ~ /^[ \t]*default[ \t]*:[ \t]*$/) }
function linecomment(s) { return (s ~ /^[ \t]*\/\// || s ~ /^[ \t]*#([^\[]|$)/ || s ~ /^[ \t]*\/\*.*\*\/[ \t]*$/) }
function commenttext(s) { s = trim(s); sub(/^(\/\/|#)[ \t]*/, "", s); sub(/^\/\*+[ \t]*/, "", s); sub(/[ \t]*\*+\/$/, "", s); return trim(s) }

# uncertainty is never made clear, by wording or by a record: a question mark outside quoted text (ASCII, Arabic or
# full-width), a leading quote, or a word of the closed marker list (uncertainty and negation). Not an NLP project.
function uncertain(c,   t) { t = commenttext(c)
  if (t ~ /^("|\047|“)/) return 1
  gsub(/“[^”]*”/, "", t); gsub(/"[^"]*"/, "", t); gsub(/\047[^\047]*\047/, "", t)
  if (t ~ /\?/ || t ~ /؟/ || t ~ /？/ || t ~ /ربما|لعل|غير متأكد/) return 1
  t = " " tolower(t) " "
  return (t ~ /[^a-z](maybe|perhaps|possibly|probably|might|could|unsure|unclear|not sure|todo|fixme|do not|don.t|never|shouldn.t|should not|unintentional)[^a-z]/) }
function clear(c,   t) { t = tolower(commenttext(c)); sub(/[.!]+$/, "", t)
  return (t ~ /^(deliberate |intentional |intentionally )?(fall[- ]?through|falls through|falling through)( intentionally| on purpose)?$/ || t == "no break") }

function load(   line, i, d, k, code, ch, n, ind, id, opener, pend, inb) {
  N = 0
  while ((getline line < orig) > 0) L[++N] = line
  close(orig)
  d = 0; ind = ""; pend = 0; inb = 0
  for (i = 1; i <= N; i++) {
    depthAt[i] = d; data[i] = 0
    if (ind != "") {                              # inside a heredoc or nowdoc body
      if (L[i] ~ ("^[ \t]*" ind "([^A-Za-z0-9_]|$)")) ind = ""; else data[i] = 1
      owner[i] = 0; continue
    }
    if (inb) { data[i] = 2; if (L[i] ~ /\*\//) inb = 0; owner[i] = (d in cur && (d in sw)) ? cur[d] : 0; continue }
    if (match(L[i], /<<<[ \t]*['"]?[A-Za-z_][A-Za-z0-9_]*/)) {
      opener = substr(L[i], RSTART + 3, RLENGTH - 3); gsub(/[ \t'"]/, "", opener); ind = opener
    }
    if (L[i] ~ /\/\*/ && L[i] !~ /\/\*.*\*\//) { inb = 1; data[i] = 2 }
    code = stripcode(L[i])
    if (code ~ /(^|[^A-Za-z0-9_$])switch[ \t]*\(/) pend = 1
    if ((d in sw) && islabel(L[i]) && data[i] == 0) { label[i] = 1; cur[d] = i }
    owner[i] = ((d in sw) && (d in cur)) ? cur[d] : 0
    n = length(code)
    for (k = 1; k <= n; k++) {
      ch = substr(code, k, 1)
      if (ch == "{") { d++; if (pend) { sw[d] = 1; pend = 0 } }
      else if (ch == "}") { delete sw[d]; delete cur[d]; d-- }
    }
  }
  if (review != "") {
    while ((getline rl < review) > 0) { split(rl, p, "\t"); if (p[1] == file) rec[p[2] SUBSEP p[3] SUBSEP p[4]] = 1 }
    close(review)
  }
}
function recordFor(c, lineno,   o) {
  if (review == "" || owner[lineno] == 0) return 0
  o = owner[lineno]
  return ((o SUBSEP trim(L[o]) SUBSEP commenttext(c)) in rec)
}
function reviewed(c, lineno,   o) {
  if (!recordFor(c, lineno)) return 0
  o = owner[lineno]
  if (usedfile != "") printf "%s\t%d\t%s\t%s\n", file, o, trim(L[o]), commenttext(c) >> usedfile
  return 1
}
function nextSignificant(lineno,   n) {
  for (n = lineno + 1; n <= N; n++) { if (L[n] ~ /^[ \t]*$/ || (data[n] == 0 && linecomment(L[n])) || data[n] == 2) continue; return n }
  return 0
}
# the next significant line is a real case label of the SAME switch (same body depth) and the comment is not on a final case
function beforeNextCase(lineno,   n) { n = nextSignificant(lineno); return (n > 0 && label[n] == 1 && depthAt[n] == depthAt[lineno]) }

function inParameterList(lineno,   i, k, ch, code, sp, stack, n, top) {
  sp = 0
  for (i = 1; i < lineno; i++) {
    if (data[i]) continue
    code = stripcode(L[i]); n = length(code)
    for (k = 1; k <= n; k++) { ch = substr(code, k, 1); if (ch == "(") stack[++sp] = i; else if (ch == ")" && sp > 0) sp-- }
  }
  if (sp == 0) return 0
  top = L[stack[sp]]
  return (top ~ /(^|[^A-Za-z0-9_])(function|fn)[ \t]*[A-Za-z0-9_&]*[ \t]*\(/)
}
function anonymousClassAttribute(first, last,   n) {
  n = first - 1
  while (n >= 1 && L[n] ~ /^[ \t]*#\[/) n--
  if (n < 1 || L[n] !~ /(^|[^A-Za-z0-9_])new[ \t]*$/) return 0
  n = last + 1
  while (n <= N && L[n] ~ /^[ \t]*#\[/) n++
  return (n <= N && L[n] ~ /^[ \t]*class([ \t({]|$)/)
}
# The text that joining the removed lines produces, BY CONSTRUCTION: only the line break and the next line's leading
# indentation change (to nothing after an opening ( or [, to one space otherwise). Every byte inside a line, strings,
# comments, numbers and operator spacing included, is kept exactly, so a changed token (1 . 2 -> 1.2) cannot match.
function expectedJoin(   s, i, sep) {
  s = rem[1]
  for (i = 2; i <= nrem; i++) { sep = (rem[i - 1] ~ /[(\[][ \t]*$/) ? "" : " "; s = s sep trim(rem[i]) }
  return s
}

function flush(   i, why) {
  if (nrem == 0 && nadd == 0) return
  verdict = "VIOLATION"; why = "no pattern matches"
  if (rule == "method_argument_space") {
    # a whitespace-only edit (one blank line); no token changes
    if (nrem == 1 && trim(rem[1]) == "" && nadd == 0 && after ~ /^[ \t]*#\[/ && before ~ /,[ \t]*$/ && inParameterList(startline)) { verdict = "suppressed"; why = "blank line before a parameter attribute in a parameter list" }
  } else if (rule == "class_definition") {
    # a line-break and indentation edit of an anonymous-class attribute, exact by construction (see expectedJoin)
    if (nrem >= 2 && nadd == 1 && rem[1] ~ /^[ \t]*#\[/ && rem[nrem] ~ /\)\][ \t]*$/ && anonymousClassAttribute(startline, startline + nrem - 1) && add[1] == expectedJoin()) { verdict = "suppressed"; why = "anonymous-class attribute joined; only line breaks and indentation changed" }
  } else if (rule == "no_break_comment") {
    # a comment-only edit: it adds or rewrites one comment line; it is NOT a token-preserving edit and is specified separately
    if (nrem == 0 && nadd == 1 && trim(add[1]) == "// no break" && beforeno > 0 && data[beforeno] == 0 && linecomment(before) && owner[beforeno] > 0) {
      if (!uncertain(before) && (clear(before) || reviewed(before, beforeno)) && beforeNextCase(beforeno)) { verdict = "suppressed"; why = "clear or reviewed claim comment before the next case of the same switch" } }
    else if (nrem == 1 && nadd == 1 && trim(add[1]) == "// no break" && rem[1] ~ /^[ \t]*\/\// && startline > 0 && data[startline] == 0 && owner[startline] > 0 && !uncertain(rem[1]) && clear(rem[1]) && beforeNextCase(startline)) { verdict = "suppressed"; why = "case-only difference of a clear claim comment" }
  }
  printf "%s\t%s\tblock at original line %d\t%s\t%s\n", rule, file, startline, verdict, why
  nrem = 0; nadd = 0
}

BEGIN {
  load()
  if (mode == "claims") {
    for (i = 1; i <= N; i++) {
      if (data[i] == 1 || owner[i] == 0) continue
      if (data[i] == 2) {
        if (tolower(L[i]) ~ /(no break|fall(s|ing)?[- ]?through)/) printf "claims\t%s\tclaim at original line %d\tVIOLATION\tunsupported form: a fall-through claim inside a multi-line block comment\n", file, i
        continue
      }
      if (!linecomment(L[i])) continue
      t = commenttext(L[i])
      if (!(tolower(t) ~ /(no break|fall(s|ing)?[- ]?through)/) && !recordFor(L[i], i)) continue
      # the claim's adjacent comment group: consecutive comment lines with no blank line between them. The contract: the
      # claim is the ONLY comment of its group, unless every additional comment is covered by its own record and is not
      # uncertain. Contradictory or unrelated neighbors are never judged by wording beyond the closed uncertainty list.
      gs = i; while (gs > 1 && data[gs - 1] == 0 && linecomment(L[gs - 1])) gs--
      ge = i; while (ge < N && data[ge + 1] == 0 && linecomment(L[ge + 1])) ge++
      if (ge > gs) {
        if (gdone[gs]) continue
        gdone[gs] = 1; gbad = 0; kwn = 0; rcn = 0
        for (j = gs; j <= ge; j++) {
          kw[j] = (tolower(commenttext(L[j])) ~ /(no break|fall(s|ing)?[- ]?through)/) ? 1 : 0
          rc[j] = recordFor(L[j], j) ? 1 : 0
          kwn += kw[j]; rcn += (rc[j] && !kw[j])
        }
        # the claim is the keyword comment; a record-only comment is the claim only when no comment has a keyword
        nclaims = (kwn > 0) ? kwn : rcn
        for (j = gs; j <= ge; j++) {
          isclaim = (kwn > 0) ? kw[j] : rc[j]
          if (isclaim) gline = j
          if (uncertain(L[j])) { printf "claims\t%s\tclaim group at original lines %d-%d\tVIOLATION\tuncertain, question or negated wording in the group (line %d) is never clear; owner label line %d\n", file, gs, ge, j, owner[i]; gbad = 1 }
          else if (!isclaim && !rc[j]) { printf "claims\t%s\tclaim group at original lines %d-%d\tVIOLATION\tadditional comment at line %d is not recorded (a claim must be the only comment of its group); owner label line %d\n", file, gs, ge, j, owner[i]; gbad = 1 }
        }
        if (nclaims > 1) { printf "claims\t%s\tclaim group at original lines %d-%d\tVIOLATION\tmore than one claim in the group; owner label line %d\n", file, gs, ge, owner[i]; gbad = 1 }
        if (gbad) continue
        i = gline
      }
      w = "owner label line " owner[i]
      if (!beforeNextCase(i)) { printf "claims\t%s\tclaim at original line %d\tVIOLATION\tnot directly before another case of the same switch (final case or misplaced); %s\n", file, i, w; continue }
      w = w "; next case label line " nextSignificant(i)
      if (uncertain(L[i])) { printf "claims\t%s\tclaim at original line %d\tVIOLATION\tuncertain, question or negated wording is never clear, even with a record; %s\n", file, i, w; continue }
      if (clear(L[i]) || reviewed(L[i], i)) continue
      printf "claims\t%s\tclaim at original line %d\tVIOLATION\twording is neither clear nor reviewed; %s\n", file, i, w
    }
    exit 0
  }
}
mode == "blocks" {
  if ($0 ~ /^@@ /) { flush(); split($0, h, /[ ,+-]+/); lineno = h[2] - 1; before = ""; beforeno = 0; next }
  if ($0 ~ /^--- / || $0 ~ /^\+\+\+ /) next
  c = substr($0, 1, 1); text = substr($0, 2)
  if (c == " ") { if (nrem || nadd) { after = text; flush() } lineno++; before = text; beforeno = lineno; next }
  if (c == "-") { if (!nrem && !nadd) startline = lineno + 1; rem[++nrem] = text; lineno++; next }
  if (c == "+") { if (!nrem && !nadd) startline = lineno + 1; add[++nadd] = text; next }
  printf "unrecognized diff line: %s\n", $0 > "/dev/stderr"; bad = 1
}
END { if (mode == "blocks") { after = ""; flush(); if (bad) exit 3 } }
