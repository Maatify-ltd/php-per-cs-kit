#!/usr/bin/env bash
set -euo pipefail

# Prove that the PHP CLI on PATH is a native stable build of the requested minor that meets the security patch
# floor owned by the pinned Composer Package Standard section 15.1.1 (CI Workflow Standard section 7.1).
#   check-php-floor.sh <minor>     e.g. 8.4, 8.5 or 8.6
# 8.6 is admitted by the declared constraint but has no canonical floor yet: the script then proves a stable patch
# only, and the qualification evidence is recorded in docs/evidence/php-8.6-security-evidence.md.
minor="${1:-}"
case "$minor" in
  8.4) floor=80428 ;;
  8.5) floor=80513 ;;
  8.6) floor=0 ;;
  *) echo "Usage: $0 <8.4|8.5|8.6>; PHP '$minor' has no qualified setup in this repository" >&2; exit 2 ;;
esac
command -v php >/dev/null || { echo 'php is required' >&2; exit 1; }

actual="$(php -r 'echo PHP_VERSION;')"
version_id="$(php -r 'echo PHP_VERSION_ID;')"
echo "PHP_VERSION=$actual PHP_VERSION_ID=$version_id SAPI=$(php -r 'echo PHP_SAPI;') ZTS=$(php -r 'echo PHP_ZTS;') machine=$(uname -m)"
case "$actual" in
  "$minor".[0-9] | "$minor".[0-9][0-9]) ;;
  *) echo "PHP $actual is not a stable release of the requested minor $minor" >&2; exit 1 ;;
esac
if [[ ! "$version_id" =~ ^[0-9]{5}$ ]]; then
  echo "Cannot verify the patch level for PHP $actual: invalid PHP_VERSION_ID" >&2
  exit 1
fi
if ((10#$version_id < floor)); then
  echo "PHP $actual is below the security patch floor for $minor (PHP_VERSION_ID >= $floor)" >&2
  exit 1
fi
test "$(php -r 'echo PHP_SAPI;')" = cli
if ((floor == 0)); then
  echo "PHP $actual is a stable $minor patch; $minor has no canonical security patch floor (see docs/evidence/php-8.6-security-evidence.md)"
else
  echo "PHP $actual meets the $minor security patch floor ($floor)"
fi
