#!/usr/bin/env bash
set -euo pipefail

# Runs the php-rate-limiter delta checker (same lineage as php-return-target's) over the checker's own fixtures:
# valid/*.php.txt must exit 0 and invalid/*.php.txt must exit 1. Each fixture is copied to a temporary .php file.
#   run-delta-fixtures.sh <donors directory>
donors="$1"; d="$donors/php-rate-limiter"
tmp="$(mktemp -d "${TMPDIR:-/tmp}/p3-delta.XXXXXXXX")"; trap 'rm -rf -- "$tmp"' EXIT
pass=0; fail=0
printf 'fixture\texpected_exit\tactual_exit\tresult\n'
for kind in valid invalid; do
  for f in "$d/tests/Fixtures/PerCs31Delta/$kind/"*.php.txt; do
    cp "$f" "$tmp/case.php"; st=0
    php "$d/scripts/ci/check-per-cs-31-delta.php" "$tmp/case.php" >/dev/null 2>&1 || st=$?
    want=0; [[ "$kind" == invalid ]] && want=1
    if [[ "$st" == "$want" ]]; then r=PASS; pass=$((pass + 1)); else r=FAIL; fail=$((fail + 1)); fi
    printf '%s/%s\t%s\t%s\t%s\n' "$kind" "$(basename "$f" .php.txt)" "$want" "$st" "$r"
  done
done
printf 'total\t-\t-\t%d PASS %d FAIL\n' "$pass" "$fail"
