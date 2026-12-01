#!/usr/bin/env bash
# Shared functions of the Phase 2 real-install study. Sourced by real-install-inner.sh (in the container) and by
# b-route-control.sh (on the host, with the external commands stubbed). Requires $cid and $PHP_VERSION.
: "${OUT:=/out}" "${KIT_SCRIPTS:=/kit/scripts}"
export KIT_SCRIPTS

rec() { printf '%s\t%s\t%s\t%s\t%s\n' "$cid" "$PHP_VERSION" "$1" "$2" "${3:--}" >> "$OUT/results-real-install.tsv"; }
logf() { echo "$OUT/logs/$cid.$PHP_VERSION.$1.log"; }

# run <label> <logname> <cmd...>: runs the command, records its exit status and first informative line, and returns the
# command's own status.
run() {
  local label="$1" log; log="$(logf "$2")"; shift 2
  "$@" > "$log" 2>&1; local status=$?
  rec "$label" "exit $status" "$(grep -m1 -E 'failed|does not satisfy|could not be resolved|Problem 1|conflicts|FAIL|Found [0-9]+ of|Found [0-9]+ security|No security|PASS|Warning|success' "$log" | tr -s ' ' | cut -c1-170)"
  return $status
}

# gate <label> <root>: the pinned dependency-policy gate (effective policy; then lock, installed set and audit of both),
# then a platform check against the ACTUAL interpreter. It returns non-zero when ANY step fails or when the lock file
# that the later steps need is missing: a later success never hides an earlier failure.
gate() {
  local label="$1" root="$2" bad=0
  mkdir -p "$root/scripts" && cp "$KIT_SCRIPTS/verify-dependency-policy.sh" "$root/scripts/" || return 1
  (cd "$root" && run "$label-policy-effective" "$label.policy" bash scripts/verify-dependency-policy.sh policy) || bad=1
  if [[ ! -f "$root/composer.lock" ]]; then rec "$label-gate-lock-missing" "exit 1" "no composer.lock: the post-installation gate cannot pass"; return 1; fi
  (cd "$root" && run "$label-policy-audit-locked-and-installed" "$label.gate-audit" bash scripts/verify-dependency-policy.sh audit) || bad=1
  local chk="$root.platform-check"; rm -rf "$chk"; mkdir -p "$chk" && cp "$root/composer.json" "$root/composer.lock" "$chk/" || return 1
  (cd "$chk" && composer config --unset platform.php >/dev/null 2>&1; run "$label-check-platform-reqs-actual-php" "$label.platform" composer check-platform-reqs --lock --no-ansi) || bad=1
  return "$bad"
}
