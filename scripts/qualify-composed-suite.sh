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
# The verification command that the runner starts is repository-owned `scripts/qualify-composed-suite-command.sh`: it executes the
# real `per-cs-kit check --records=<the record of the fixture present> src` unchanged, preserves its exit status and keeps its output per fixture, so that the
# complete result (diagnostics, executed checks) can be judged and not the exit status alone.
# Prerequisites: php, composer, jq, git, tar, network access to Packagist. It never uses --ignore-platform-reqs.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
lane="${1:-}"
case "$lane" in lowest | highest) shift ;; *) echo "Usage: $0 <lowest|highest> [--php <php>] [--expect full|partial] [--evidence <file>]" >&2; exit 2 ;; esac
php_bin="$(command -v php || true)"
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
# An earlier record at the evidence path never stands for a later attempt, and a path that is an INPUT of this run is never a record: the
# path is validated with the established result lifecycle (scripts/evidence-output.php, through scripts/evidence-output-prepare.php)
# BEFORE anything is removed. The inputs are every file the run copies (tracked and not ignored, except the recorded runs of this unit, which are its outputs) and the interpreter; a link, a directory,
# an alias or hard link of an input is refused with exit 2 and the file left untouched. From a safe path on, the earlier record is removed
# before anything else can fail, and a record is written (atomically) only by a run in which everything held. When the path cannot be
# validated at all (no PHP to do it), it is left untouched and the run is refused.
if [[ -n "$evidence" ]]; then
  guard_php="$php_bin"
  [[ -x "$guard_php" ]] || guard_php="$(command -v php || true)"
  [[ -n "$guard_php" && -x "$guard_php" ]] || { echo "the evidence path cannot be validated without a PHP; $evidence was not changed" >&2; exit 2; }
  git -C "$root" ls-files -z --cached --others --exclude-standard | "$guard_php" "$root/scripts/evidence-output-prepare.php" "$evidence" "$root" "$php_bin"
fi
case "$expect" in full | partial) ;; *) echo "unknown expectation $expect" >&2; exit 2 ;; esac
[[ -x "$php_bin" ]] || { echo "not executable: $php_bin" >&2; exit 2; }
for tool in composer jq git tar shasum; do command -v "$tool" >/dev/null || { echo "Missing prerequisite: $tool" >&2; exit 1; }; done

central_commit=14505abd4e3790a02c0e0830aa3bd273ebbc0e70
blob_id() { case "$1" in README.md) echo 3b1849f4c41fd746e6121b4e34b4c4fa8049f6c8 ;; check.php) echo 2c57168daaca5c907be396d85a85a36e8ef89e60 ;; fixtures.php) echo 648a66b8066b57d466dee60dd2e967daebd8662e ;; esac; }
work="$(mktemp -d "${TMPDIR:-/tmp}/per-cs-kit-suite.XXXXXXXX")"
work="$(cd -- "$work" && pwd -P)"
evidence_tmp=
trap 'rm -rf -- "$work" "${evidence_tmp:-}"' EXIT
failed=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1" >&2; failed=1; }
# The PHP under test is the first one on the path, for Composer, the runner and the command alike.
php_dir="$(dirname -- "$php_bin")"
export PATH="$php_dir:$PATH"
[[ "$(command -v php)" == "$php_bin" ]] || { echo "the requested PHP is not the first on the path" >&2; exit 2; }
# The interpreter must be a native stable CLI at or above the canonical security patch floor of the pinned Runtime Security Standard
# (CI Workflow Standard 7.1), established by the existing check before anything resolves or runs. A below-floor interpreter
# produces no qualification evidence; there is no opt-out.
minor="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
floor_text="$(bash "$root/scripts/check-php-floor.sh" "$minor" 2>&1)" || { echo "$floor_text" >&2; echo "FAIL: the PHP interpreter does not qualify (PHP floor check)" >&2; exit 1; }
echo "$floor_text"
ok "PHP $(php -r 'echo PHP_VERSION;') passed the PHP floor check before any resolution or execution"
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
# The identity of the tested candidate: the commit and tree it was taken from, whether the working tree differs from that commit,
# and the digest of the exact content (scripts/candidate-digest.sh; the recorded run files of this unit are excluded, so that the
# digest binds the code and not the evidence the run produces, and a reviewer recomputes it on the candidate).
candidate_commit="$(git -C "$root" rev-parse HEAD)"; candidate_tree="$(git -C "$root" rev-parse 'HEAD^{tree}')"
candidate_state="$([[ -z "$(git -C "$root" status --porcelain)" ]] && echo clean || echo 'dirty (the content digest below identifies what was tested)')"
candidate_digest="$(bash "$root/scripts/candidate-digest.sh" "$root")"
if [[ -n "${GITHUB_ACTIONS:-}" ]]; then evidence_source="CI job ${GITHUB_RUN_ID:-?} on commit ${GITHUB_SHA:-?}"; else evidence_source='local run (not CI)'; fi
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
cp "$root/scripts/qualify-composed-suite-command.sh" "$work/suite-command.sh"
export KIT_CLI="$cli" LOGS="$work/logs"
fingerprint() { (cd "$1" && find . -type f -print0 | sort -z | xargs -0 shasum -a 256 | shasum -a 256); }
tree_before="$(fingerprint "$checkout")"

