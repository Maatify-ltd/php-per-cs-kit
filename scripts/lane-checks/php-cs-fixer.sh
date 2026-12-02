#!/usr/bin/env bash
set -euo pipefail

# Lane checks for the isolated base-tool root tools/php-cs-fixer, run inside the disposable workspace after the exact
# dependency policy, platform check and audit passed for that root. It runs the RAW upstream preset @PER-CS3x0 in
# check mode (nothing is written) over this repository's own PHP and reports the constructs whose obligations the raw
# preset cannot verify. A clean result here is NOT PER-CS 3.1 conformance: see docs/implementation/PHASE4_OBLIGATION_LEDGER.md.
# Arguments: <workspace> <repository root> <lane>
# The tool's environment-check bypass is an unsupported mode (DEC-005): refuse it before any invocation of the tool.
if [[ -n "${PHP_CS_FIXER_IGNORE_ENV+set}" ]]; then
  echo 'FAIL: PHP_CS_FIXER_IGNORE_ENV is set; the unsupported-mode override is refused' >&2
  exit 1
fi
workspace="${1:?workspace}" root="${2:?repository root}" lane="${3:?lane}"
tool_version=3.95.32
cd "$root"

fingerprint() { find src tests scripts -type f \( -name '*.php' -o -name '*.sh' \) -print0 | sort -z | xargs -0 shasum -a 256 | shasum -a 256; }
before="$(fingerprint)"

installed="$(php "$workspace/vendor/bin/php-cs-fixer" --version --no-ansi 2>/dev/null | head -n1)"
case "$installed" in
  *"PHP CS Fixer $tool_version "*) printf 'Tool: %s (%s lane)\n' "$installed" "$lane" ;;
  *) echo "FAIL: unexpected base tool version: $installed" >&2; exit 1 ;;
esac

echo 'Raw @PER-CS3x0 check over src/, tests/ and scripts/*.php (check mode, nothing is written)'
status=0
PER_CS_KIT_ROOT="$root" php "$workspace/vendor/bin/php-cs-fixer" check --config="$root/scripts/php-cs-fixer-own.php" \
  --using-cache=no --diff --no-interaction --no-ansi --show-progress=none || status=$?
[[ "$before" == "$(fingerprint)" ]] || { echo 'FAIL: the check modified the checkout' >&2; exit 1; }
if [[ "$status" != 0 ]]; then
  echo "FAIL: the raw preset exited with status $status: a real violation or one of the three known false positives of the preset. No composed classification exists yet, so this fails closed." >&2
  exit 1
fi
echo 'PASS: raw @PER-CS3x0 reports no difference (this is not full PER-CS 3.1 conformance)'

echo 'Strategy B real-tool integration (class_definition, method_argument_space and the base component, DEC-008)'
php "$root/scripts/tests/integration-strategy-b.php" "$workspace/vendor/bin/php-cs-fixer"
[[ "$before" == "$(fingerprint)" ]] || { echo 'FAIL: the strategy B integration modified the checkout' >&2; exit 1; }

echo 'Phase 3 probes (16) and mixed specimens (9) through the strategy B components, the supplemental checks and the switch checker'
result="$(mktemp "${TMPDIR:-/tmp}/per-cs-kit-specimens.XXXXXXXX")"
php "$root/scripts/evidence-composed-cases.php" "$workspace/vendor/bin/php-cs-fixer" probes "$root/docs/evidence/phase-3/probes" "$result" 16
php "$root/scripts/evidence-composed-cases.php" "$workspace/vendor/bin/php-cs-fixer" mixed "$root/docs/evidence/phase-3/mixed" "$result" 9
rm -f -- "$result"
[[ "$before" == "$(fingerprint)" ]] || { echo 'FAIL: the specimen run modified the checkout' >&2; exit 1; }

echo 'Token-based report of the constructs whose obligations the raw preset cannot verify'
php "$root/scripts/report-own-source-constructs.php" "$root"
