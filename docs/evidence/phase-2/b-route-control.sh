#!/usr/bin/env bash
set -euo pipefail

# Control for the fail-closed gates of route B. It runs the REAL gate(), run() and b_route() (study-lib.sh, b-route.sh)
# and stubs only the external commands: Composer, the pinned dependency-policy script, and the tool run. A failing
# pre-resolution policy gate must prevent the resolution command; a failure of the post-installation policy, the
# locked-and-installed audit, the actual-platform check or a missing lock must each prevent a positive tool run, and a
# later passing step must never hide an earlier failure. No Docker, no network.
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
command -v jq >/dev/null || { echo "jq is required" >&2; exit 1; }
tmp="$(mktemp -d "${TMPDIR:-/tmp}/p2-bcontrol.XXXXXXXX")"; trap 'rm -rf -- "$tmp"' EXIT
export OUT="$tmp/out" KIT_SCRIPTS="$tmp/kit" STUB_STATE="$tmp/state"
mkdir -p "$OUT/logs" "$KIT_SCRIPTS" "$STUB_STATE" "$tmp/w"
cid=C00; PHP_VERSION=0; w="$tmp/w"; policy='{}'; cflags=(); calls="$tmp/calls"
# the pinned policy script, stubbed: fails only the mode named in FAIL_PRE (before resolution) or FAIL_POST (after it)
cat > "$KIT_SCRIPTS/verify-dependency-policy.sh" <<'STUB'
#!/usr/bin/env bash
mode="$1"
if [[ -f "$STUB_STATE/required" ]]; then [[ "$mode" == "${FAIL_POST:-}" ]] && { echo "FAIL: stub $mode"; exit 1; }
else [[ "$mode" == "${FAIL_PRE:-}" ]] && { echo "FAIL: stub $mode"; exit 1; }; fi
echo "PASS: stub $mode"
STUB
composer() { # stub: require creates the lock and marks resolution; check-platform-reqs fails when FAIL_POST=platform
  case "$1" in
    require) echo require >> "$calls"; touch "$STUB_STATE/required"; printf '{"packages":[],"packages-dev":[]}' > composer.lock ;;
    check-platform-reqs) [[ "${FAIL_POST:-}" == platform ]] && { echo "failed"; return 1; }; echo "success" ;;
    config) echo '{}' ;;
  esac
}
kit_setup() { :; }
graph_sha() { echo stub; }
tool_rules() { echo tool_rules >> "$calls"; }
tool_ownconfig() { echo tool_ownconfig >> "$calls"; }
# shellcheck source=study-lib.sh
source "$here/study-lib.sh"
# shellcheck source=b-route.sh
source "$here/b-route.sh"

failed=0
check() { # check <name> <expected: yes|no for "reached require"> <expected: yes|no for "tool run"> <expected exit: 0|nonzero>
  local name="$1" want_require="$2" want_tool="$3" want_status="$4" status=0 got_require=no got_tool=no
  rm -rf "$tmp/w/B-highest" "$tmp/w/B-highest.platform-check" "$STUB_STATE/required"; : > "$calls"
  b_route highest > /dev/null 2>&1 || status=$?
  grep -qx require "$calls" && got_require=yes; grep -qx tool_rules "$calls" && got_tool=yes
  local status_ok=no; if [[ "$want_status" == 0 ]]; then [[ "$status" == 0 ]] && status_ok=yes; else [[ "$status" != 0 ]] && status_ok=yes; fi
  if [[ "$got_require" == "$want_require" && "$got_tool" == "$want_tool" && "$status_ok" == yes ]]; then echo "PASS: $name"
  else echo "FAIL: $name (require=$got_require tool=$got_tool exit=$status)" >&2; failed=1; fi
}
FAIL_PRE="" FAIL_POST="" check "all gates pass: resolution, gate and tool run" yes yes 0
FAIL_PRE=policy FAIL_POST="" check "a failing pre-resolution policy gate stops before resolution" no no nonzero
FAIL_PRE="" FAIL_POST=policy check "a failing post-installation policy gate prevents the tool run even when the audit and platform pass" yes no nonzero
FAIL_PRE="" FAIL_POST=audit check "a failing locked-and-installed audit prevents the tool run even when the platform check passes" yes no nonzero
FAIL_PRE="" FAIL_POST=platform check "a failing actual-platform check prevents the tool run" yes no nonzero

# a missing lock after installation must fail the gate directly
mkdir -p "$tmp/nolock"; printf '{}' > "$tmp/nolock/composer.json"
if gate G "$tmp/nolock" > /dev/null 2>&1; then echo "FAIL: gate accepted a missing lock file" >&2; failed=1; else echo "PASS: a missing lock file fails the gate"; fi
exit "$failed"
