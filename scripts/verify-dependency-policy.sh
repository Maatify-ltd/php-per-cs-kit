#!/usr/bin/env bash
set -euo pipefail

# Dependency-policy gate for the pinned Composer Package Standard section 23.5 and CI Workflow Standard section 9.
#
#   verify-dependency-policy.sh policy   Before resolution: the fail-closed policy is exactly as required, in the
#                                        manifest and in Composer's effective configuration, and nothing in the
#                                        environment weakens it.
#   verify-dependency-policy.sh audit    After `composer update`: the policy above again (the entry point is
#                                        self-sufficient), composer.lock is structurally valid and fresh, the
#                                        installed set equals the locked set, and that set is audited. An empty
#                                        set has nothing to audit, because `composer audit` exits non-zero for it.
#                                        That case is decided from Composer's own reading of the lock file and the
#                                        installed state, never from a flag, so adding the first dependency
#                                        activates the audit by itself.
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
  local lock="$root/composer.lock" locked installed

  [[ -f "$lock" ]] || { echo 'FAIL: composer.lock is missing: run composer update first' >&2; exit 1; }
  if ! jq -e '(.packages | type == "array") and (.["packages-dev"] | type == "array") and (.["content-hash"] | type == "string")' \
    "$lock" >/dev/null 2>&1; then
    echo 'FAIL: composer.lock is malformed: packages and packages-dev must be arrays and content-hash a string' >&2
    exit 1
  fi
  composer --working-dir="$root" --no-interaction validate --strict --quiet \
    || { echo 'FAIL: composer validate --strict failed (a stale lock file fails here)' >&2; exit 1; }

  locked="$(package_names locked --locked)" || exit 1
  installed="$(package_names installed)" || exit 1
  if [[ "$locked" != "$installed" ]]; then
    printf 'FAIL: the installed package set differs from composer.lock\n  locked: %s\n  installed: %s\n' \
      "${locked:-<none>}" "${installed:-<none>}" >&2
    exit 1
  fi
  if [[ -z "$locked" ]]; then
    echo 'PASS: composer.lock and the installed state are both coherently empty, so there is nothing to audit'
    return
  fi
  printf 'Auditing %s locked package(s)\n' "$(wc -l <<<"$locked" | tr -d ' ')"
  composer --working-dir="$root" --no-interaction audit --locked --abandoned=fail
  composer --working-dir="$root" --no-interaction audit --abandoned=fail
}

# Print the sorted package names of Composer's own view (locked or installed). Composer prints the empty
# set as [] and a non-empty set as an object with one array key. Anything else is unrecognized evidence and fails.
package_names() {
  local key="$1" output
  shift
  output="$(composer --working-dir="$root" --no-interaction show "$@" --format=json)" \
    || { echo "FAIL: Composer cannot list the $key package set" >&2; return 1; }
  # Empty, non-JSON or multi-document output is absent evidence, never an empty package set.
  jq -e -s 'length == 1' <<<"$output" >/dev/null 2>&1 \
    || { echo "FAIL: unrecognized Composer output while listing the $key package set (it must be exactly one JSON document)" >&2; return 1; }
  jq -r --arg key "$key" '
    if . == [] then empty
    elif type == "object" and keys == [$key] and (.[$key] | type == "array") and (.[$key] | length > 0)
         and all(.[$key][]; type == "object" and (.name | type == "string") and (.name | length > 0))
    then [.[$key][].name] | sort | .[]
    else error("unrecognized Composer output") end' <<<"$output" \
    || { echo "FAIL: unrecognized Composer output while listing the $key package set" >&2; return 1; }
}

verify_policy
[[ "$mode" == policy ]] || verify_audit