# 4. The runner (original, unmodified) against the real command. Rejection means exit 8 (a proven violation) only: an operational
#    Error (2) or an Unresolved result (3) is never read as a rejection of a fixture.
runner_args=("$work/suite/check.php")
[[ "$expect" == full ]] && runner_args+=(--strict)
runner_args+=("$checkout" src 8 -- bash "$work/suite-command.sh")
# The unmodified runner mixes `printf` (the output layer) with a copy of the command output to STDOUT. When its standard output is a
# regular file it LOSES lines of its own report (reproduced on PHP 8.4.28 on Linux: five of eight SKIP lines and most PASS lines),
# so its standard output is read through a pipe, which keeps every line (finding F11-01). The line-by-line accounting below proves it.
runner_status=0
{ php "${runner_args[@]}" 2>"$work/runner.err"; echo "$?" > "$work/runner.status"; } | cat > "$work/runner.out"
runner_status="$(cat "$work/runner.status")"
cat "$work/runner.out"; cat "$work/runner.err" >&2
if [[ "$expect" == full ]]; then
  [[ "$runner_status" == 0 ]] && grep -q '^FULL: 28 of 28 fixtures exercised through the verification command on PHP ' "$work/runner.out" && ok "$lane: the runner reports FULL, 28 of 28 exercised through the real command (--strict)" || bad "$lane: the strict run did not report FULL 28 of 28 (exit $runner_status)"
else
  [[ "$runner_status" == 0 ]] && grep -q '^PARTIAL: 20 of 28 fixtures exercised through the verification command on PHP ' "$work/runner.out" && ok "$lane: the runner reports PARTIAL, 20 of 28 exercised with eight pipe skips declared by the runner (not a qualification)" || bad "$lane: the partial run did not report PARTIAL 20 of 28 with eight skips (exit $runner_status)"
fi
tree_after="$(fingerprint "$checkout")"
[[ "$tree_before" == "$tree_after" ]] && ok "the checkout (baseline, records, sources) is byte-identical after the run: nothing was modified" || bad "the checkout changed during the run (before $tree_before, after $tree_after)"

# 5. The complete result of every exercised fixture, not the exit status alone.
analysis_status=0
php "$root/scripts/qualify-composed-suite-analyze.php" "$work/suite/fixtures.php" "$work/logs" "$expect" "$work/runner.out" > "$work/analysis.out" 2>"$work/analysis.err" || analysis_status=$?
cat "$work/analysis.out"; cat "$work/analysis.err" >&2
[[ "$analysis_status" == 0 ]] && ok "$lane: every exercised fixture has its complete expected result (checks executed, diagnostics, exit)" || bad "$lane: a fixture result is not the expected complete result"

