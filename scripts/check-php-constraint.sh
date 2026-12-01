#!/usr/bin/env bash
set -euo pipefail

# Prove the declared `require.php` constraint with Composer's own solver, as the pinned Composer Package
# Standard (§15.1.1) and CI Workflow Standard (§7.1) require. Each case simulates one PHP version through
# `config.platform.php` in an isolated root that contains only the PHP requirement. No vulnerable interpreter
# is executed and no network is used. The expected results follow the security patch floors in the pinned
# Composer Package Standard §15.1.1 (8.4.28 and 8.5.13) and the forward eligibility of §15.1.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"

command -v composer >/dev/null || { echo 'Composer is required for the PHP constraint check' >&2; exit 1; }
command -v jq >/dev/null || { echo 'jq is required for the PHP constraint check' >&2; exit 1; }

constraint="$(jq -er '.require.php' "$root/composer.json")"
if [[ -z "${constraint//[[:space:]]/}" || "$constraint" == *$'\n'* || "$constraint" == *$'\r'* ]]; then
  echo 'Invalid require.php in composer.json' >&2
  exit 1
fi

workspace="$(mktemp -d "${TMPDIR:-/tmp}/php-per-cs-kit-constraint.XXXXXXXX")"
trap 'rm -rf -- "$workspace"' EXIT
trap 'exit 1' HUP INT TERM
mkdir -p "$workspace/home" "$workspace/cache"

failed=0
while read -r version expected; do
  directory="$workspace/$version"
  mkdir "$directory"
  jq -n --arg constraint "$constraint" --arg version "$version" \
    '{require: {php: $constraint}, config: {platform: {php: $version}}, repositories: [{"packagist.org": false}]}' \
    > "$directory/composer.json"

  status=0
  output="$(env -i "PATH=$PATH" LC_ALL=C \
    "COMPOSER_HOME=$workspace/home" "COMPOSER_CACHE_DIR=$workspace/cache" \
    COMPOSER_DISABLE_NETWORK=1 composer --working-dir="$directory" \
    --no-interaction --no-plugins --no-scripts --no-ansi \
    update --dry-run --no-progress 2>&1)" || status=$?

  if [[ "$expected" == accept && "$status" == 0 ]]; then
    printf 'PASS: Composer accepts simulated PHP %s\n' "$version"
  elif [[ "$expected" == reject && "$status" == 2 ]] \
    && grep -F -- "Root composer.json requires php $constraint but your php version ($version; overridden via config.platform" <<< "$output" \
      | grep -Fq ') does not satisfy that requirement.'; then
    printf 'PASS: Composer rejects simulated PHP %s for the PHP requirement\n' "$version"
  else
    printf 'FAIL: expected Composer to %s simulated PHP %s (exit %s)\n%s\n' "$expected" "$version" "$status" "$output" >&2
    failed=1
  fi
done <<'CASES'
8.3.99 reject
8.4.0 reject
8.4.27 reject
8.4.28 accept
8.4.29 accept
8.5.0 reject
8.5.12 reject
8.5.13 accept
8.5.14 accept
8.6.0 accept
8.7.0 accept
9.0.0 reject
CASES
exit "$failed"
