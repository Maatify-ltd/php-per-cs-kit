#!/usr/bin/env bash
set -euo pipefail

# Phase 3 prior-art evidence: reads the donor checkers at their EXACT source commits into a scratch directory. Blobs are
# verified ONLY for the six files that carry an expected blob below (the checkers and the php-slug and php-persistence
# tests named by the Lead); every other file is read at the exact commit without an independent blob expectation, and the
# php-rate-limiter fixture list is checked only by its expected count (33 fixtures and 1 test file). The donors are only
# read: nothing is written to a donor repository, nothing is copied into this repository, and the kit does not depend on any
# donor. Local clones are used where the commit exists; a commit missing locally is read through the GitHub API (the
# organization is php-rate-limiter under Maatify and the others under Maatify-ltd); a failure of that path is an error.
#
#   fetch-donors.sh <destination directory> [parent directory of the local clones]
dest="$1" clones="${2:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../../../../.." && pwd -P)}"
mkdir -p "$dest"
get() { # get <repo> <sha> <path> <expected blob or '-'>
  local repo="$1" sha="$2" path="$3" blob="$4" file="$dest/$1/$3"
  mkdir -p "$(dirname "$file")"
  if git -C "$clones/$repo" cat-file -e "$sha" 2>/dev/null; then git -C "$clones/$repo" show "$sha:$path" > "$file"
  else
    # organizations as the donors' sources are published: php-rate-limiter under Maatify, the others under Maatify-ltd
    local slug="Maatify-ltd/$repo"; [[ "$repo" == php-rate-limiter ]] && slug="Maatify/$repo"
    gh api "repos/$slug/contents/$path?ref=$sha" --jq .content | base64 -D > "$file" 2>/dev/null || gh api "repos/$slug/contents/$path?ref=$sha" --jq .content | base64 -d > "$file"
  fi
  if [[ "$blob" != - ]]; then [[ "$(git hash-object "$file")" == "$blob" ]] || { echo "BLOB MISMATCH $repo/$path" >&2; exit 1; }; fi
  echo "ok $repo@${sha:0:10} $path $(git hash-object "$file" | cut -c1-12)"
}
SL=474fc1d2f5f9b903f6c184dae1bc04faa527601a
get php-slug "$SL" tools/ci/verify-per-cs31.php d3569fc46a0324dd99f3445d8204e74b51ab59a3
get php-slug "$SL" tools/ci/test-per-cs31.php 59c0f5fd911b17e43414f336f835bb5a891bfb9f
get php-slug "$SL" tools/ci/per-cs31-fallthrough-approved.json -
get php-slug "$SL" .php-cs-fixer.php -
PE=670df1f651ac216070d1e18b2b62facac8d915a4
get php-persistence "$PE" scripts/check-per-cs-3-1.php d66548447b1ad438686fecf2ccda0263dffbe20d
get php-persistence "$PE" tests/Regression/PerCodingStyleDeltaCheckTest.php 4470a77b8f26a2e76bbc9aa2daf2a1c4e8bd4b25
get php-persistence "$PE" .php-cs-fixer.php -
RT=79b686def2ef284ddbdbcd2239010ae608639ffc
get php-return-target "$RT" scripts/ci/check-per-cs-31-delta.php bfb44af543ab7ee4f325772718ae910f317dc338
get php-return-target "$RT" .php-cs-fixer.dist.php -
RL=98e9bb3990cc442e85224a9c0114e7a86d8653fb
get php-rate-limiter "$RL" scripts/ci/check-per-cs-31-delta.php 351f655ebbd20502d7d2d32bcfae3eb678464afd
get php-rate-limiter "$RL" docs/decisions/DEC-002_PER_CODING_STYLE_VERIFICATION_CORRECTION.md -
get php-rate-limiter "$RL" .php-cs-fixer.dist.php -
# php-rate-limiter also carries the delta checker's own fixtures (valid and invalid, stored as .php.txt) and its PHPUnit test
gh api "repos/Maatify/php-rate-limiter/git/trees/$RL?recursive=1" --jq '.tree[].path' > "$dest/.rl-tree" || { echo "cannot list the php-rate-limiter tree" >&2; exit 1; }
grep -E '^tests/(Fixtures/PerCs31Delta/.+\.php\.txt|Unit/Tooling/PerCs31DeltaVerifierTest\.php)$' "$dest/.rl-tree" > "$dest/.rl-files" || { echo "no php-rate-limiter fixture found" >&2; exit 1; }
[[ "$(wc -l < "$dest/.rl-files" | tr -d ' ')" == 34 ]] || { echo "expected 33 fixtures and 1 test file for php-rate-limiter" >&2; exit 1; }
while IFS= read -r path; do get php-rate-limiter "$RL" "$path" -; done < "$dest/.rl-files"
EL=a257b4c9ddc5e35d685eafb5a03b25fe75c26638
get php-eligibility "$EL" tools/php-style-supplement.php -
get php-eligibility "$EL" tests/Unit/PhpStyleSupplementTest.php -
get php-eligibility "$EL" tests/Unit/PhpStyleSyntaxBoundaryTest.php -
get php-eligibility "$EL" .php-cs-fixer.dist.php -
