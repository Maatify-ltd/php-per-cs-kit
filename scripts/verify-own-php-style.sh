#!/usr/bin/env bash
set -euo pipefail

# Non-circular style check of this repository's own maintained PHP (src/ and tests/), as far as the pinned base tool
# can establish it. It never uses the kit's own checker as the judge of the kit's own source.
#
#   verify-own-php-style.sh
#
# What it does: installs the exact base tool (friendsofphp/php-cs-fixer 3.95.32, the DEC-005 trial base) into a
# disposable isolated Composer root with its own Composer home, then runs the raw upstream preset `@PER-CS3x0` in
# check mode (no file is written) over src/ and tests/ with scripts/php-cs-fixer-own.php.
#
# Exit status:
#   0  never returned: a clean raw preset does not demonstrate PER-CS 3.1 compliance while coverage is incomplete.
#   1  the raw preset reports a difference, or the tool could not be installed or run. Either it is a real violation
#      or one of the three known false positives of the preset (no_break_comment, class_definition,
#      method_argument_space); the composed classification that separates them does not exist yet, so the run fails
#      closed instead of guessing.
#   3  the raw preset reports no difference, and the verification surface is INCOMPLETE. The missing obligations are
#      printed. This is a non-success by design until the composed command (P4-02 to P4-04) provides them.
#
# Prerequisites: php, composer, network access to Packagist. The checkout is only read.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
cd "$root"
tool_version=3.95.32

for tool in php composer git; do
  command -v "$tool" >/dev/null || { echo "Missing prerequisite: $tool" >&2; exit 1; }
done

work="$(mktemp -d "${TMPDIR:-/tmp}/per-cs-kit-own-style.XXXXXXXX")"
trap 'rm -rf -- "$work"' EXIT
mkdir -p "$work/tool" "$work/home"
printf '{"require":{"friendsofphp/php-cs-fixer":"%s"},"config":{"allow-plugins":false}}\n' "$tool_version" > "$work/tool/composer.json"

fingerprint() { find src tests -type f -print0 | sort -z | xargs -0 shasum -a 256 | shasum -a 256; }
before="$(fingerprint)"

echo "== Installing php-cs-fixer $tool_version in an isolated root"
COMPOSER_HOME="$work/home" composer --working-dir="$work/tool" --no-interaction --no-progress --no-scripts --no-plugins update >"$work/composer.log" 2>&1 \
  || { cat "$work/composer.log" >&2; echo 'FAIL: the base tool could not be installed' >&2; exit 1; }
installed="$(php "$work/tool/vendor/bin/php-cs-fixer" --version --no-ansi 2>/dev/null | head -n1)"
case "$installed" in
  *"PHP CS Fixer $tool_version "*) printf 'Tool: %s\n' "$installed" ;;
  *) echo "FAIL: unexpected tool version: $installed" >&2; exit 1 ;;
esac

echo '== Raw @PER-CS3x0 check over src/ and tests/ (check mode, nothing is written)'
status=0
PER_CS_KIT_ROOT="$root" php "$work/tool/vendor/bin/php-cs-fixer" check --config="$root/scripts/php-cs-fixer-own.php" \
  --using-cache=no --diff --no-interaction --no-ansi --show-progress=none || status=$?

[[ "$before" == "$(fingerprint)" ]] || { echo 'FAIL: the check modified the checkout' >&2; exit 1; }
if [[ "$status" != 0 ]]; then
  echo "FAIL: the raw preset exited with status $status. Either a real violation or a known false positive of the preset; no classification exists yet, so this fails closed." >&2
  exit 1
fi

cat <<'REPORT'
RAW PRESET: no difference reported for src/ and tests/.
INCOMPLETE: this does not demonstrate PER-CS 3.1 compliance. Verification surface still missing (see docs/implementation/PHASE4_OBLIGATION_LEDGER.md):
  - obligations displaced by the three known false positives of the preset (no_break_comment, class_definition, method_argument_space), which the raw preset cannot separate from real violations;
  - the seven baseline false negatives (last case without termination, multi-line case condition without parentheses, `|>` spacing, anonymous-class attribute on the `new` line, two section 5 pipe cases, `yield from` with a broken array).
Exit status 3 (non-success) by design until the composed command provides them.
REPORT
exit 3
