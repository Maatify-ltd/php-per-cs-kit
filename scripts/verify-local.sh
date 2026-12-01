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
# Safety: composer.lock and vendor/ are disposable. If either already exists, this script refuses to start and
# changes nothing, so developer state is never deleted. It removes only the files this run created.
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

created=1
manifest_backup="$(mktemp "${TMPDIR:-/tmp}/php-per-cs-kit-composer.XXXXXXXX")"
cp composer.json "$manifest_backup"
# Remove only what this run created and restore composer.json, which the highest-dependency lane edits temporarily.
trap '((created)) && rm -rf -- "$root/composer.lock" "$root/vendor"; cp "$manifest_backup" "$root/composer.json"; rm -f "$manifest_backup"' EXIT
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
step 'Composer validate --strict'; composer validate --strict
step 'Dependency policy (before resolution)'; bash scripts/verify-dependency-policy.sh policy
step 'Resolve'
flags=(--prefer-stable --no-progress)
if ((lowest)); then
  flags+=(--prefer-lowest) # against the declared technical minimum platform (config.platform.php)
else
  composer config --unset platform.php # the effective actual PHP platform; composer.json is restored on exit
fi
composer update "${flags[@]}"
step 'Platform requirements'; composer check-platform-reqs
step 'Dependency audit'; bash scripts/verify-dependency-policy.sh audit

if ((lint)); then
  printf '\nAll CI gates passed locally on PHP %s (%s dependencies).\n' "$minor" "$( ((lowest)) && echo lowest || echo highest)"
else
  printf '\nREDUCED RUN: every gate except the workflow lint passed on PHP %s. This is NOT full CI parity.\n' "$minor"
  exit 3
fi
