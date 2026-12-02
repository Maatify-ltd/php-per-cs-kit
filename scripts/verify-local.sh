#!/usr/bin/env bash
set -euo pipefail

# Run the CI gates locally, in CI order, on the PHP minor on PATH.
#
#   verify-local.sh [--lowest] [--without-lint]
#
# Full parity requires: PHP 8.4, 8.5 or 8.6 at or above the canonical security floor, with mbstring/json/tokenizer/ctype, Composer 2.10+, jq, git,
# bash, and actionlint 1.7.12 (https://github.com/rhysd/actionlint/releases/tag/v1.7.12). A missing prerequisite
# fails the run. `--without-lint` runs everything except the workflow lint and ends with exit status 3 and an
# explicit "REDUCED RUN" notice, so it can never be mistaken for the full gate. Exit status 0 means every CI gate
# passed.
#
# Safety: this script never modifies the checkout. The dependency lane runs in a disposable workspace with its own
# Composer home, so composer.json, composer.lock and vendor/ of the checkout are only read. It still refuses to
# start when composer.lock or vendor/ already exists, so a local resolution is never confused with the lane.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
cd "$root"
lowest=0 lint=1
for argument in "$@"; do
  case "$argument" in
    --lowest) lowest=1 ;;
    --without-lint) lint=0 ;;
    *) echo "Usage: $0 [--lowest] [--without-lint]" >&2; exit 2 ;;
  esac
done

for tool in php composer jq git; do
  command -v "$tool" >/dev/null || { echo "Missing prerequisite: $tool" >&2; exit 1; }
done
if ((lint)); then
  command -v actionlint >/dev/null || {
    echo 'Missing prerequisite: actionlint (install 1.7.12, or pass --without-lint for an explicitly reduced run)' >&2
    exit 1
  }
fi
if [[ -e composer.lock || -L composer.lock || -e vendor || -L vendor ]]; then
  echo 'Refusing to run: composer.lock or vendor/ already exists (a dangling symlink counts). Remove them yourself, or run this in a clean checkout.' >&2
  exit 1
fi

# The dependency lane runs in a disposable workspace, so this checkout is never modified and no composer.lock or
# vendor/ is created in it.
minor="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"

step() { printf '\n== %s\n' "$1"; }

if ((lint)); then
  step 'Workflow lint'; actionlint -color .github/workflows/*.yml
fi
step 'PHP floor'; bash scripts/check-php-floor.sh "$minor"
step 'PHP constraint boundaries'; bash scripts/check-php-constraint.sh
step 'Tracked disposable files'
if git ls-files | grep -E '(^|/)(composer\.lock|vendor/)|\.cache'; then echo 'disposable files are tracked' >&2; exit 1; fi
echo 'PASS: none tracked'
step 'Whitespace'; bash scripts/check-whitespace.sh
step 'Gate controls'; bash scripts/tests/test-verification-gates.sh
step 'Local script controls'; bash scripts/tests/test-local-scripts.sh
step 'Dependency lane controls'; bash scripts/tests/test-dependency-lanes.sh
step 'PHP lint (source and tests)'; find src tests scripts -iname '*.php' -print0 | sort -z | xargs -0 -n1 php -l
step 'Unit tests'; PER_CS_KIT_REQUIRE_NO_SKIPS=1 php tests/run.php | tail -n 2
step 'Own-source report controls'; bash scripts/tests/test-own-source-report.sh
step 'Evidence corpus utility controls'; bash scripts/tests/test-evidence-corpus.sh
step 'Evidence cases utility controls'; bash scripts/tests/test-evidence-cases.sh
step 'Runner integrity (inherited overrides are ignored)'; php scripts/tests/verify-runner-ignores-overrides.php
step 'Mutation controls (switch checker)'; php scripts/tests/mutation-switch-checker.php
step 'Composer validate --strict'; composer validate --strict
step 'Dependency policy (before resolution)'; bash scripts/verify-dependency-policy.sh policy
step 'Dependency lane (resolve, platform requirements, audit, PHPStan max, unit tests)'
bash scripts/verify-dependency-lane.sh "$( ((lowest)) && echo lowest || echo highest)"
own_source=1
step 'Own-source raw base-tool check (isolated tool root; not full PER-CS conformance)'
host_status=0
bash scripts/check-own-source-host.sh "$minor" || host_status=$?
case "$host_status" in
  0) bash scripts/verify-dependency-lane.sh highest tools/php-cs-fixer ;;
  3) own_source=0 ;;
  *) exit "$host_status" ;;
esac

if ((own_source == 0)); then
  printf '\nREDUCED RUN: every other gate passed on PHP %s, but the own-source raw base-tool check is UNQUALIFIED on this PHP (the pinned base tool is not supported natively here; DEC-005 release gate). Run it on PHP 8.4 or 8.5 for full parity; CI does the same. This is NOT full CI parity.\n' "$minor"
  exit 3
fi
if ((lint)); then
  printf '\nAll CI gates passed locally on PHP %s (%s dependencies).\n' "$minor" "$( ((lowest)) && echo lowest || echo highest)"
else
  printf '\nREDUCED RUN: every gate except the workflow lint passed on PHP %s. This is NOT full CI parity.\n' "$minor"
  exit 3
fi
