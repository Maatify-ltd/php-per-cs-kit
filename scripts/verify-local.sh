#!/usr/bin/env bash
set -euo pipefail

# Run every CI gate locally, in CI order, on the PHP minor on PATH. Prerequisites: PHP 8.4.28+ (or 8.5.13+),
# Composer 2.10+, jq, git, bash; optionally actionlint for the workflow lint (skipped with a notice when absent).
# The dependency lock file is disposable and never committed; this script removes it again on exit.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
cd "$root"
minor="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
lowest=0
[[ "${1:-}" == --lowest ]] && lowest=1
trap 'rm -rf -- "$root/composer.lock" "$root/vendor"' EXIT

step() { printf '\n== %s\n' "$1"; }

step 'Workflow lint'
if command -v actionlint >/dev/null; then actionlint -color .github/workflows/*.yml; else echo 'SKIPPED: actionlint is not installed (CI runs it)'; fi
step 'PHP floor'; bash scripts/check-php-floor.sh "$minor"
step 'PHP constraint boundaries'; bash scripts/check-php-constraint.sh
step 'Tracked disposable files'
if git ls-files | grep -E '(^|/)(composer\.lock|vendor/)|\.cache'; then echo 'disposable files are tracked' >&2; exit 1; fi
echo 'PASS: none tracked'
step 'Whitespace'; bash scripts/check-whitespace.sh
step 'Gate controls'; bash scripts/tests/test-verification-gates.sh
step 'Composer validate --strict'; composer validate --strict
step 'Dependency policy (before resolution)'; bash scripts/verify-dependency-policy.sh policy
step 'Resolve'
flags=(--prefer-stable --no-progress)
((lowest)) && flags+=(--prefer-lowest)
composer update "${flags[@]}"
step 'Platform requirements'; composer check-platform-reqs
step 'Dependency audit'; bash scripts/verify-dependency-policy.sh audit
printf '\nAll local gates passed on PHP %s (%s dependencies).\n' "$minor" "$( ((lowest)) && echo lowest || echo highest)"
