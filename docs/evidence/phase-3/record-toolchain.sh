#!/usr/bin/env bash
set -euo pipefail

# Records the exact executables behind a Phase 3 run: the pinned tool (version, source commit, lock hash, binary hash),
# the PHP runtime, and the shell utilities the study harnesses use. Needs PHP_CS_FIXER. Prints Markdown.
fixer="${PHP_CS_FIXER:?set PHP_CS_FIXER}"
root="$(cd "$(dirname "$fixer")/../.." && pwd -P)"
sha() { if command -v sha256sum >/dev/null; then sha256sum "$1" | cut -d' ' -f1; else shasum -a 256 "$1" | cut -d' ' -f1; fi; }
echo "# Toolchain of the Phase 3 evidence runs"
echo
echo "| Item | Value |"
echo "|---|---|"
echo "| php-cs-fixer | $(php "$fixer" --version --no-ansi 2>/dev/null | head -1) |"
echo "| source commit | \`$(jq -r '.packages[] | select(.name=="friendsofphp/php-cs-fixer") | .source.reference' "$root/composer.lock")\` |"
echo "| tool root composer.lock SHA-256 | \`$(sha "$root/composer.lock")\` |"
echo "| tool binary SHA-256 | \`$(sha "$fixer")\` |"
echo "| PHP | $(php -r 'echo PHP_VERSION, " ", PHP_OS, " ", PHP_ZTS ? "ZTS" : "NTS";') |"
echo "| bash | $(bash --version | head -1) (the harnesses run under the system bash on the study host, a 3.2-compatible dialect) |"
echo "| awk | $(awk --version 2>&1 | head -1 | cut -c1-80) |"
echo "| diff | $(diff --version 2>&1 | head -1 | cut -c1-80) |"
echo "| jq | $(jq --version) |"
echo "| OS | $(uname -srm) |"
echo "| rule sets | \`@PER-CS3x0\` (effective settings of the three overridden rules: \`class_definition\` inline_constructor_arguments=false, space_before_parenthesis=true; \`method_argument_space\` after_heredoc=false; \`no_break_comment\` default) |"
echo "| suite | PER-CS conformance suite 2.0.0, central \`028ae948ee1750d7ecb212991dd70049cd42d079\`: check.php \`$(git hash-object "$(dirname "${BASH_SOURCE[0]}")/suite/check.php")\`, fixtures.php \`$(git hash-object "$(dirname "${BASH_SOURCE[0]}")/suite/fixtures.php")\` |"
