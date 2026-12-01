#!/usr/bin/env bash
set -euo pipefail

# Control for the fail-closed gates of route B (b-route.sh): a failing pre-resolution policy gate must prevent the
# resolution command, and a failing post-installation gate must prevent any positive tool run. No Docker, no network:
# the commands the route calls are stubs that record what was reached.
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
command -v jq >/dev/null || { echo "jq is required" >&2; exit 1; }
w="$(mktemp -d "${TMPDIR:-/tmp}/p2-bcontrol.XXXXXXXX")"; trap 'rm -rf -- "$w"' EXIT
policy='{}'; cflags=(); calls=()
rec() { calls+=("rec:$1:$2"); }
kit_setup() { :; }
graph_sha() { echo stub; }
composer() { if [[ "$1" == config ]]; then echo '{}'; fi; }
run() { # run <label> <log> <cmd...>: the stub decides by label
  calls+=("run:$1")
  [[ "$1" == "$FAIL_RUN" ]] && return 1
  [[ "$1" == *-require ]] && printf '{"packages":[],"packages-dev":[]}' > composer.lock
  return 0
}
gate() { calls+=("gate"); [[ "${FAIL_GATE:-0}" == 0 ]]; }
tool_rules() { calls+=("tool_rules"); }
tool_ownconfig() { calls+=("tool_ownconfig"); }
# shellcheck source=b-route.sh
source "$here/b-route.sh"

failed=0
expect() { # expect <name> <must contain> <must NOT contain>
  local joined=" ${calls[*]} "
  if [[ "$joined" == *" $2 "* && ( -z "$3" || "$joined" != *" $3 "* ) ]]; then echo "PASS: $1"; else echo "FAIL: $1 (calls: ${calls[*]})" >&2; failed=1; fi
}
reset() { calls=(); FAIL_RUN=""; FAIL_GATE=0; }

reset; b_route highest || true
expect "a clean case reaches resolution, the gate and the tool run" "tool_rules" ""
reset; FAIL_RUN="B-highest-policy-before-resolution"; b_route highest && status=0 || status=$?
expect "a failing pre-resolution policy gate stops the case before resolution" "rec:B-highest-stopped:not resolved" "run:B-highest-require"
[[ "$status" != 0 ]] || { echo "FAIL: a stopped case must return non-zero" >&2; failed=1; }
reset; FAIL_GATE=1; b_route lowest && status=0 || status=$?
expect "a failing post-installation gate prevents a positive tool run" "rec:B-lowest-tool-not-run:not a positive result" "tool_rules"
[[ "$status" != 0 ]] || { echo "FAIL: a gated case must return non-zero" >&2; failed=1; }
reset; FAIL_RUN="B-lowest-require"; b_route lowest || true
expect "a failed installation stops before the gate and the tool" "rec:B-lowest-stopped:not installed" "gate"
exit "$failed"
