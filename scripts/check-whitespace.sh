#!/usr/bin/env bash
set -euo pipefail

# Whitespace hygiene over the repository-owned content, checked in every place a defect can hide:
#   1. the committed tree (HEAD against the empty tree),
#   2. the index against HEAD (a staged defect that the working file no longer shows),
#   3. the working tree against the index,
#   4. untracked files that are not ignored.
# The pinned upstream copy under docs/php-engineering-standards is byte-identical upstream content and is excluded.
# `git diff --check` exits 0 when clean and 2 when it reports whitespace errors. For untracked files (`--no-index`
# against /dev/null) Git also exits 1 to say the files differ, which is not a defect. Any other status is an
# operational failure of Git and fails the check instead of being read as "clean".
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
cd "$root"
empty_tree=4b825dc642cb6eb9a060e54bf8d69288fbee4904
excluded=':!docs/php-engineering-standards'
failed=0

check() { # check <label> <git diff arguments...>
  local label="$1" status=0 report allowed=0
  shift
  [[ " $* " == *' --no-index '* ]] && allowed=1
  report="$(git diff --check "$@" 2>&1)" || status=$?
  case "$status" in
    0) ;;
    1) ((allowed)) || { printf 'ERROR (%s): unexpected git status 1\n%s\n' "$label" "$report" >&2; exit 1; } ;;
    2) printf 'FAIL (%s):\n%s\n' "$label" "$report" >&2; failed=1 ;;
    *) printf 'ERROR (%s): git exited with status %s\n%s\n' "$label" "$status" "$report" >&2; exit 1 ;;
  esac
}

if git rev-parse --verify --quiet HEAD >/dev/null; then
  check 'committed tree' "$empty_tree" HEAD -- . "$excluded"
  check 'index against HEAD' --cached HEAD -- . "$excluded"
else
  check 'index (no commit yet)' --cached "$empty_tree" -- . "$excluded"
fi
check 'working tree against index' -- . "$excluded"

untracked="$(git ls-files --others --exclude-standard -z -- . "$excluded" | tr '\0' '\n' | wc -l | tr -d ' ')"
while IFS= read -r -d '' file; do
  check "untracked $file" --no-index -- /dev/null "$file"
done < <(git ls-files --others --exclude-standard -z -- . "$excluded")

if [[ "$failed" == 0 ]]; then
  printf 'PASS: no whitespace errors in the committed tree, index, working tree, or %s untracked file(s)\n' "$untracked"
fi
exit "$failed"
