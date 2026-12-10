#!/usr/bin/env bash
set -euo pipefail

# Run the CI gates locally, in CI order, on the PHP minor on PATH.
#
#   verify-local.sh [--lowest] [--without-lint]
#
# Full parity requires: PHP 8.5 (the host of every CI gate, the mutation controls and the raw own-source check together) at or
# above the canonical security floor, with mbstring/json/tokenizer/ctype, Composer 2.10+, jq, git, bash, and actionlint 1.7.12
# (https://github.com/rhysd/actionlint/releases/tag/v1.7.12). A missing prerequisite fails the run. On PHP 8.4 every gate
# that applies there runs, including the raw own-source check, but the mutation controls cannot qualify (the pipe operator does
# not parse, so the pipe mutants cannot be killed): they are not attempted and the run ends as an explicit REDUCED RUN. On PHP 8.6
# the raw own-source check cannot qualify (DEC-005) and the run ends as a REDUCED RUN too. `--without-lint` runs everything except the workflow lint and ends with exit status 3 and an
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
step 'PHP lint (bin, source and tests)'; find bin src tests scripts -iname '*.php' -print0 | sort -z | xargs -0 -n1 php -l
step 'Unit tests'; PER_CS_KIT_REQUIRE_NO_SKIPS=1 php tests/run.php | tail -n 2
step 'Own-source report controls'; bash scripts/tests/test-own-source-report.sh
step 'Own-source completeness guard controls'; bash scripts/tests/test-unverified-php-guard.sh
step 'Evidence corpus utility controls'; bash scripts/tests/test-evidence-corpus.sh
step 'Evidence cases utility controls'; bash scripts/tests/test-evidence-cases.sh
step 'Evidence self-scan controls'; bash scripts/tests/test-evidence-self-scan.sh
step 'Suite qualification evidence controls'; php scripts/tests/qualification-evidence-controls.php | tail -n 1
step 'Runner integrity (inherited overrides are ignored)'; php scripts/tests/verify-runner-ignores-overrides.php
step 'Mutation controls (switch checker)'
mutation=1 mutation_status=0
bash scripts/check-mutation-host.sh "$minor" || mutation_status=$?
case "$mutation_status" in
  0) php scripts/tests/mutation-switch-checker.php ;;
  3) mutation=0 ;;
  *) exit "$mutation_status" ;;
esac
step 'Composer validate --strict'; composer validate --strict
step 'Dependency policy (before resolution)'; bash scripts/verify-dependency-policy.sh policy
step 'Dependency lane (resolve, platform requirements, audit, PHPStan max, unit tests)'
bash scripts/verify-dependency-lane.sh "$( ((lowest)) && echo lowest || echo highest)"
own_source=1
step 'Own-source composed verification (per-cs-kit check over the maintained PHP, isolated tool root; not a Phase 5 qualification)'
host_status=0
bash scripts/check-own-source-host.sh "$minor" || host_status=$?
case "$host_status" in
  0)
    bash scripts/verify-dependency-lane.sh highest tools/php-cs-fixer
    step 'Route B distribution (isolated tool root, lowest and highest resolution)'
    bash scripts/tests/test-distribution-route-b.sh
    # The shared suite 2.0.0 and the displaced obligations through the installed command (the CI job suite-qualification): run-mode
    # --strict FULL on PHP 8.5, the applicable PARTIAL on PHP 8.4 (not a release qualification). CI runs both resolutions on 8.5 and the
    # highest on 8.4; this run uses the resolution selected by --lowest, like the dependency lane above.
    step 'Composed suite qualification (shared suite 2.0.0 through the installed command)'
    bash scripts/qualify-composed-suite.sh "$( ((lowest)) && echo lowest || echo highest)" --expect "$([[ "$minor" == 8.4 ]] && echo partial || echo full)"
    ;;
  3) own_source=0 ;;
  *) exit "$host_status" ;;
esac

if ((own_source == 0 || mutation == 0)); then
  ((own_source == 0)) && printf '\nREDUCED RUN: the own-source composed verification and the Route B install are UNQUALIFIED on PHP %s (the pinned base tool is not supported natively here; DEC-005 release gate). Run it on PHP 8.4 or 8.5; CI does the same.\n' "$minor"
  ((mutation == 0)) && printf '\nREDUCED RUN: the mutation controls are UNQUALIFIED on PHP %s (the pipe operator does not parse here, so the pipe mutants cannot be killed). Run them on PHP 8.5 or newer; CI does the same.\n' "$minor"
  printf 'Every other gate that applies on PHP %s passed. This is NOT full CI parity.\n' "$minor"
  exit 3
fi
if ((lint)); then
  printf '\nAll CI gates passed locally on PHP %s (%s dependencies).\n' "$minor" "$( ((lowest)) && echo lowest || echo highest)"
else
  printf '\nREDUCED RUN: every gate except the workflow lint passed on PHP %s. This is NOT full CI parity.\n' "$minor"
  exit 3
fi
