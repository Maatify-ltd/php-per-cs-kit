#!/usr/bin/env bash
set -euo pipefail

# Phase 3 evidence: how often does each of the three overridden rules fire on real code? The tool runs in `check` mode
# (read-only) over the `src` directories of read-only consumer directories, one rule at a time with its preset
# configuration, so the counts show the real-world surface of each rule (obligations that disabling it would displace)
# and the fall-through insertions that need classification. Neutral IDs C01.. in the order given.
#
#   corpus-prevalence.sh <consumer-dir>...        (needs PHP_CS_FIXER)
fixer="${PHP_CS_FIXER:?set PHP_CS_FIXER}"
rules=(
  'no_break_comment|{"no_break_comment":true}'
  'class_definition|{"class_definition":{"inline_constructor_arguments":false,"space_before_parenthesis":true}}'
  'method_argument_space|{"method_argument_space":{"after_heredoc":false}}'
)
printf 'rule\tfiles_scanned\tfiles_flagged\tchanged_blocks\n'
for entry in "${rules[@]}"; do
  rule="${entry%%|*}" json="${entry#*|}"; scanned=0; flagged=0; blocks=0
  for dir in "$@"; do
    [[ -d "$dir/src" ]] || continue
    n="$(find "$dir/src" -name '*.php' | wc -l | tr -d ' ')"; scanned=$((scanned + n))
    st=0; out="$(cd "$dir" && php "$fixer" check --rules="$json" --using-cache=no --no-ansi --show-progress=none --diff --format=txt src 2>&1)" || st=$?
    # exit 0 (clean) and exit 8 (violations) are the only results; anything else is an error and stops the count
    if [[ "$st" != 0 && "$st" != 8 ]]; then echo "tool status $st on $rule in $(basename "$dir"): $(head -c 300 <<<"$out")" >&2; exit 1; fi
    f="$(grep -cE '^ *[0-9]+\) ' <<<"$out" || true)"; b="$(grep -cE '^@@ ' <<<"$out" || true)"
    flagged=$((flagged + f)); blocks=$((blocks + b))
  done
  printf '%s\t%s\t%s\t%s\n' "$rule" "$scanned" "$flagged" "$blocks"
done
