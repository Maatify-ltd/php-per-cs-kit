#!/usr/bin/env bash
set -euo pipefail

# Lane checks for the repository root, run inside the disposable workspace against the dependencies that this lane
# resolved (lowest or highest), never against the checkout's own vendor/ (there is none):
#   1. PHPStan level max over src/ and tests/ with phpstan.neon (zero errors, no baseline, no ignoreErrors).
#   2. The complete unit suite. This is the qualification environment, so a skipped test (missing prerequisite) fails
#      the run instead of passing silently.
# Arguments: <workspace> <repository root> <lane>
workspace="${1:?workspace}" root="${2:?repository root}" lane="${3:?lane}"
cd "$workspace"
for path in src tests phpstan.neon; do
  [[ -e "$root/$path" ]] || { echo "FAIL: missing repository path $path" >&2; exit 1; }
  cp -R "$root/$path" "$workspace/$path"
done
[[ -x vendor/bin/phpstan || -f vendor/bin/phpstan ]] || { echo 'FAIL: phpstan is not installed in the resolved lane' >&2; exit 1; }
printf 'PHPStan %s (%s lane)\n' "$(php vendor/bin/phpstan --version --no-ansi | head -n1)" "$lane"
php vendor/bin/phpstan analyse --configuration=phpstan.neon --no-progress --no-interaction --no-ansi
echo 'PASS: PHPStan level max, zero errors'
PER_CS_KIT_REQUIRE_NO_SKIPS=1 php tests/run.php | tail -n 3
echo 'PASS: unit tests (no skips allowed)'
