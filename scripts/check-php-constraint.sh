#!/usr/bin/env bash
set -euo pipefail

# Prove the declared `require.php` technical boundary with Composer's own solver, as the pinned Composer Package
# Standard (section 15.1) and CI Workflow Standard (section 7.1) require. Each case simulates one PHP version
# through `config.platform.php` in an isolated root that contains only the PHP requirement. No interpreter is
# executed and no network is used. `require.php` states technical compatibility: it accepts the declared minimum
# minor and its forward range inside PHP 8 and rejects everything below the minimum and the next major. It does not
# encode security patch floors; those are owned by the pinned PHP Runtime Security Standard and verified on the
# actual interpreter by scripts/check-php-floor.sh.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"

command -v composer >/dev/null || { echo 'Composer is required for the PHP constraint check' >&2; exit 1; }
command -v jq >/dev/null || { echo 'jq is required for the PHP constraint check' >&2; exit 1; }

constraint="$(jq -er '.require.php' "$root/composer.json")"
if [[ -z "${constraint//[[:space:]]/}" || "$constraint" == *$'\n'* || "$constraint" == *$'\r'* ]]; then
  echo 'Invalid require.php in composer.json' >&2
  exit 1
fi

expected_platform=8.4.0
workspace="$(mktemp -d "${TMPDIR:-/tmp}/php-per-cs-kit-constraint.XXXXXXXX")"
trap 'rm -rf -- "$workspace"' EXIT
trap 'exit 1' HUP INT TERM
mkdir -p "$workspace/home" "$workspace/cache"

failed=0
# config.platform.php is a single concrete version equal to the lowest version the constraint admits (Composer
# Package Standard section 23.3), so minimum-platform resolution emulates the declared technical minimum.
platform="$(jq -er '.config.platform.php' "$root/composer.json")"
if [[ "$platform" == "$expected_platform" ]]; then
  printf 'PASS: config.platform.php is the lowest admitted version %s\n' "$platform"
else
  printf 'FAIL: config.platform.php is %s, expected the lowest admitted version %s\n' "$platform" "$expected_platform" >&2
  failed=1
fi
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
7.4.33 reject
8.3.99 reject
8.4.0 accept
8.4.27 accept
8.4.28 accept
8.5.0 accept
8.5.13 accept
8.6.0 accept
8.99.99 accept
9.0.0 reject
CASES
exit "$failed"
