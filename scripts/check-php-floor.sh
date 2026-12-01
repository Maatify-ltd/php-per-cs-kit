#!/usr/bin/env bash
set -euo pipefail

# Qualify the PHP CLI on PATH before any package check runs (CI Workflow Standard section 7.1). The per-minor
# security patch floors are owned by the pinned PHP Runtime Security Standard section 2 and are read from that
# pinned file at run time; this script restates no floor table.
#   check-php-floor.sh <minor>     e.g. 8.4, 8.5 or 8.6
# It fails closed unless the interpreter is a native stable CLI of the requested minor and either (a) meets that
# minor's canonical floor, or (b) the minor has no canonical floor and docs/evidence/php-<minor>-security-evidence.md
# records official php.net security evidence that names this exact interpreter version. It prints the actual patch,
# the floor or evidence basis, and the exact security-policy snapshot qualified against.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
minor="${1:-}"
case "$minor" in
  8.4 | 8.5 | 8.6) ;;
  *) echo "Usage: $0 <8.4|8.5|8.6>; PHP '$minor' has no qualified setup in this repository" >&2; exit 2 ;;
esac
command -v php >/dev/null || { echo 'php is required' >&2; exit 1; }

standard="$root/docs/php-engineering-standards/standards/php/PHP_RUNTIME_SECURITY_STANDARD.md"
[[ -f "$standard" ]] || { echo "Pinned PHP Runtime Security Standard is missing: $standard" >&2; exit 1; }
standard_version="$(sed -n 's/^- \*\*Standard Version:\*\* `\([0-9][0-9.]*\)`$/\1/p' "$standard" | head -n 1)"
[[ -n "$standard_version" ]] || { echo 'Cannot read the pinned security standard version' >&2; exit 1; }
snapshot="std-php-runtime-security $standard_version (blob $(git hash-object --no-filters "$standard" 2>/dev/null || echo unknown))"

# Table rows look like: | 8.4 | 8.4.28 | 8.4.0 through 8.4.27 |
floor_version="$(sed -n "s/^| $minor | \([0-9]\{1,2\}\.[0-9]\{1,2\}\.[0-9]\{1,3\}\) |.*/\1/p" "$standard" | head -n 1)"

actual="$(php -r 'echo PHP_VERSION;')"
version_id="$(php -r 'echo PHP_VERSION_ID;')"
echo "PHP_VERSION=$actual PHP_VERSION_ID=$version_id SAPI=$(php -r 'echo PHP_SAPI;') ZTS=$(php -r 'echo PHP_ZTS;') machine=$(uname -m)"
echo "Security policy snapshot: $snapshot"
case "$actual" in
  "$minor".[0-9] | "$minor".[0-9][0-9]) ;;
  *) echo "PHP $actual is not a stable release of the requested minor $minor" >&2; exit 1 ;;
esac
if [[ ! "$version_id" =~ ^[0-9]{5}$ ]]; then
  echo "Cannot verify the patch level for PHP $actual: invalid PHP_VERSION_ID" >&2
  exit 1
fi
test "$(php -r 'echo PHP_SAPI;')" = cli

if [[ -n "$floor_version" ]]; then
  IFS=. read -r major minor_number patch <<<"$floor_version"
  floor=$((major * 10000 + minor_number * 100 + patch))
  if ((10#$version_id < floor)); then
    echo "PHP $actual is below the canonical security patch floor $floor_version for $minor" >&2
    exit 1
  fi
  echo "PASS: PHP $actual meets the canonical $minor floor $floor_version"
else
  evidence="$root/docs/evidence/php-$minor-security-evidence.md"
  if [[ ! -f "$evidence" ]] || ! grep -Eq "^- \*\*Verified interpreter versions:\*\*.*\`$actual\`" "$evidence"; then
    echo "PHP $minor has no canonical floor in the pinned standard and docs/evidence/php-$minor-security-evidence.md does not record official security evidence for the exact interpreter $actual" >&2
    exit 1
  fi
  echo "PASS: PHP $actual is a stable $minor patch with no canonical floor; official evidence recorded in docs/evidence/php-$minor-security-evidence.md"
fi
