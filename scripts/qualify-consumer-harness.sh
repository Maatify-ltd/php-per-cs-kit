#!/usr/bin/env bash
set -euo pipefail

# P5-03: the independent external Consumer Harness. The kit is consumed the way DEC-005 Route B says a consumer consumes it: a REAL
# consumer project (a read-only copy of an existing library, with its own composer.json, composer.lock and sources) gets an isolated tool
# root next to it (tools/per-cs-kit, normal dependency policy and audit gates, a fresh lock, `composer check-platform-reqs` on the real
# interpreter, no ignored requirement), and the installed `per-cs-kit check` is then run over it. Nothing resolves the consumer's own
# dependencies and nothing of the consumer changes.
#
#   qualify-consumer-harness.sh <lowest|highest> [--php <php binary>] [--evidence <file>] <consumer directory>...
#
# Per consumer, through the installed command only (never an internal lane, never `--validate`):
#   1. the consumer's own source (`src`) is checked and the actual result is recorded as observed: a coherent report (a RESULT line that
#      agrees with the exit status and the finding lines, all eight checks executed or the incomplete accounting), the tree unchanged. It is
#      an observation of the real consumer, not a claim that the consumer conforms;
#   2. a conforming source placed in the consumer's own tree is ACCEPTED (exit 0, one file captured and examined, 8 of 8 checks);
#   3. a nonconforming source placed there is rejected for the expected cause (exit 8, the VIOLATION SWITCH_FALLTHROUGH_UNDOCUMENTED about
#      that file, 8 of 8 checks);
#   4. after the probe files are removed the consumer's manifest, lock and sources (names and bytes) equal the baseline taken before the
#      tool was installed, and the original consumer directory is byte-identical to its state before the run.
# Route A is not exercised: none of the studied consumers establishes the exact fail-closed policy that Route A requires (Phase 2).
# Prerequisites: php, composer, jq, git, tar, shasum, network access to Packagist. It never uses --ignore-platform-reqs.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"
lane="${1:-}"
case "$lane" in lowest | highest) shift ;; *) echo "Usage: $0 <lowest|highest> [--php <php>] [--evidence <file>] <consumer>..." >&2; exit 2 ;; esac
php_bin="$(command -v php || true)"
evidence=
consumers=()
while [[ $# -gt 0 ]]; do
  case "$1" in
    --php) php_bin="${2:?}"; shift 2 ;;
    --evidence) evidence="${2:?}"; shift 2 ;;
    -*) echo "unknown argument $1" >&2; exit 2 ;;
    *) consumers+=("$1"); shift ;;
  esac
done
# The evidence path is judged as an output before anything is removed (scripts/evidence-output.php); the consumers are inputs too.
if [[ -n "$evidence" ]]; then
  guard_php="$php_bin"
  [[ -x "$guard_php" ]] || guard_php="$(command -v php || true)"
  [[ -n "$guard_php" && -x "$guard_php" ]] || { echo "the evidence path cannot be validated without a PHP; $evidence was not changed" >&2; exit 2; }
  git -C "$root" ls-files -z --cached --others --exclude-standard | "$guard_php" "$root/scripts/evidence-output-prepare.php" "$evidence" "$root" "$php_bin" "${consumers[@]}"
