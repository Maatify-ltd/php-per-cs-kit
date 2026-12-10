#!/usr/bin/env bash
set -euo pipefail

# The digest that identifies the exact content a qualification run tested (finding F11-05): sha256 over the relative path and the
# sha256 of every file that Git lists (tracked, plus untracked but not ignored), in bytewise path order, WITHOUT the recorded run files
# of unit P5-01 (docs/evidence/phase-5/p5-01/run-*.txt), so that the digest binds the code and not the evidence the run produces.
# A reviewer recomputes it on any checkout of the candidate:   bash scripts/candidate-digest.sh [<repository root>]
root="$(cd -- "${1:-$(dirname -- "${BASH_SOURCE[0]}")/..}" && pwd -P)"
cd "$root"
git ls-files -z --cached --others --exclude-standard | LC_ALL=C sort -z | while IFS= read -r -d '' path; do
  case "$path" in docs/evidence/phase-5/p5-01/run-*.txt) continue ;; esac
  [[ -f "$path" ]] || continue
  printf '%s  %s\n' "$(shasum -a 256 -- "$path" | cut -d' ' -f1)" "$path"
done | shasum -a 256 | cut -d' ' -f1
