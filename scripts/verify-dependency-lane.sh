#!/usr/bin/env bash
set -euo pipefail

# Resolve and verify one dependency lane in a disposable workspace, never in the repository checkout:
#   verify-dependency-lane.sh highest   Latest compatible dependencies against the EFFECTIVE ACTUAL PHP platform of
#                                       this interpreter. config.platform.php is unset in the workspace, so it cannot
#                                       mask newer compatible dependencies (CI Workflow Standard section 6).
#   verify-dependency-lane.sh lowest    Lowest allowed dependencies against the declared technical minimum platform
#                                       (config.platform.php, emulating the minimum PHP) with --prefer-lowest.
#   verify-dependency-lane.sh <lane> <manifest-dir>
#                                       The same lane for the Composer manifest in a repository subdirectory (for
#                                       example tools/php-cs-fixer, an isolated tool root). Default: the repository root.
# After the audit, the lane runs the repository-owned checks that must see the RESOLVED dependencies through the
# hook scripts/lane-checks/<name>.sh (name: "root" for the repository root, otherwise the manifest directory's
# basename). The hook is MANDATORY and there is no opt-out, no flag and no environment variable: a missing hook, an
# empty hook, or a hook with only blank lines and comments fails the lane, so deleting or emptying it can never leave
# resolution and audit green without PHPStan, the tests or the raw style check. A hook-free test specimen supplies its
# own explicit no-op hook (scripts/tests/test-dependency-lanes.sh). The hook receives the workspace, the repository root and the lane, runs inside the
# disposable workspace's resolved vendor/, and its failure fails the lane. The root hook runs PHPStan max and the unit
# tests; the php-cs-fixer hook runs the raw preset and the construct report.
# The lane then checks real platform requirements and runs the dependency audit gate in the workspace. The checkout's
# composer.json is only read, and no composer.lock or vendor/ is created in it. The workspace uses an empty Composer
# home, so a developer's global Composer configuration (including a global platform setting) cannot change the
# resolution, and the lane fails if an effective platform override survives in the highest lane.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
lane="${1:-}"
manifest="${2:-.}"
case "$lane" in highest | lowest) ;; *) echo "Usage: $0 <highest|lowest> [manifest-dir]" >&2; exit 2 ;; esac
if [[ "$manifest" != . ]] && { [[ "$manifest" == /* || "$manifest" == *..* || "$manifest" == *//* || ! -f "$root/$manifest/composer.json" ]]; }; then
  echo "FAIL: the manifest directory must be a repository subdirectory that holds a composer.json: $manifest" >&2
  exit 2
fi
manifest_root="$root"
[[ "$manifest" == . ]] || manifest_root="$root/$manifest"
hook_name=root
[[ "$manifest" == . ]] || hook_name="$(basename "$manifest")"
for tool in php composer jq; do command -v "$tool" >/dev/null || { echo "Missing prerequisite: $tool" >&2; exit 1; }; done

workspace="$(mktemp -d "${TMPDIR:-/tmp}/php-per-cs-kit-lane.XXXXXXXX")"
workspace="$(cd -- "$workspace" && pwd -P)"
trap 'rm -rf -- "$workspace"' EXIT
trap 'exit 1' HUP INT TERM
mkdir -p "$workspace/home" "$workspace/cache" "$workspace/scripts"
cp "$manifest_root/composer.json" "$workspace/"
cp "$root/scripts/verify-dependency-policy.sh" "$workspace/scripts/"
# Path repositories used by a test fixture are resolved relative to the project root, so carry them along.
if jq -e '.repositories // [] | any(.type? == "path")' "$manifest_root/composer.json" >/dev/null; then
  while IFS= read -r url; do
    top="${url%%/*}" # the first path component also covers a glob such as pkgs/*
    [[ -d "$manifest_root/$top" && "$top" != . && "$top" != .. && ! -e "$workspace/$top" ]] && cp -R "$manifest_root/$top" "$workspace/$top"
  done < <(jq -r '.repositories[]? | select(.type? == "path") | .url' "$manifest_root/composer.json")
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

# Repository-owned checks that need the resolved dependencies (static analysis, tests, the base tool). A missing or
# empty hook fails the lane, and so does a hook that fails.
hook="$root/scripts/lane-checks/$hook_name.sh"
# A hook must exist and contain at least one line that is neither blank nor a comment; otherwise it would "succeed"
# without running anything.
if [[ ! -f "$hook" ]] || ! grep -qvE '^[[:space:]]*(#|$)' "$hook"; then
  echo "FAIL: the required lane hook scripts/lane-checks/$hook_name.sh is missing or empty, so the required checks did not run" >&2
  exit 1
fi
printf 'Lane checks: %s\n' "scripts/lane-checks/$hook_name.sh"
bash "$hook" "$workspace" "$root" "$lane"
