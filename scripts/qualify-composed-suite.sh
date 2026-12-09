#!/usr/bin/env bash
set -euo pipefail

# P5-01: the shared PER-CS conformance suite 2.0.0 of the central pin, run through the ACTUAL composed command
# (`per-cs-kit check`, installed as Route B into an isolated tool root), never through an internal lane, a stand-in or `--validate`.
#
#   qualify-composed-suite.sh <lowest|highest> [--php <php binary>] [--expect full|partial] [--evidence <file>]
#
# --expect full     (default) PHP 8.5 or newer: the runner is started with --strict and must report FULL (28 of 28).
# --expect partial  an older PHP (8.4): the runner is started without --strict and must report PARTIAL (20 of 28, the eight pipe
#                   fixtures skipped by the runner itself). That is applicable-fixture evidence, not a release qualification, and no
#                   strict run is forced and no bypass exists.
#
# The suite is the three original files of `scripts/conformance/php-per-cs/2.0.0` at central commit
# 14505abd4e3790a02c0e0830aa3bd273ebbc0e70, kept in docs/evidence/phase-5/p5-01/suite-2.0.0.tar (an archive, so that no PHP
# file outside the verified roots exists) and verified here against the Git blob ids of that commit before use. Nothing in them is
# edited. The review records come from the `review` metadata of fixtures.php (every marked case, negative controls included).
# The verification command that the runner starts is repository-owned `tools/suite-command.sh` of the scratch run: it executes the
# real `per-cs-kit check --records=<the record of the fixture present> src` unchanged, preserves its exit status and keeps its output per fixture, so that the
# complete result (diagnostics, executed checks) can be judged and not the exit status alone.
# Prerequisites: php, composer, jq, git, tar, network access to Packagist. It never uses --ignore-platform-reqs.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
lane="${1:-}"
case "$lane" in lowest | highest) shift ;; *) echo "Usage: $0 <lowest|highest> [--php <php>] [--expect full|partial] [--evidence <file>]" >&2; exit 2 ;; esac
php_bin="$(command -v php)"
expect=full
evidence=
while [[ $# -gt 0 ]]; do
  case "$1" in
    --php) php_bin="${2:?}"; shift 2 ;;
    --expect) expect="${2:?}"; shift 2 ;;
    --evidence) evidence="${2:?}"; shift 2 ;;
    *) echo "unknown argument $1" >&2; exit 2 ;;
  esac
done
case "$expect" in full | partial) ;; *) echo "unknown expectation $expect" >&2; exit 2 ;; esac
[[ -x "$php_bin" ]] || { echo "not executable: $php_bin" >&2; exit 2; }
for tool in composer jq git tar shasum; do command -v "$tool" >/dev/null || { echo "Missing prerequisite: $tool" >&2; exit 1; }; done

central_commit=14505abd4e3790a02c0e0830aa3bd273ebbc0e70
blob_id() { case "$1" in README.md) echo 3b1849f4c41fd746e6121b4e34b4c4fa8049f6c8 ;; check.php) echo 2c57168daaca5c907be396d85a85a36e8ef89e60 ;; fixtures.php) echo 648a66b8066b57d466dee60dd2e967daebd8662e ;; esac; }
work="$(mktemp -d "${TMPDIR:-/tmp}/per-cs-kit-suite.XXXXXXXX")"
work="$(cd -- "$work" && pwd -P)"
trap 'rm -rf -- "$work"' EXIT
failed=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1" >&2; failed=1; }
# The PHP under test is the first one on the path, for Composer, the runner and the command alike.
export PATH="$(dirname -- "$php_bin"):$PATH"
[[ "$(command -v php)" == "$php_bin" ]] || { echo "the requested PHP is not the first on the path" >&2; exit 2; }
# Composer from a clean slate, as scripts/verify-dependency-lane.sh and the Route B test do.
while IFS= read -r name; do unset "$name"; done < <(compgen -e | grep '^COMPOSER' || true)
mkdir -p "$work/home" "$work/cache"
export COMPOSER_HOME="$work/home" COMPOSER_CACHE_DIR="$work/cache" COMPOSER_NO_INTERACTION=1

# 1. The suite: original bytes, exact blob ids.
mkdir -p "$work/suite"
tar -xf "$root/docs/evidence/phase-5/p5-01/suite-2.0.0.tar" -C "$work/suite" --strip-components=1
for name in README.md check.php fixtures.php; do
  [[ "$(git hash-object "$work/suite/$name")" == "$(blob_id "$name")" ]] && ok "suite file $name is Git blob $(blob_id "$name") of central $central_commit" || bad "suite file $name differs from the pinned blob"
done
[[ "$failed" == 0 ]] || exit 1

