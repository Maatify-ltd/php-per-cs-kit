#!/usr/bin/env bash
set -euo pipefail

# Non-circular style check of this repository's own maintained PHP (src/, tests/ and scripts/*.php), as far as the
# pinned base tool can establish it. The kit's own checker never judges the kit's own source.
#
#   verify-own-php-style.sh
#
# It runs the existing dependency-lane machinery on the isolated tool root tools/php-cs-fixer (exact php-cs-fixer
# 3.95.32, the DEC-005 trial base): exact fail-closed dependency policy, real platform requirements and audit in a
# disposable workspace, then scripts/lane-checks/php-cs-fixer.sh runs the raw upstream @PER-CS3x0 preset in check mode
# and the token-based construct report. No new installer is involved.
#
# Exit status:
#   0  never returned: a clean raw preset does not demonstrate PER-CS 3.1 compliance while coverage is incomplete.
#   1  the lane or the raw check failed (a real violation, one of the three known false positives, or a construct
#      with an unverified obligation); it fails closed instead of guessing.
#   3  everything the base tool can establish passed, and the verification surface is still INCOMPLETE (non-success by
#      design until the composed command exists; see docs/implementation/PHASE4_OBLIGATION_LEDGER.md).
#
# CI runs the same lane directly (`bash scripts/verify-dependency-lane.sh highest tools/php-cs-fixer`) as a raw
# check and names it as such. The base tool's native PHP 8.6 execution is unsupported (DEC-005 release gate): on 8.6 or
# later this script does not attempt it and exits 3 (see scripts/check-own-source-host.sh); CI runs it on 8.4 and 8.5 only. Prerequisites: php, composer, jq, network access to Packagist. The checkout is only read.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
cd "$root"
host_status=0
bash scripts/check-own-source-host.sh || host_status=$?
if [[ "$host_status" == 3 ]]; then
  echo 'Exit status 3 (non-success): the raw base-tool check was not attempted on this PHP. Run it on PHP 8.4 or 8.5.' >&2
  exit 3
fi
[[ "$host_status" == 0 ]] || exit "$host_status"
bash scripts/verify-dependency-lane.sh highest tools/php-cs-fixer || { echo 'FAIL: the own-source raw check failed' >&2; exit 1; }
cat <<'REPORT'
RAW CHECK PASSED. INCOMPLETE: this does not demonstrate PER-CS 3.1 compliance. Verification surface still missing:
  - the base-preset lane and real syntax validation of the composed command, strategy A for no_break_comment and strategy B for class_definition and method_argument_space (P4-02 to P4-04);
  - the seven baseline false negatives. For this repository's own PHP the token report above found none of the constructs they concern, which is evidence about this source, not coverage.
Exit status 3 (non-success) by design.
REPORT
exit 3
