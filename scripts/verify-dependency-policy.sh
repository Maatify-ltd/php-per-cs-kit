#!/usr/bin/env bash
set -euo pipefail

# Verify the dependency-policy contract of the pinned Composer Package Standard section 23.5 and CI Workflow
# Standard section 9. Run it after `composer update` has resolved dependencies and written composer.lock.
#
# 1. The fail-closed policy in composer.json must not be weakened, and no environment override may weaken it.
# 2. When dependencies are resolved, `composer audit` runs and must pass. `composer audit` exits non-zero when
#    nothing is installed, so a resolved set with no packages has nothing to audit. That case is decided from
#    composer.lock, never from a flag, so adding the first dependency activates the audit automatically.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"

command -v composer >/dev/null || { echo 'Composer is required for the dependency policy check' >&2; exit 1; }
command -v jq >/dev/null || { echo 'jq is required for the dependency policy check' >&2; exit 1; }
[[ -f "$root/composer.lock" ]] || { echo 'composer.lock is missing: run composer update first' >&2; exit 1; }

failed=0
expect() {
  local filter="$1" description="$2"
  if jq -e "$filter" "$root/composer.json" >/dev/null; then
    printf 'PASS: %s\n' "$description"
  else
    printf 'FAIL: %s\n' "$description" >&2
    failed=1
  fi
}
expect '.config.policy.advisories.block == true' 'advisories blocking is enabled'
expect '.config.policy.advisories.audit == "fail"' 'advisories audit fails closed'
expect '.config.policy.malware.block == true' 'malware blocking is enabled'
expect '.config.policy.malware["block-scope"] == "all"' 'malware block scope is all'
expect '.config.policy.malware.audit == "fail"' 'malware audit fails closed'
expect '.config.policy.abandoned.audit == "fail"' 'abandoned audit fails closed'
expect '(.config.policy | type) == "object"' 'config.policy is a configuration object, not disabled'

weakening=(
  COMPOSER_NO_BLOCKING COMPOSER_NO_AUDIT COMPOSER_AUDIT_ABANDONED COMPOSER_POLICY
  COMPOSER_POLICY_ADVISORIES_BLOCK COMPOSER_POLICY_MALWARE_BLOCK
)
for name in "${weakening[@]}"; do
  value="${!name-}"
  [[ -z "$value" ]] && continue
  case "$name:$value" in
    COMPOSER_AUDIT_ABANDONED:fail) ;;
    *) printf 'FAIL: environment override %s=%s weakens the required policy\n' "$name" "$value" >&2; failed=1 ;;
  esac
done
[[ "$failed" == 0 ]] || exit 1

packages="$(jq -er '[(.packages // []), (.["packages-dev"] // [])] | map(length) | add' "$root/composer.lock")"
if [[ "$packages" == 0 ]]; then
  echo 'PASS: no dependencies are resolved, so there is nothing to audit; the policy above is verified'
  exit 0
fi

composer --working-dir="$root" audit --no-interaction --abandoned=fail