fi
[[ ${#consumers[@]} -gt 0 ]] || { echo "no consumer given" >&2; exit 2; }
[[ -x "$php_bin" ]] || { echo "not executable: $php_bin" >&2; exit 2; }
for tool in composer jq git tar shasum; do command -v "$tool" >/dev/null || { echo "Missing prerequisite: $tool" >&2; exit 1; }; done
for consumer in "${consumers[@]}"; do
  [[ -d "$consumer" && -f "$consumer/composer.json" && -f "$consumer/composer.lock" && -d "$consumer/src" ]] || { echo "not a consumer with composer.json, composer.lock and src: $consumer" >&2; exit 2; }
done

work="$(mktemp -d "${TMPDIR:-/tmp}/per-cs-kit-consumers.XXXXXXXX")"
work="$(cd -- "$work" && pwd -P)"
evidence_tmp=
trap 'rm -rf -- "$work" "${evidence_tmp:-}"' EXIT
failed=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1" >&2; failed=1; }
php_dir="$(dirname -- "$php_bin")"
export PATH="$php_dir:$PATH"
[[ "$(command -v php)" == "$php_bin" ]] || { echo "the requested PHP is not the first on the path" >&2; exit 2; }
minor="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
floor_text="$(bash "$root/scripts/check-php-floor.sh" "$minor" 2>&1)" || { echo "$floor_text" >&2; echo "FAIL: the PHP interpreter does not qualify (PHP floor check)" >&2; exit 1; }
echo "$floor_text"
ok "PHP $(php -r 'echo PHP_VERSION;') passed the PHP floor check before any resolution or execution"
while IFS= read -r name; do unset "$name"; done < <(compgen -e | grep '^COMPOSER' || true)
mkdir -p "$work/home" "$work/cache"
export COMPOSER_HOME="$work/home" COMPOSER_CACHE_DIR="$work/cache" COMPOSER_NO_INTERACTION=1

# The names and bytes of every file of a consumer tree; the isolated tool root and the probe directory are not part of the consumer.
listing() { (cd "$1" && [[ -n "$(find . \( -path ./tools -o -path ./per-cs-kit-probe \) -prune -o -type f -print -quit)" ]] && find . \( -path ./tools -o -path ./per-cs-kit-probe \) -prune -o -type f -print0 | sort -z | xargs -0 shasum -a 256); }
fingerprint() { local l; l="$(listing "$1")" || return 1; [[ -n "$l" ]] || return 1; printf '%s\n' "$l" | shasum -a 256 | cut -d' ' -f1; }
# What the original consumer directories look like on disk, before anything runs (names and bytes of the consumer files, never vendor or .git).
original_listing() { (cd "$1" && find . \( -path ./vendor -o -path ./.git -o -path ./node_modules -o -path ./tools \) -prune -o -type f -print0 | sort -z | xargs -0 shasum -a 256 | shasum -a 256 | cut -d' ' -f1); }
declare -a before_originals=()
for i in "${!consumers[@]}"; do before_originals[i]="$(original_listing "${consumers[i]}")"; done

# The kit: a copy of the working tree stands for the published package; the example manifest of Route B is the tool root manifest.
kit="$work/kit-checkout"; mkdir -p "$kit"
git -C "$root" ls-files -z --cached --others --exclude-standard | tar -C "$root" --null -T - -cf - | tar -C "$kit" -xf -
candidate_commit="$(git -C "$root" rev-parse HEAD)"; candidate_tree="$(git -C "$root" rev-parse 'HEAD^{tree}')"
candidate_state="$([[ -z "$(git -C "$root" status --porcelain)" ]] && echo clean || echo 'dirty')"
if [[ -n "${GITHUB_ACTIONS:-}" ]]; then evidence_source="CI job ${GITHUB_RUN_ID:-?} on commit ${GITHUB_SHA:-?}"; else evidence_source='local run (not CI)'; fi

probe_ok='<?php

declare(strict_types=1);

final class Greeter
{
    public function hello(): string
    {
        return "hello";
    }
}
'
probe_bad='<?php

declare(strict_types=1);

function pick(int $a): void
{
    switch ($a) {
        case 1:
            echo "x";
        case 2:
            break;
    }
}
'
records=()
for i in "${!consumers[@]}"; do
  consumer="${consumers[i]}"; name="$(basename -- "$consumer")"
  project="$work/$name/project"; tool="$project/tools/per-cs-kit"; log="$work/$name"
  mkdir -p "$project" "$log"
  echo "== consumer $name ($lane)"
  # A read-only copy of the consumer's files: the real directory is never the working tree of anything.
  (cd "$consumer" && find . \( -path ./vendor -o -path ./.git -o -path ./node_modules -o -path ./tools \) -prune -o -type f -print0 | tar --null -T - -cf -) | tar -C "$project" -xf -
  [[ -f "$project/composer.json" && -f "$project/composer.lock" ]] || { bad "$name: the copy has no manifest or lock"; continue; }
  baseline="$(fingerprint "$project")" || { bad "$name: the baseline cannot be taken"; continue; }
  manifest_sha="$(shasum -a 256 < "$project/composer.json" | cut -d' ' -f1)"; lock_sha="$(shasum -a 256 < "$project/composer.lock" | cut -d' ' -f1)"
  src_files="$(find "$project/src" -name '*.php' | wc -l | tr -d ' ')"
  consumer_php="$(jq -r '.require.php // "-"' "$project/composer.json")"; consumer_platform="$(jq -r '.config.platform.php // "-"' "$project/composer.json")"
  mkdir -p "$tool/scripts"
  jq --arg kit "$kit" '.repositories = [{"type": "path", "url": $kit, "options": {"symlink": false}}] | .require["maatify/php-per-cs-kit"] = "dev-main"' \
    "$root/docs/examples/route-b-tool-root/composer.json" > "$tool/composer.json"
  cp "$root/scripts/verify-dependency-policy.sh" "$tool/scripts/"
  flags=(--no-interaction --no-progress --working-dir="$tool")
  [[ "$lane" == lowest ]] && flags+=(--prefer-lowest)
  bash "$tool/scripts/verify-dependency-policy.sh" policy >"$log/policy.log" 2>&1 && ok "$name: the tool root's dependency policy is exact and nothing weakens it" || { bad "$name: policy check failed"; cat "$log/policy.log" >&2; continue; }
  if composer update "${flags[@]}" >"$log/composer.log" 2>&1 && composer check-platform-reqs --working-dir="$tool" >>"$log/composer.log" 2>&1; then ok "$name: the isolated tool root resolved and passes the platform check on this interpreter (no ignored requirement)"; else bad "$name: the tool root did not install"; cat "$log/composer.log" >&2; continue; fi
  bash "$tool/scripts/verify-dependency-policy.sh" audit >"$log/audit.log" 2>&1 && ok "$name: valid fresh lock, installed set equals locked set, audit passed" || { bad "$name: audit gate failed"; cat "$log/audit.log" >&2; continue; }
  fixer="$(jq -r '.packages[] | select(.name == "friendsofphp/php-cs-fixer") | .version' "$tool/composer.lock")"; fixer="${fixer#v}"
  if [[ "$lane" == lowest ]]; then [[ "$fixer" == 3.95.32 ]] || { bad "$name: lowest resolved php-cs-fixer $fixer, not 3.95.32"; continue; }
  else [[ "$fixer" == 3.* && "$(printf '%s\n3.95.32\n' "$fixer" | sort -V | head -n1)" == 3.95.32 ]] || { bad "$name: highest resolved php-cs-fixer $fixer"; continue; }; fi
  cli="$tool/vendor/bin/per-cs-kit"
  [[ -f "$cli" ]] || { bad "$name: the installed command is missing"; continue; }
  [[ "$(fingerprint "$project")" == "$baseline" ]] && ok "$name: the consumer's manifest, lock and sources are byte-identical after the tool installation" || { bad "$name: the tool installation changed the consumer"; continue; }

  # 1. The consumer's own source, as observed.
  own_status=0; (cd "$project" && "$cli" check src) >"$log/own.out" 2>"$log/own.err" || own_status=$?
  own_result="$(grep -E '^RESULT [A-Z]+ exit=[0-9]+ diagnostics=[0-9]+$' "$log/own.out" | head -n1 | sed 's/^RESULT //' || true)"
  own_findings="$(grep -cE '^(ERROR|VIOLATION|UNRESOLVED) ' "$log/own.out" || true)"
  own_captured="$(sed -n 's/^php files captured: //p' "$log/own.out")"; own_examined="$(sed -n 's/^php files examined: //p' "$log/own.out")"; own_checks="$(sed -n 's/^required checks executed: //p' "$log/own.out")"
  own_diag="$(sed -n 's/^RESULT .* diagnostics=\([0-9]*\)$/\1/p' "$log/own.out")"
  own_codes="$(grep -E '^(ERROR|VIOLATION|UNRESOLVED) ' "$log/own.out" | awk '{print $1 ":" $2}' | sort | uniq -c | sort -rn | awk '{printf "%s%s x%s", (NR>1?", ":""), $2, $1}' || true)"
  if [[ -n "$own_result" && "$own_result" == *"exit=$own_status "* && "$own_diag" == "$own_findings" && "$own_captured" == "$src_files" && "$own_examined" == "$src_files" && ! -s "$log/own.err" ]]; then
    ok "$name: own source observed through the installed command: RESULT ${own_result%% *} (exit $own_status), $own_captured of $src_files PHP files captured and examined, $own_checks, $own_findings finding(s)${own_codes:+ [$own_codes]}"
  else bad "$name: the report of the consumer's own source is not coherent (result '$own_result', status $own_status, findings $own_findings, captured '$own_captured', examined '$own_examined', files $src_files, standard error $(wc -c < "$log/own.err" | tr -d ' ') bytes)"; fi
  [[ "$own_checks" == "8 of 8" ]] || bad "$name: the consumer's own source did not execute all eight checks ($own_checks)"

  # 2 and 3. The conforming and the nonconforming probe, placed in the consumer's own tree.
  mkdir -p "$project/per-cs-kit-probe/ok" "$project/per-cs-kit-probe/bad"
  printf '%s' "$probe_ok" > "$project/per-cs-kit-probe/ok/Greeter.php"; printf '%s' "$probe_bad" > "$project/per-cs-kit-probe/bad/Pick.php"
  ok_status=0; (cd "$project" && "$cli" check per-cs-kit-probe/ok) >"$log/ok.out" 2>"$log/ok.err" || ok_status=$?
  if [[ "$ok_status" == 0 && ! -s "$log/ok.err" ]] && grep -qx 'php files captured: 1' "$log/ok.out" && grep -qx 'php files examined: 1' "$log/ok.out" && grep -qx 'required checks executed: 8 of 8' "$log/ok.out" && grep -qx 'RESULT ACCEPTED exit=0 diagnostics=0' "$log/ok.out"; then
    ok "$name: a conforming source in the consumer tree is ACCEPTED (exit 0, 1 file captured and examined, 8 of 8 checks)"
  else bad "$name: the conforming probe was not ACCEPTED as expected (exit $ok_status)"; cat "$log/ok.out" >&2; fi
  bad_status=0; (cd "$project" && "$cli" check per-cs-kit-probe/bad) >"$log/bad.out" 2>"$log/bad.err" || bad_status=$?
  if [[ "$bad_status" == 8 && ! -s "$log/bad.err" ]] && grep -qx 'php files captured: 1' "$log/bad.out" && grep -qx 'php files examined: 1' "$log/bad.out" && grep -qx 'required checks executed: 8 of 8' "$log/bad.out" \
    && grep -qE '^VIOLATION SWITCH_FALLTHROUGH_UNDOCUMENTED per-cs-kit-probe/bad/Pick\.php:[0-9]+ ' "$log/bad.out" && grep -qx 'RESULT VIOLATION exit=8 diagnostics=1' "$log/bad.out"; then
    ok "$name: a nonconforming source in the consumer tree is rejected for the expected cause (exit 8, VIOLATION SWITCH_FALLTHROUGH_UNDOCUMENTED about that file)"
  else bad "$name: the nonconforming probe was not rejected for the expected cause (exit $bad_status)"; cat "$log/bad.out" >&2; fi

  # 4. Nothing of the consumer changed.
  rm -rf "$project/per-cs-kit-probe"
  [[ "$(fingerprint "$project")" == "$baseline" ]] && ok "$name: after the probes the consumer's manifest, lock and sources are byte-identical to the baseline" || bad "$name: the consumer differs from its baseline"
  [[ "$(shasum -a 256 < "$project/composer.json" | cut -d' ' -f1)" == "$manifest_sha" && "$(shasum -a 256 < "$project/composer.lock" | cut -d' ' -f1)" == "$lock_sha" ]] || bad "$name: manifest or lock changed"
  records+=("consumer $name: composer.json sha256 $manifest_sha, composer.lock sha256 $lock_sha, require.php $consumer_php, config.platform.php $consumer_platform, $src_files PHP files in src; tool root: php-cs-fixer $fixer, lock sha256 $(shasum -a 256 < "$tool/composer.lock" | cut -d' ' -f1), $(jq -r '.packages[] | select(.name == "maatify/php-per-cs-kit") | "\(.name) \(.version)"' "$tool/composer.lock"); own source: RESULT ${own_result:-?}, $own_captured captured, $own_examined examined, $own_checks${own_codes:+, findings [$own_codes]}; conforming probe ACCEPTED exit 0; nonconforming probe VIOLATION SWITCH_FALLTHROUGH_UNDOCUMENTED exit 8; consumer unchanged: yes")
done

# The original consumer directories were never touched.
for i in "${!consumers[@]}"; do
  [[ "$(original_listing "${consumers[i]}")" == "${before_originals[i]}" ]] && ok "$(basename -- "${consumers[i]}"): the original consumer directory is byte-identical to its state before the run" || bad "$(basename -- "${consumers[i]}"): the original consumer directory changed"
done
if [[ -n "$evidence" && "$failed" == 0 ]]; then
  [[ ${#records[@]} == "${#consumers[@]}" ]] || { echo "FAIL: a consumer record is missing; no record is written" >&2; exit 1; }
  composer_version="$(composer --version 2>/dev/null | sed -n 1p)"
  evidence_tmp="$(mktemp "${evidence}.XXXXXX")"
  {
    echo "evidence source: $evidence_source"
    echo "candidate: commit $candidate_commit, tree $candidate_tree, working tree $candidate_state"
    echo "lane: $lane"
    echo "host: $(uname -srm); php $(php -r 'echo PHP_VERSION;') ($php_bin)"
    echo "PHP floor check: $(tr '\n' ' ' <<<"$floor_text")"
    echo "composer: $composer_version"
    echo "route: B (isolated tool root tools/per-cs-kit inside a copy of each consumer; no consumer dependency was resolved; Route A not exercised)"
    printf '%s\n' "${records[@]}"
  } | sed 's/[[:space:]]*$//' > "$evidence_tmp"
  mv -f -- "$evidence_tmp" "$evidence"
  evidence_tmp=
fi
[[ "$failed" == 0 ]] || exit 1
echo "PASS: external consumer harness ($lane, ${#consumers[@]} consumers)"
