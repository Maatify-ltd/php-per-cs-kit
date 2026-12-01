# Study classifier for differential-b.sh (research artifact; the production design is a PhpToken-based checker).
#   mode=blocks : read `diff -U1 original fixed` and print one verdict line per changed block. Every input line must be
#                 a recognized diff line; anything else (a "Binary files ... differ" notice, "\ No newline at end of
#                 file", truncated output) is an error (exit 3), never an accept.
#   mode=claims : judge every fall-through CLAIM comment of the original and its case-boundary context, independently of
#                 any tool diff. Three outcomes: ok (no line), VIOLATION (a proven breach of the policy) and UNRESOLVED (the
#                 context cannot be decided without a review: a non-success gate that is not a proven violation).
# Variables: rule, file (relative path), orig (original file path), review (record file or empty), usedfile (where
# consumed review records are appended, or empty).
#
# What it can place, and what it refuses. The original file is loaded once. Lines inside heredoc and nowdoc bodies and
# inside multi-line block comments are DATA: they are never counted for braces and never treated as comments. A case
# label counts only directly inside the body of a `switch` (brace depth of a switch body), so enum cases, match arms and
# nested blocks are not labels. A comment is a claim candidate only when it is a PHP line comment (// or #, not #[ ) or a
# one-line block comment that sits at the top level of a case body. A claim in a multi-line block comment is an
# unsupported form: it is reported as UNRESOLVED (the prototype does not decide it), never as a proven violation. Whatever the
# scanner cannot place is NOT suppressed (fail closed).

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
    # a claim record has four fields (file, owning case line, label, claim comment); a context record has five (the same plus
    # one neighbor comment) and resolves exactly that claim and neighbor at that occurrence
    while ((getline rl < review) > 0) { nf = split(rl, p, "\t"); if (p[1] != file) continue
      if (nf == 4) rec[p[2] SUBSEP p[3] SUBSEP p[4]] = 1; else if (nf == 5) prec[p[2] SUBSEP p[3] SUBSEP p[4] SUBSEP p[5]] = 1 }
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