# 5b. The displaced and supplemental obligations through the same installed command (not an internal lane): the Phase 3 paired and
#     mixed specimens of the three displaced rules and the supplemental-gap cases (scripts/qualify-composed-obligations.php).
obligations_status=0
php "$root/scripts/qualify-composed-obligations.php" "$cli" "$root/docs/evidence/phase-3" "$root/scripts/qualify-obligations-cases.php" "$work/obligations.out" >"$work/obligations.log" 2>&1 || obligations_status=$?
tail -n 40 "$work/obligations.log"
[[ "$obligations_status" == 0 ]] && ok "$lane: every obligation case has its expected complete result through the composed command" || bad "$lane: an obligation case is not the expected complete result"

# 6. The identity of the run, written only when everything above held and atomically (a temporary file next to the evidence path, moved
#    into place only when every part was produced: a failed run, an early exit or a failed producer leaves no record that could pass for a
#    result, and the path was already cleared at the start).
if [[ -n "$evidence" && "$failed" == 0 ]]; then
  composer_version="$(composer --version 2>/dev/null | sed -n 1p)"
  composer_policy="$(composer config policy --working-dir="$tool" --json 2>/dev/null | tr -d '\n ')"
  lock_sha="$(shasum -a 256 < "$tool/composer.lock" | cut -d' ' -f1)"
  manifest_sha="$(shasum -a 256 < "$tool/composer.json" | cut -d' ' -f1)"
  dependency_graph="$(jq -r '[.packages[] | "\(.name) \(.version)"] | sort | join("; ")' "$tool/composer.lock")"
  kit_package="$(jq -r '.packages[] | select(.name == "maatify/php-per-cs-kit") | "\(.name) \(.version)"' "$tool/composer.lock")"
  php_version="$("$php_bin" -r 'echo PHP_VERSION;')"
  short_open_tag="$("$php_bin" -r 'echo ini_get("short_open_tag") === "" ? "Off" : ini_get("short_open_tag");')"
  suite_blobs="$(for n in README.md check.php fixtures.php; do printf '%s=%s ' "$n" "$(git hash-object "$work/suite/$n")"; done)"
  runner_line="$(tail -n1 "$work/runner.out")"
  for value in "$composer_version" "$composer_policy" "$lock_sha" "$manifest_sha" "$dependency_graph" "$kit_package" "$php_version" "$short_open_tag" "$suite_blobs" "$runner_line"; do
    [[ -n "$value" ]] || { echo "FAIL: a part of the run record could not be produced; no record is written" >&2; exit 1; }
  done
  evidence_tmp="$(mktemp "${evidence}.XXXXXX")"
  {
    echo "evidence source: $evidence_source"
    echo "candidate: commit $candidate_commit, tree $candidate_tree, working tree $candidate_state"
    echo "candidate content digest (scripts/candidate-digest.sh, without docs/evidence/phase-5/p5-01/run-*.txt): $candidate_digest"
    echo "lane: $lane"
    echo "host: $(uname -srm); php $php_version ($php_bin), short_open_tag $short_open_tag; runner mode: $expect"
    echo "PHP floor check: $(tr '\n' ' ' <<<"$floor_text")"
    echo "central commit: $central_commit; suite files: $suite_blobs"
    echo "php-cs-fixer: $fixer_version; tool lock sha256: $lock_sha; tool composer.json sha256: $manifest_sha"
    echo "composer: $composer_version; effective policy: $composer_policy"
    echo "installed dependency graph (locked = installed): $dependency_graph"
    echo "installed kit package: $kit_package"
    echo "obligation cases: scripts/qualify-composed-obligations.php over docs/evidence/phase-3 probes and mixed plus scripts/qualify-obligations-cases.php, each through the installed command"
    echo "command: php check.php$([[ "$expect" == full ]] && echo ' --strict') <checkout> src 8 -- bash suite-command.sh  (suite-command.sh runs: vendor/bin/per-cs-kit check --records=<the record of the fixture present> src, and proves per invocation that the checkout and the record are byte-identical)"
    echo "runner result: $runner_line"
    echo "checkout fingerprint before: $tree_before; after: $tree_after"
    cat "$work/analysis.out"
    cat "$work/obligations.out"
  } | sed 's/[[:space:]]*$//' > "$evidence_tmp"
  mv -f -- "$evidence_tmp" "$evidence"
  evidence_tmp=
fi
[[ "$failed" == 0 ]] || exit 1
echo "PASS: composed suite qualification ($lane, $expect)"
