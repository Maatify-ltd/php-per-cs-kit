#!/usr/bin/env bash
set -euo pipefail

# Lane checks for the isolated base-tool root tools/php-cs-fixer, run inside the disposable workspace after the exact
# dependency policy, platform check and audit passed for that root. It runs the composed per-cs-kit command (all eight
# required checks, nothing is written) over this repository's own PHP with the tool installed in that workspace.
# Arguments: <workspace> <repository root> <lane>
# The tool's environment-check bypass is an unsupported mode (DEC-005): refuse it before any invocation of the tool.
if [[ -n "${PHP_CS_FIXER_IGNORE_ENV+set}" ]]; then
  echo 'FAIL: PHP_CS_FIXER_IGNORE_ENV is set; the unsupported-mode override is refused' >&2
  exit 1
fi
workspace="${1:?workspace}" root="${2:?repository root}" lane="${3:?lane}"
tool_version=3.95.32
cd "$root"

fingerprint() { find bin src tests scripts -type f \( -name '*.php' -o -name '*.sh' \) -print0 | sort -z | xargs -0 shasum -a 256 | shasum -a 256; }
before="$(fingerprint)"

installed="$(php "$workspace/vendor/bin/php-cs-fixer" --version --no-ansi 2>/dev/null | head -n1)"
case "$installed" in
  *"PHP CS Fixer $tool_version "*) printf 'Tool: %s (%s lane)\n' "$installed" "$lane" ;;
  *) echo "FAIL: unexpected base tool version: $installed" >&2; exit 1 ;;
esac

# Every tracked file that is PHP source by the composed command's own predicates (a `.php` name in any letter case, a
# PHP-associated suffix, an extensionless script with a PHP `#!` line, a file that starts with a PHP opening tag, an `html`, `htm` or
# `xhtml` template with a real PHP block) must be under a
# verified root: the Phase 3 specimens are the only deliberate exception (they are inputs of the studies, some non-conforming by
# design). The guard fails closed when the tracked universe cannot be read, so a new directory or script of PHP can never be left
# out of the composed check without this step failing.
roots=(bin src tests scripts)
php "$root/scripts/find-unverified-php.php" "$root" docs/evidence/phase-3 "${roots[@]}" || {
  echo "FAIL: tracked PHP is outside the verified roots (${roots[*]}), or the tracked files cannot be inspected (see above)" >&2
  exit 1
}
echo "Composed per-cs-kit check of this repository's own PHP: ${roots[*]} (all eight required checks; nothing is written)"
status=0
php "$root/bin/per-cs-kit.php" check --tool="$workspace/vendor/bin/php-cs-fixer" "${roots[@]}" || status=$?
[[ "$before" == "$(fingerprint)" ]] || { echo 'FAIL: the check modified the checkout' >&2; exit 1; }
if [[ "$status" != 0 ]]; then
  echo "FAIL: the composed command exited with status $status (0 verified, 8 violation, 3 incomplete or unresolved, 2 error)" >&2
  exit 1
fi
echo 'PASS: the composed command verified this repository'"'"'s own PHP (all eight required checks, no finding)'

echo 'Composed command real-tool integration (outcomes, exit statuses, tree never modified)'
bash "$root/scripts/tests/integration-composed-command.sh" "$workspace/vendor/bin/php-cs-fixer"
[[ "$before" == "$(fingerprint)" ]] || { echo 'FAIL: the composed command integration modified the checkout' >&2; exit 1; }

echo 'Strategy B real-tool integration (class_definition, method_argument_space and the base component, DEC-009)'
php "$root/scripts/tests/integration-strategy-b.php" "$workspace/vendor/bin/php-cs-fixer"
[[ "$before" == "$(fingerprint)" ]] || { echo 'FAIL: the strategy B integration modified the checkout' >&2; exit 1; }

echo 'Phase 3 probes (16) and mixed specimens (9) through the strategy B components, the supplemental checks and the switch checker'
result="$(mktemp "${TMPDIR:-/tmp}/per-cs-kit-specimens.XXXXXXXX")"
php "$root/scripts/evidence-composed-cases.php" "$workspace/vendor/bin/php-cs-fixer" probes "$root/docs/evidence/phase-3/probes" "$result" 16
php "$root/scripts/evidence-composed-cases.php" "$workspace/vendor/bin/php-cs-fixer" mixed "$root/docs/evidence/phase-3/mixed" "$result" 9
rm -f -- "$result"
[[ "$before" == "$(fingerprint)" ]] || { echo 'FAIL: the specimen run modified the checkout' >&2; exit 1; }
