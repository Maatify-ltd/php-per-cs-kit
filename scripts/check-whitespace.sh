#!/usr/bin/env bash
set -euo pipefail

# Whitespace hygiene over the repository-owned content in the working tree: tracked files (staged and unstaged
# changes included) and untracked files that are not ignored. The pinned upstream copy under
# docs/php-engineering-standards is byte-identical upstream content and is excluded.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
cd "$root"
empty_tree=4b825dc642cb6eb9a060e54bf8d69288fbee4904
excluded=':!docs/php-engineering-standards'

failed=0
git diff --check "$empty_tree" -- . "$excluded" || failed=1
while IFS= read -r -d '' file; do
  report="$(git diff --check --no-index -- /dev/null "$file" || true)"
  if [[ -n "$report" ]]; then
    printf '%s\n' "$report" >&2
    failed=1
  fi
done < <(git ls-files --others --exclude-standard -z -- . "$excluded")
[[ "$failed" == 0 ]] && echo 'PASS: no whitespace errors in tracked or untracked repository content'
exit "$failed"
