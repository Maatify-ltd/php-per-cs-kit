#!/usr/bin/env bash
set -euo pipefail

# Resolve and verify one dependency lane in a disposable workspace, never in the repository checkout:
#   verify-dependency-lane.sh highest   Latest compatible dependencies against the EFFECTIVE ACTUAL PHP platform of
#                                       this interpreter. config.platform.php is unset in the workspace, so it cannot
#                                       mask newer compatible dependencies (CI Workflow Standard section 6).
#   verify-dependency-lane.sh lowest    Lowest allowed dependencies against the declared technical minimum platform
#                                       (config.platform.php, emulating the minimum PHP) with --prefer-lowest.
# The lane then checks real platform requirements and runs the dependency audit gate in the workspace. The checkout's
# composer.json is only read, and no composer.lock or vendor/ is created in it. The workspace uses an empty Composer
# home, so a developer's global Composer configuration (including a global platform setting) cannot change the
# resolution, and the lane fails if an effective platform override survives in the highest lane.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
lane="${1:-}"
case "$lane" in highest | lowest) ;; *) echo "Usage: $0 <highest|lowest>" >&2; exit 2 ;; esac
for tool in php composer jq; do command -v "$tool" >/dev/null || { echo "Missing prerequisite: $tool" >&2; exit 1; }; done

workspace="$(mktemp -d "${TMPDIR:-/tmp}/php-per-cs-kit-lane.XXXXXXXX")"
workspace="$(cd -- "$workspace" && pwd -P)"
trap 'rm -rf -- "$workspace"' EXIT
trap 'exit 1' HUP INT TERM
mkdir -p "$workspace/home" "$workspace/cache" "$workspace/scripts"
cp "$root/composer.json" "$workspace/"
cp "$root/scripts/verify-dependency-policy.sh" "$workspace/scripts/"
# Path repositories used by a test fixture are resolved relative to the project root, so carry them along.
if jq -e '.repositories // [] | any(.type? == "path")' "$root/composer.json" >/dev/null; then
  while IFS= read -r url; do
    top="${url%%/*}" # the first path component also covers a glob such as pkgs/*
    [[ -d "$root/$top" && "$top" != . && "$top" != .. && ! -e "$workspace/$top" ]] && cp -R "$root/$top" "$workspace/$top"
  done < <(jq -r '.repositories[]? | select(.type? == "path") | .url' "$root/composer.json")
fi
# Composer reads installation paths and behaviour from many COMPOSER_* variables (COMPOSER_VENDOR_DIR and
# COMPOSER_BIN_DIR survive an isolated COMPOSER_HOME). Start from a clean slate and set only what the lane owns.
while IFS= read -r name; do unset "$name"; done < <(compgen -e | grep '^COMPOSER' || true)
export COMPOSER_HOME="$workspace/home" COMPOSER_CACHE_DIR="$workspace/cache" COMPOSER_NO_INTERACTION=1 COMPOSER_ROOT_VERSION=1.0.0
composer_run() { composer --working-dir="$workspace" --no-interaction "$@"; }

# Installation must stay inside the workspace: refuse a vendor-dir or bin-dir (for example from composer.json)
# that resolves anywhere else, before any resolution happens.
for key in vendor-dir bin-dir; do
  path="$(composer_run config "$key" --absolute)" || { echo "FAIL: cannot read the effective $key" >&2; exit 1; }
  if [[ "$path" != "$workspace"/* || "/$path/" == */../* ]]; then
    printf 'FAIL: the effective %s (%s) is outside the workspace (%s)\n' "$key" "$path" "$workspace" >&2
    exit 1
  fi
done
# The dependency policy is verified inside the workspace before the first resolution.
bash "$workspace/scripts/verify-dependency-policy.sh" policy

actual="$(php -r 'echo PHP_VERSION;')"
flags=(--prefer-stable --no-progress)
if [[ "$lane" == lowest ]]; then
  flags+=(--prefer-lowest)
  emulated="$(composer_run config platform.php)"
  printf 'Lane lowest: resolving against the declared technical minimum platform PHP %s (actual interpreter PHP %s)\n' "$emulated" "$actual"
else
  composer_run config --unset platform.php
  remaining="$(composer_run config platform --json)"
  if ! jq -e '. == [] or . == {}' <<<"$remaining" >/dev/null 2>&1; then
    printf 'FAIL: a platform override survives in the highest lane: %s\n' "$remaining" >&2
    exit 1
  fi
  printf 'Lane highest: resolving against the effective actual PHP platform %s (no platform override)\n' "$actual"
fi

composer_run update "${flags[@]}"
composer_run check-platform-reqs
bash "$workspace/scripts/verify-dependency-policy.sh" audit
if [[ -f "$workspace/composer.lock" ]]; then
  printf 'Resolved packages: %s\n' "$(composer_run show --locked --format=json | jq -c 'if type == "array" then [] else [.locked[] | {(.name): .version}] end')"
fi