# --- case-boundary regions and the claim contract ---------------------------------------------------------------------
# A region is the run of comment lines, blank lines included, between the last code line of a case body and the next
# significant line. Blank lines do not split it, so a contradiction cannot hide behind one.
function keyword(t) { return (tolower(t) ~ /(no break|fall(s|ing)?[- ]?through)/) }
# string literals of the case body, to recognize a comment that merely quotes one of them (a literal attribution)
function caseLiterals(from, to,   i, ln, m, lit) {
  delete lits
  for (i = from; i <= to; i++) {
    if (data[i] != 0 || linecomment(L[i])) continue
    ln = L[i]
    while (match(ln, /\047([^\047\\]|\\.)*\047|"([^"\\]|\\.)*"/)) {
      lit = substr(ln, RSTART + 1, RLENGTH - 2); gsub(/\\\047/, "\047", lit); gsub(/\\"/, "\"", lit); gsub(/\\\\/, "\\", lit)
      lits[lit] = 1; ln = substr(ln, RSTART + RLENGTH)
    }
  }
}
# quoted text of a comment is removed only when it equals one of the case's own string literals
function withoutAttributed(t,   out, q, rest, inner, tmp) {
  out = ""; rest = t
  while (match(rest, /“[^”]*”|"[^"]*"/)) {
    inner = substr(rest, RSTART + 1, RLENGTH - 2); if (substr(rest, RSTART, 3) == "“") inner = substr(rest, RSTART + 3, RLENGTH - 6)
    sub(/^[ \t]+/, "", inner); sub(/[ \t]+$/, "", inner)
    if (inner in lits) { out = out substr(rest, 1, RSTART - 1); rest = substr(rest, RSTART + RLENGTH) }
    else { out = out substr(rest, 1, RSTART + RLENGTH - 1); rest = substr(rest, RSTART + RLENGTH) }
  }
  out = out rest
  # a comment that is nothing but quoted text is the quotation itself, not an attribution of it: it is kept and judged
  tmp = out; gsub(/[ \t.,:;!?()-]/, "", tmp)
  if (tmp == "") return t
  return out
}
# a neighbor that names control flow of the cases (a small closed set, not a linguistic parser; "continue", "proceed" and "fall"
# are in it so that a question about whether the case continues is not read as an unrelated comment): such a comment is not
# judged here, the context is UNRESOLVED and needs a context record that names the claim and that neighbor
function flowword(t) {
  t = " " tolower(t) " "
  return (t ~ /[^a-z](break|stop|halt|exit|return|abort|skip|bypass)[^a-z]/ || t ~ /next case|following case|next label|will not|won.t|cannot|can.t|must not|do not|don.t|never|not (execute|enter|run|reach|continue|proceed)/ || t ~ /[^a-z](continue|proceed|fall|falls|fell)[^a-z]/)
}
# the subset of the control-flow words that OPPOSES a fall-through (a negation or an avoidance). A claim legitimately says "break",
# "next case" and "continue", so those are not in it. Used only on a RECORDED claim's own wording.
function opposingword(t) {
  t = " " tolower(t) " "
  return (t ~ /[^a-z](skip|skips|skipped|prevent|prevents|stop|halt|abort|bypass|exit|return)[^a-z]/ || t ~ /will not|won.t|cannot|can.t|must not|do not|don.t|never|not (execute|enter|run|reach|continue|proceed)|from running/)
}
# a claim inside a multi-line block comment is an unsupported form: the lines that precede `lineno` inside that comment
function unsupportedClaimNear(lineno,   j) { j = lineno; while (j >= 1 && data[j] == 2) { if (keyword(L[j])) return 1; j-- } return 0 }
function msg(id, verdict, text) { regN[id]++; regV[id, regN[id]] = verdict; regT[id, regN[id]] = text }
function evalRegion(id,   rs, re, nxt, boundary, j, k, kwn, rcn, c, claimlines, nc, neighbor, grp, gtext, gfirst, flagged, o, text, resolved, ownerLine) {
  rs = rstart[id]; re = rend[id]; nxt = re + 1; ownerLine = owner[rs]
  boundary = (nxt <= N && label[nxt] == 1 && depthAt[nxt] == depthAt[rs])
  kwn = 0; rcn = 0
  for (j = rs; j <= re; j++) if (regOf[j] == id) { kw[j] = keyword(commenttext(L[j])); rc[j] = recordFor(L[j], j) ? 1 : 0; kwn += kw[j]; rcn += (rc[j] && !kw[j]) }
  # claims: the keyword comments; a record-only comment is a claim only when no comment has a keyword, so an isolated record
  # can never turn a neighbor into a reviewed claim and waive it
  nc = 0
  for (j = rs; j <= re; j++) if (regOf[j] == id) { isc = (kwn > 0) ? kw[j] : rc[j]; if (isc) claimlines[++nc] = j }
  if (nc == 0) { regStatus[id] = "noclaim"; return }
  w = "owner label line " ownerLine
  for (k = 1; k <= nc; k++) {
    c = claimlines[k]; text = L[c]
    if (!boundary) msg(id, "VIOLATION", "claim at original line " c " is not directly before another case of the same switch (final case or misplaced); " w)
    else if (uncertain(text)) msg(id, "VIOLATION", "claim at original line " c ": uncertain, question or negated wording is never clear, even with a record; " w "; next case label line " nxt)
    else if (clear(text)) { }
    else if (rc[c]) {
      # a record attests the wording of the claim; it does not attest that the wording is consistent. When the recorded wording
      # itself names case control flow, a context record whose neighbor field is the claim's own text must say so explicitly.
      if (opposingword(withoutAttributed(commenttext(text))) && !((ownerLine SUBSEP trim(L[ownerLine]) SUBSEP commenttext(text) SUBSEP commenttext(text)) in prec))
        msg(id, "UNRESOLVED", "the recorded claim at original line " c " contains a word of opposition to the next case (skip, prevent, stop, return, not execute...) in its own wording; a record attests the wording, not its consistency, and needs a context record whose neighbor is the claim itself; " w)
      else if (usedfile != "") printf "%s\t%d\t%s\t%s\n", file, ownerLine, trim(L[ownerLine]), commenttext(text) >> usedfile
    }
    else msg(id, "VIOLATION", "claim at original line " c ": wording is neither clear nor reviewed; " w "; next case label line " nxt)
  }
  # neighbors: every other comment of the region, blank lines or not. Adjacent non-claim lines are also read as one wrapped statement.
  caseLiterals(ownerLine + 1, rs - 1)
  gtext = ""; gfirst = 0
  for (j = rs; j <= re + 1; j++) {
    isn = (j <= re && regOf[j] == id && !((kwn > 0) ? kw[j] : rc[j]))
    if (isn) { t = withoutAttributed(commenttext(L[j])); nbr[j] = t; if (gfirst == 0) gfirst = j; gtext = gtext " " t; continue }
    if (gfirst != 0) { grp[gfirst] = gtext; ng[gfirst] = j - 1; gtext = ""; gfirst = 0 }
  }
  for (j = rs; j <= re; j++) {
    if (!(j in grp)) continue
    flagged = 0
    for (k = j; k <= ng[j]; k++) if (flowword(nbr[k])) flagged = 1
    if (!flagged && flowword(grp[j])) flagged = 1
    if (!flagged) continue
    text = commenttext(L[j]); resolved = 1
    for (k = 1; k <= nc; k++) if (!((ownerLine SUBSEP trim(L[ownerLine]) SUBSEP commenttext(L[claimlines[k]]) SUBSEP text) in prec)) resolved = 0
    if (resolved) { if (usedfile != "") for (k = 1; k <= nc; k++) printf "%s\t%d\t%s\t%s\t%s\n", file, ownerLine, trim(L[ownerLine]), commenttext(L[claimlines[k]]), text >> usedfile }
    else msg(id, "UNRESOLVED", "the comment at original line " j " next to the claim names case control flow; it is not judged here and needs a context record naming the claim and this comment; " w)
  }
  delete grp; delete ng; delete nbr
  regStatus[id] = "ok"
  for (k = 1; k <= regN[id]; k++) { if (regV[id, k] == "VIOLATION") { regStatus[id] = "violation"; break } else regStatus[id] = "unresolved" }
}
function buildRegions(   i, rs, re, j, id) {
  nreg = 0
  for (i = 1; i <= N; i++) {
    if (data[i] != 0 || owner[i] == 0 || !linecomment(L[i]) || (i in regOf)) continue
    rs = i; while (rs > 1 && (L[rs - 1] ~ /^[ \t]*$/ || (data[rs - 1] == 0 && linecomment(L[rs - 1])))) rs--
    re = i; while (re < N && (L[re + 1] ~ /^[ \t]*$/ || (data[re + 1] == 0 && linecomment(L[re + 1])))) re++
    id = ++nreg; rstart[id] = rs; rend[id] = re
    for (j = rs; j <= re; j++) if (data[j] == 0 && linecomment(L[j])) regOf[j] = id
  }
  for (id = 1; id <= nreg; id++) evalRegion(id)
}

