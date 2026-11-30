#!/usr/bin/env bash
set -euo pipefail

# Dependency-policy gate for the pinned Composer Package Standard section 23.5 and CI Workflow Standard section 9.
#
#   verify-dependency-policy.sh policy   Before resolution: the fail-closed policy is exactly as required, in the
#                                        manifest and in Composer's effective configuration, and nothing in the
#                                        environment weakens it.
#   verify-dependency-policy.sh audit    After `composer update`: composer.lock is structurally valid and fresh,
#                                        and the resolved set is audited. A resolved set with no packages has
#                                        nothing to audit, because `composer audit` exits non-zero for it. That
#                                        case is decided from Composer's own reading of the lock file, never from
#                                        a flag, so adding the first dependency activates the audit by itself.
#   verify-dependency-policy.sh          Both, in that order.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
mode="${1:-all}"
case "$mode" in policy | audit | all) ;; *) echo "Usage: $0 [policy|audit]" >&2; exit 2 ;; esac

command -v composer >/dev/null || { echo 'Composer is required for the dependency policy check' >&2; exit 1; }
command -v jq >/dev/null || { echo 'jq is required for the dependency policy check' >&2; exit 1; }

expected_policy='{"advisories":{"block":true,"audit":"fail"},"malware":{"block":true,"block-scope":"all","audit":"fail"},"abandoned":{"audit":"fail"}}'

verify_policy() {
  local failed=0 effective name value

  if ! jq -e --argjson expected "$expected_policy" '.config.policy == $expected' "$root/composer.json" >/dev/null; then
    echo 'FAIL: composer.json config.policy must equal exactly the required fail-closed policy' >&2
    failed=1
  fi
  if ! jq -e '(.config | has("audit") | not) and (.config | has("block-insecure") | not)' "$root/composer.json" >/dev/null; then
    echo 'FAIL: composer.json must not define config.audit or config.block-insecure (legacy or ignore settings)' >&2
    failed=1
  fi

  effective="$(composer --working-dir="$root" --no-interaction config policy --json 2>/dev/null)" || effective=
  if ! jq -e --argjson expected "$expected_policy" '. == $expected' <<<"$effective" >/dev/null 2>&1; then
    printf 'FAIL: Composer effective policy differs from the required policy: %s\n' "${effective:-<unreadable>}" >&2
    failed=1
  fi

  for name in COMPOSER COMPOSER_NO_BLOCKING COMPOSER_NO_AUDIT COMPOSER_AUDIT_ABANDONED COMPOSER_POLICY \
    COMPOSER_POLICY_ADVISORIES_BLOCK COMPOSER_POLICY_MALWARE_BLOCK; do
    value="${!name-}"
    [[ -z "$value" ]] && continue
    [[ "$name:$value" == COMPOSER_AUDIT_ABANDONED:fail ]] && continue
    printf 'FAIL: environment override %s=%s may weaken the required policy\n' "$name" "$value" >&2
    failed=1
  done

  [[ "$failed" == 0 ]] || exit 1
  echo 'PASS: the fail-closed dependency policy is exact in the manifest and in the effective configuration'
}

verify_audit() {
  local lock="$root/composer.lock" count shown

  [[ -f "$lock" ]] || { echo 'FAIL: composer.lock is missing: run composer update first' >&2; exit 1; }
  if ! jq -e '(.packages | type == "array") and (.["packages-dev"] | type == "array") and (.["content-hash"] | type == "string")' \
    "$lock" >/dev/null 2>&1; then
    echo 'FAIL: composer.lock is malformed: packages and packages-dev must be arrays and content-hash a string' >&2
    exit 1
  fi
  composer --working-dir="$root" --no-interaction validate --strict --quiet \
    || { echo 'FAIL: composer validate --strict failed (a stale lock file fails here)' >&2; exit 1; }

  shown="$(composer --working-dir="$root" --no-interaction show --locked --format=json)" \
    || { echo 'FAIL: Composer cannot read the locked package set' >&2; exit 1; }
  count="$(jq -er 'if type == "array" then length else .locked | length end' <<<"$shown")" \
    || { echo 'FAIL: unexpected output when listing the locked package set' >&2; exit 1; }

  if [[ "$count" == 0 ]]; then
    echo 'PASS: Composer reports no locked packages, so there is nothing to audit'
    return
  fi
  printf 'Auditing %s locked package(s)\n' "$count"
  composer --working-dir="$root" --no-interaction audit --locked --abandoned=fail
  composer --working-dir="$root" --no-interaction audit --abandoned=fail
}

[[ "$mode" == audit ]] || verify_policy
[[ "$mode" == policy ]] || verify_audit