# 2. The kit installed as Route B into an isolated tool root (the example manifest; only the repository entry and the unbound
#    constraint of the kit differ, as in scripts/tests/test-distribution-route-b.sh), under the policy and audit gates.
kit="$work/kit-checkout"; tool="$work/tools/per-cs-kit"; checkout="$work/checkout"
mkdir -p "$kit" "$tool/scripts" "$checkout/src" "$work/logs"
git -C "$root" ls-files -z --cached --others --exclude-standard | tar -C "$root" --null -T - -cf - | tar -C "$kit" -xf -
jq --arg kit "$kit" '.repositories = [{"type": "path", "url": $kit, "options": {"symlink": false}}] | .require["maatify/php-per-cs-kit"] = "dev-main"' \
  "$root/docs/examples/route-b-tool-root/composer.json" > "$tool/composer.json"
cp "$root/scripts/verify-dependency-policy.sh" "$tool/scripts/"
flags=(--no-interaction --no-progress --working-dir="$tool")
[[ "$lane" == lowest ]] && flags+=(--prefer-lowest)
bash "$tool/scripts/verify-dependency-policy.sh" policy >"$work/policy.log" 2>&1 && ok "$lane: the dependency policy is exact and nothing weakens it" || { bad "policy check failed"; cat "$work/policy.log" >&2; exit 1; }
composer update "${flags[@]}" >"$work/composer.log" 2>&1 && composer check-platform-reqs --working-dir="$tool" >>"$work/composer.log" 2>&1 && ok "$lane: the tool root resolved and passes the platform check (no ignored requirement)" || { bad "the tool root did not install"; cat "$work/composer.log" >&2; exit 1; }
bash "$tool/scripts/verify-dependency-policy.sh" audit >"$work/audit.log" 2>&1 && ok "$lane: valid fresh lock, installed set equals locked set, audit passed" || { bad "audit gate failed"; cat "$work/audit.log" >&2; exit 1; }
fixer_version="$(jq -r '.packages[] | select(.name == "friendsofphp/php-cs-fixer") | .version' "$tool/composer.lock")"; fixer_version="${fixer_version#v}"
if [[ "$lane" == lowest ]]; then [[ "$fixer_version" == 3.95.32 ]] && ok "lowest: php-cs-fixer $fixer_version" || { bad "lowest resolved php-cs-fixer $fixer_version, not 3.95.32"; exit 1; }
else [[ "$fixer_version" == 3.* && "$(printf '%s\n3.95.32\n' "$fixer_version" | sort -V | head -n1)" == 3.95.32 ]] && ok "highest: php-cs-fixer $fixer_version satisfies ^3.95.32" || { bad "highest resolved php-cs-fixer $fixer_version"; exit 1; }; fi
cli="$tool/vendor/bin/per-cs-kit"
[[ -f "$cli" ]] || { bad "the installed command is missing"; exit 1; }
# Nothing of the checkout of the kit is needed beyond the installed package.
rm -rf "$kit"

# 3. The disposable checkout: a conforming baseline and the review records of every marked fixture, exactly as fixtures.php states them.
printf '<?php\n\ndeclare(strict_types=1);\n\nfinal class Greeter\n{\n    public function hello(): string\n    {\n        return "hello";\n    }\n}\n' > "$checkout/src/Baseline.php"
php -r '$f = require $argv[1]; foreach ($f as $id => $x) { if (isset($x["review"])) { echo "src/per-cs-fixture-$id.php\t{$x["review"]["line"]}\t{$x["review"]["case"]}\t{$x["review"]["comment"]}\n"; } }' "$work/suite/fixtures.php" > "$checkout/records.txt"
records="$(wc -l < "$checkout/records.txt" | tr -d ' ')"
[[ "$records" == 4 ]] && ok "four review records prepared from the review metadata of the marked fixtures (negative controls included)" || { bad "unexpected number of review records: $records"; exit 1; }
cat > "$work/suite-command.sh" <<'COMMAND'
#!/usr/bin/env bash
# The verification command of the suite run: the real command, unchanged, plus a per-fixture copy of its output and status.
fixture="$(cd src && ls per-cs-fixture-*.php 2>/dev/null | head -n1 || true)"; name="${fixture:-baseline}"; name="${name%.php}"
# The records of the marked fixtures, exactly as prepared, but only the one of the fixture that is present: the command reports a record
# that matches no occurrence as Unresolved (RECORD_UNUSED), so a records file that names a file that is not there would fail the
# baseline run that the runner makes before injecting anything (finding F-P5-01-1 of the evidence).
awk -F'\t' -v target="src/$fixture" '$1 == target' records.txt > "$LOGS/$name.records"
status=0
"$KIT_CLI" check --records="$LOGS/$name.records" src >"$LOGS/$name.out" 2>"$LOGS/$name.err" || status=$?
echo "$status" > "$LOGS/$name.status"
cat "$LOGS/$name.out"
exit "$status"
COMMAND
export KIT_CLI="$cli" LOGS="$work/logs"
tree_before="$(cd "$checkout" && find . -type f -print0 | sort -z | xargs -0 shasum -a 256 | shasum -a 256)"