function flush(   i, why) {
  if (nrem == 0 && nadd == 0) return
  verdict = "VIOLATION"; why = "no pattern matches"
  if (rule == "method_argument_space") {
    # a whitespace-only edit (one blank line); no token changes
    if (nrem == 1 && trim(rem[1]) == "" && nadd == 0 && after ~ /^[ \t]*#\[/ && before ~ /,[ \t]*$/ && inParameterList(startline)) { verdict = "suppressed"; why = "blank line before a parameter attribute in a parameter list" }
  } else if (rule == "class_definition") {
    # a line-break and indentation edit of an anonymous-class attribute, exact by construction (see expectedJoin)
    if (nrem >= 2 && nadd == 1 && rem[1] ~ /^[ \t]*#\[/ && rem[nrem] ~ /\)\][ \t]*$/ && anonymousClassAttribute(startline, startline + nrem - 1) && add[1] == expectedJoin()) { verdict = "suppressed"; why = "anonymous-class attribute joined as the expected join of line breaks and indentation (token preservation is NOT proven: see known-limitations.sh)" }
  } else if (rule == "no_break_comment") {
    # a comment-only edit: it adds or rewrites one comment line; it is NOT a token-preserving edit and is specified separately.
    # It is suppressed only when the whole case-boundary region satisfies the claim contract; an unresolved region is
    # reported as UNRESOLVED, never as a proven violation.
    at = 0
    if (nrem == 0 && nadd == 1 && trim(add[1]) == "// no break" && beforeno > 0 && data[beforeno] == 0 && linecomment(before)) at = beforeno
    else if (nrem == 1 && nadd == 1 && trim(add[1]) == "// no break" && rem[1] ~ /^[ \t]*\/\// && startline > 0 && data[startline] == 0) at = startline
    # the fixer also rewrites a comment that starts with a differently cased "no break" and keeps the rest of the text: a case-only edit
    else if (nrem == 1 && nadd == 1 && rem[1] ~ /^[ \t]*\/\// && tolower(trim(rem[1])) == tolower(trim(add[1])) && startline > 0 && data[startline] == 0) at = startline
    if (at == 0 && nrem == 0 && nadd == 1 && trim(add[1]) == "// no break" && beforeno > 0 && data[beforeno] == 2 && unsupportedClaimNear(beforeno)) { verdict = "UNRESOLVED"; why = "the fall-through claim sits in a multi-line block comment, an unsupported form the prototype does not decide" }
    if (at > 0 && (at in regOf)) {
      st = regStatus[regOf[at]]
      if (st == "ok") { verdict = "suppressed"; why = "the case-boundary region satisfies the claim contract" }
      else if (st == "unresolved") { verdict = "UNRESOLVED"; why = "the case-boundary region needs a context review" }
      else why = "the case-boundary region has no acceptable claim"
    }
  }
  printf "%s\t%s\tblock at original line %d\t%s\t%s\n", rule, file, startline, verdict, why
  nrem = 0; nadd = 0
}

BEGIN {
  load()
  buildRegions()
  if (mode == "claims") {
    for (i = 1; i <= N; i++) {
      if (data[i] == 2 && owner[i] != 0 && keyword(L[i])) printf "claims\t%s\tclaim at original line %d\tUNRESOLVED\tunsupported form: a fall-through claim inside a multi-line block comment; the prototype does not decide it\n", file, i
    }
    for (id = 1; id <= nreg; id++) for (k = 1; k <= regN[id]; k++) printf "claims\t%s\tcase-boundary region at original lines %d-%d\t%s\t%s\n", file, rstart[id], rend[id], regV[id, k], regT[id, k]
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
