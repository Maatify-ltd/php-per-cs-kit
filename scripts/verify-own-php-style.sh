#!/usr/bin/env bash
set -euo pipefail

# Non-circular verification of this repository's own maintained PHP (bin/, src/, tests/ and scripts/*.php): the composed
# per-cs-kit command (all eight required checks) run with the isolated tool root tools/php-cs-fixer. The command that is
# verified is the checkout's own, but it is never its own judge: the base tool, the syntax validation and the exact
# comparison of token streams are independent of the code that is checked, and the checkout is only read.
#
#   verify-own-php-style.sh
#
# It runs the existing dependency-lane machinery on the isolated tool root tools/php-cs-fixer (exact php-cs-fixer
# 3.95.32, DEC-005): exact fail-closed dependency policy, real platform requirements and audit in a disposable workspace,
# then scripts/lane-checks/php-cs-fixer.sh runs the composed command, its real-tool integration and the Phase 3 specimens.
#
# Exit status:
#   0  the composed command verified every maintained file with all eight required checks and no finding.
#   1  the lane or the composed command failed (a finding, an error or an incomplete run); it fails closed.
#   3  the base tool does not run natively on this PHP (8.6 and later, DEC-005 release gate), so nothing was attempted:
#      non-success by design, never reported as a pass (see scripts/check-own-source-host.sh).
#
# CI runs the same lane directly (`bash scripts/verify-dependency-lane.sh highest tools/php-cs-fixer`) on PHP 8.4 and 8.5.
# No unsupported-version flag exists. Prerequisites: php, composer, jq, network access to Packagist. The checkout is only read.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
cd "$root"
host_status=0
bash scripts/check-own-source-host.sh || host_status=$?
if [[ "$host_status" == 3 ]]; then
  echo 'Exit status 3 (non-success): the composed command was not attempted on this PHP. Run it on PHP 8.4 or 8.5.' >&2
  exit 3
fi
[[ "$host_status" == 0 ]] || exit "$host_status"
bash scripts/verify-dependency-lane.sh highest tools/php-cs-fixer || { echo 'FAIL: the composed verification of the own source failed' >&2; exit 1; }
echo 'OWN-SOURCE VERIFICATION PASSED: the composed command accepted bin/, src/, tests/ and scripts/ with all eight required checks.'