# 4. The runner (original, unmodified) against the real command. Rejection means exit 8 (a proven violation) only: an operational
#    Error (2) or an Unresolved result (3) is never read as a rejection of a fixture.
runner_args=("$work/suite/check.php")
[[ "$expect" == full ]] && runner_args+=(--strict)
runner_args+=("$checkout" src 8 -- bash "$work/suite-command.sh")
runner_status=0
php "${runner_args[@]}" >"$work/runner.out" 2>"$work/runner.err" || runner_status=$?
cat "$work/runner.out"; cat "$work/runner.err" >&2
if [[ "$expect" == full ]]; then
  [[ "$runner_status" == 0 ]] && grep -q '^FULL: 28 of 28 fixtures exercised through the verification command on PHP ' "$work/runner.out" && ok "$lane: the runner reports FULL, 28 of 28 exercised through the real command (--strict)" || bad "$lane: the strict run did not report FULL 28 of 28 (exit $runner_status)"
else
  [[ "$runner_status" == 0 ]] && grep -q '^PARTIAL: 20 of 28 fixtures exercised through the verification command on PHP ' "$work/runner.out" && [[ "$(grep -c '^SKIP ' "$work/runner.out")" == 8 ]] && ok "$lane: the runner reports PARTIAL, 20 of 28 exercised with eight pipe skips declared by the runner (not a qualification)" || bad "$lane: the partial run did not report PARTIAL 20 of 28 with eight skips (exit $runner_status)"
fi
tree_after="$(cd "$checkout" && find . -type f -print0 | sort -z | xargs -0 shasum -a 256 | shasum -a 256)"
[[ "$tree_before" == "$tree_after" ]] && ok "the checkout (baseline, records, sources) is byte-identical after the run: nothing was modified" || bad "the checkout changed during the run"

# 5. The complete result of every exercised fixture, not the exit status alone.
analysis_status=0
php "$root/scripts/qualify-composed-suite-analyze.php" "$work/suite/fixtures.php" "$work/logs" "$expect" > "$work/analysis.out" 2>"$work/analysis.err" || analysis_status=$?
cat "$work/analysis.out"; cat "$work/analysis.err" >&2
[[ "$analysis_status" == 0 ]] && ok "$lane: every exercised fixture has its complete expected result (checks executed, diagnostics, exit)" || bad "$lane: a fixture result is not the expected complete result"

# 5b. The displaced and supplemental obligations through the same installed command (not an internal lane): the Phase 3 paired and
#     mixed specimens of the three displaced rules and the supplemental-gap cases (scripts/qualify-composed-obligations.php).
obligations_status=0
php "$root/scripts/qualify-composed-obligations.php" "$cli" "$root/docs/evidence/phase-3" "$root/scripts/qualify-obligations-cases.php" "$work/obligations.out" >"$work/obligations.log" 2>&1 || obligations_status=$?
tail -n 40 "$work/obligations.log"
[[ "$obligations_status" == 0 ]] && ok "$lane: every obligation case has its expected complete result through the composed command" || bad "$lane: an obligation case is not the expected complete result"

# 6. The identity of the run.
if [[ -n "$evidence" ]]; then
  {
    echo "lane: $lane"
    echo "runner: php $("$php_bin" -r 'echo PHP_VERSION;') ($php_bin), expect $expect"
    echo "central commit: $central_commit; suite files: $(for n in README.md check.php fixtures.php; do printf '%s=%s ' "$n" "$(git hash-object "$work/suite/$n")"; done)"
    echo "php-cs-fixer: $fixer_version; tool lock sha256: $(shasum -a 256 < "$tool/composer.lock" | cut -d' ' -f1)"
    echo "composer: $(composer --version | head -n1)"
    echo "installed dependency graph (locked = installed): $(jq -r '[.packages[] | "\(.name) \(.version)"] | sort | join("; ")' "$tool/composer.lock")"
    echo "installed kit package: $(jq -r '.packages[] | select(.name == "maatify/php-per-cs-kit") | "\(.name) \(.version)"' "$tool/composer.lock")"
    echo "obligation cases: scripts/qualify-composed-obligations.php over docs/evidence/phase-3 probes and mixed plus scripts/qualify-obligations-cases.php, each through the installed command"
    echo "command: php check.php$([[ "$expect" == full ]] && echo ' --strict') <checkout> src 8 -- bash suite-command.sh  (suite-command.sh runs: vendor/bin/per-cs-kit check --records=<the record of the fixture present> src)"
    echo "runner result: $(tail -n1 "$work/runner.out")"
    echo "tree fingerprint before = after: $tree_before"
    cat "$work/analysis.out"
    cat "$work/obligations.out"
  } | sed 's/[[:space:]]*$//' > "$evidence"
fi
[[ "$failed" == 0 ]] || exit 1
echo "PASS: composed suite qualification ($lane, $expect)"
