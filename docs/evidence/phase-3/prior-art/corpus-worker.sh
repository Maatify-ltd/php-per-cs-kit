#!/usr/bin/env bash
set -euo pipefail

# One php-slug fall-through comment case through the kit's strategy B. Prints one TSV row:
# index, donor-expected verdict, kit verdict (accept, reject = a proven violation, unresolved = needs a review), whether the
# donor case carries an approval label (record_label_present: the label is only the donor's approval field, not a consumed
# record), the comment's first line.
#   corpus-worker.sh <comment-cases.json> <index>      (needs PHP_CS_FIXER)
json="$1" idx="$2"
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"; p3="$(cd "$here/.." && pwd -P)"
tmp="$(mktemp -d "${TMPDIR:-/tmp}/p3-corpus.XXXXXXXX")"; trap 'rm -rf -- "$tmp"' EXIT
mkdir -p "$tmp/src"
comment="$(jq -r --argjson i "$idx" '.[$i][0]' "$json")"; label="$(jq -r --argjson i "$idx" '.[$i][1] // ""' "$json")"
line="$(jq -r --argjson i "$idx" '.[$i][2]' "$json")"; expected="$(jq -r --argjson i "$idx" 'if .[$i][3] then "accept" else "reject" end' "$json")"
statement="$(jq -r --argjson i "$idx" '.[$i][4] // "echo '"'"'one'"'"';"' "$json")"
# the donor's template, made otherwise conformant (declare and blank lines), so only the comment policy decides
{ printf '<?php\n\ndeclare(strict_types=1);\n\nswitch ($value) {\n    case 1:\n        %s\n        // %s\n    case 2:\n        break;\n}\n' "$statement" "$comment"; } > "$tmp/src/c.php"
: > "$tmp/review.tsv"
if [[ -n "$label" ]]; then
  # the donor's approval line counts from its own template (case on line 3); the conformant template (declare and two blank lines added) puts it on line 6
  printf 'c.php\t%s\t%s\t%s\n' "$((line + 3))" "$label" "$(printf '%s' "$comment" | head -n 1)" > "$tmp/review.tsv"
fi
st=0; PHP_CS_FIXER="${PHP_CS_FIXER:?}" "$p3/differential-b.sh" "$tmp" "$tmp/review.tsv" >/dev/null 2>&1 || st=$?
case "$st" in 0) kit=accept ;; 8) kit=reject ;; 3) kit=unresolved ;; *) kit=ERROR ;; esac
printf '%s\t%s\t%s\t%s\t%s\n' "$idx" "$expected" "$kit" "${label:--}" "$(printf '%s' "$comment" | head -n 1 | tr '\t' ' ' | cut -c1-70)"
