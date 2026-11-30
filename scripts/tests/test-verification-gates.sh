#!/usr/bin/env bash
set -euo pipefail

# Negative and positive controls for the dependency-policy gate. Every case runs in an isolated copy of the
# repository with its own Composer home and cache, offline (packagist.org disabled, path repositories only).
# A gate that cannot fail proves nothing: each negative case must make the gate exit non-zero.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)"
command -v composer >/dev/null || { echo 'Composer is required' >&2; exit 1; }
command -v jq >/dev/null || { echo 'jq is required' >&2; exit 1; }

workspace="$(mktemp -d "${TMPDIR:-/tmp}/php-per-cs-kit-gates.XXXXXXXX")"
trap 'rm -rf -- "$workspace"' EXIT
trap 'exit 1' HUP INT TERM
export COMPOSER_HOME="$workspace/home" COMPOSER_CACHE_DIR="$workspace/cache" COMPOSER_ROOT_VERSION=1.0.0
mkdir -p "$COMPOSER_HOME" "$COMPOSER_CACHE_DIR"
unset COMPOSER COMPOSER_NO_BLOCKING COMPOSER_NO_AUDIT COMPOSER_AUDIT_ABANDONED COMPOSER_POLICY \
  COMPOSER_POLICY_ADVISORIES_BLOCK COMPOSER_POLICY_MALWARE_BLOCK

failed=0
n=0
fresh() { # fresh <name>: a clean isolated copy with an offline empty resolution
  local dir="$workspace/$1"
  mkdir -p "$dir/scripts"
  cp "$root/composer.json" "$dir/"
  cp "$root/scripts/verify-dependency-policy.sh" "$dir/scripts/"
  echo "$dir"
}
resolve() { composer --working-dir="$1" --no-interaction --no-progress --quiet update >/dev/null 2>&1; }
gate() { bash "$1/scripts/verify-dependency-policy.sh" "${2:-all}" >"$1/out.txt" 2>&1; }
expect_pass() { if gate "$2" "${3:-all}"; then echo "PASS: $1"; else echo "FAIL: $1 (expected pass)" >&2; cat "$2/out.txt" >&2; failed=1; fi; }
expect_fail() { if gate "$2" "${3:-all}"; then echo "FAIL: $1 (gate accepted an invalid state)" >&2; failed=1; else echo "PASS: $1"; fi; }
add_package() { # add_package <dir> <abandoned:true|false>
  mkdir -p "$1/pkg"
  jq -n --argjson abandoned "$2" '{name: "vendor/probe", version: "1.0.0", abandoned: $abandoned}' > "$1/pkg/composer.json"
  jq '.repositories = [{"type": "path", "url": "pkg", "options": {"symlink": false}}, {"packagist.org": false}] | .require["vendor/probe"] = "^1.0"' \
    "$1/composer.json" > "$1/c.json" && mv "$1/c.json" "$1/composer.json"
}

d="$(fresh empty-clean)"; resolve "$d"
expect_pass 'clean empty resolution passes' "$d"

d="$(fresh no-lock)"
expect_fail 'missing composer.lock fails' "$d" audit

for payload in '{}' '{"packages":{},"packages-dev":""}' '{"packages":[],"packages-dev":[]}' 'not json'; do
  n=$((n + 1)); d="$(fresh "bad-lock-$n")"; resolve "$d"; printf '%s\n' "$payload" > "$d/composer.lock"
  expect_fail "malformed lock $payload fails" "$d" audit
done

d="$(fresh stale-lock)"; resolve "$d"
jq '.description = "changed after the lock was written" | .require["psr/log"] = "^3.0"' "$d/composer.json" > "$d/c.json" && mv "$d/c.json" "$d/composer.json"
expect_fail 'stale composer.lock fails' "$d" audit

d="$(fresh weak-policy)"; jq '.config.policy.advisories.audit = "ignore"' "$d/composer.json" > "$d/c.json" && mv "$d/c.json" "$d/composer.json"; resolve "$d"
expect_fail 'weakened advisories audit fails' "$d" policy
d="$(fresh extra-policy)"; jq '.config.policy.malware.ignore = ["x"]' "$d/composer.json" > "$d/c.json" && mv "$d/c.json" "$d/composer.json"
expect_fail 'extra policy key fails' "$d" policy
d="$(fresh legacy-audit)"; jq '.config.audit = {"ignore": ["PKSA-x"]}' "$d/composer.json" > "$d/c.json" && mv "$d/c.json" "$d/composer.json"
expect_fail 'config.audit ignore list fails' "$d" policy
d="$(fresh no-policy)"; jq 'del(.config.policy)' "$d/composer.json" > "$d/c.json" && mv "$d/c.json" "$d/composer.json"
expect_fail 'missing policy fails' "$d" policy
d="$(fresh env-override)"
if COMPOSER_NO_AUDIT=1 bash "$d/scripts/verify-dependency-policy.sh" policy >"$d/out.txt" 2>&1; then
  echo 'FAIL: COMPOSER_NO_AUDIT override accepted' >&2; failed=1
else echo 'PASS: environment override fails'; fi

d="$(fresh clean-package)"; add_package "$d" false; resolve "$d"
expect_pass 'clean non-empty resolution is audited and passes' "$d"
grep -q 'Auditing 1 locked package' "$d/out.txt" || { echo 'FAIL: non-empty resolution did not run the audit' >&2; failed=1; }

d="$(fresh abandoned-package)"; add_package "$d" true; resolve "$d"
expect_fail 'abandoned package makes the audit fail' "$d" audit
grep -qi 'abandoned' "$d/out.txt" || { echo 'FAIL: the abandoned-package case failed for a reason other than the audit' >&2; cat "$d/out.txt" >&2; failed=1; }

exit "$failed"
