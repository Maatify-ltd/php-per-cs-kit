#!/usr/bin/env bash
set -euo pipefail

# Route B of DEC-005 for real (P4-04): the kit installed into an isolated tool root of a scratch project, at the lowest and at
# the highest resolution of its dependencies, then run on that project.
#
#   test-distribution-route-b.sh [lowest|highest ...]     (default: lowest highest)
#
# For each lane: the example manifest docs/examples/route-b-tool-root/composer.json (only its repository entry is replaced by
# a copy of this working tree), `composer update` under the manifest's fail-closed policy, `composer check-platform-reqs`
# on the real interpreter, then the installed command on the project. Assertions: the project's composer.json, composer.lock
# and sources are byte-identical afterwards; the command works after the source checkout, the installed tests, scripts and
# docs are deleted (no dependency on a checkout, on test files or on a global tool); the exit statuses are 0 and 8; the
# installed php-cs-fixer satisfies ^3.95.32 (exactly 3.95.32 at the lowest resolution). Prerequisites: php, composer, jq,
# network access to Packagist. It never uses --ignore-platform-reqs.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)"
work="$(mktemp -d "${TMPDIR:-/tmp}/per-cs-kit-route-b.XXXXXXXX")"
trap 'rm -rf -- "$work"' EXIT
failed=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1" >&2; failed=1; }
command -v composer >/dev/null && command -v jq >/dev/null || { echo 'composer and jq are required' >&2; exit 1; }
lanes=("$@"); [[ ${#lanes[@]} -gt 0 ]] || lanes=(lowest highest)
fingerprint() { (cd "$1" && find . -path ./tools -prune -o -type f -print0 | sort -z | xargs -0 shasum -a 256 | shasum -a 256); }

for lane in "${lanes[@]}"; do
  case "$lane" in lowest | highest) ;; *) echo "unknown lane $lane" >&2; exit 2 ;; esac
  dir="$work/$lane"; kit="$dir/kit-checkout"; project="$dir/project"
  mkdir -p "$kit" "$project/src" "$project/tools/per-cs-kit"
  # A copy of the working tree (tracked and untracked, ignored files excluded), standing for the published package.
  git -C "$root" ls-files -z --cached --others --exclude-standard | tar -C "$root" --null -T - -cf - | tar -C "$kit" -xf -
  printf '{\n  "name": "example/project",\n  "require": {\n    "php": ">=8.2"\n  }\n}\n' > "$project/composer.json"
  printf '<?php\n\ndeclare(strict_types=1);\n\nfinal class Greeter\n{\n    public function hello(): string\n    {\n        return "hello";\n    }\n}\n' > "$project/src/Greeter.php"
  jq --arg kit "$kit" '.repositories = [{"type": "path", "url": $kit, "options": {"symlink": false}}]' \
    "$root/docs/examples/route-b-tool-root/composer.json" > "$project/tools/per-cs-kit/composer.json"
  flags=(--no-interaction --no-progress --working-dir="$project/tools/per-cs-kit")
  [[ "$lane" == lowest ]] && flags+=(--prefer-lowest)
  if composer update "${flags[@]}" >"$dir/composer.log" 2>&1 && composer check-platform-reqs --working-dir="$project/tools/per-cs-kit" >>"$dir/composer.log" 2>&1; then
    ok "$lane: the isolated tool root resolved under the policy and passes the platform check on this interpreter"
  else
    bad "$lane: the tool root did not install"; cat "$dir/composer.log" >&2; continue
  fi
  fixer="$(jq -r '.packages[] | select(.name == "friendsofphp/php-cs-fixer") | .version' "$project/tools/per-cs-kit/composer.lock")"
  fixer="${fixer#v}"
  if [[ "$lane" == lowest ]]; then [[ "$fixer" == 3.95.32 ]] && ok "lowest: php-cs-fixer $fixer" || bad "lowest resolved php-cs-fixer $fixer, not 3.95.32"
  else [[ "$fixer" == 3.* && "$(printf '%s\n3.95.32\n' "$fixer" | sort -V | head -n1)" == 3.95.32 ]] && ok "highest: php-cs-fixer $fixer satisfies ^3.95.32" || bad "highest resolved php-cs-fixer $fixer"; fi

  # No dependency on the checkout, on installed test files, scripts, docs or a global tool.
  rm -rf "$kit"
  installed="$project/tools/per-cs-kit/vendor/maatify/php-per-cs-kit"
  rm -rf "$installed/tests" "$installed/scripts" "$installed/docs"
  before="$(fingerprint "$project")"
  status=0
  (cd "$project" && tools/per-cs-kit/vendor/bin/per-cs-kit check src) >"$dir/good.out" 2>"$dir/good.err" || status=$?
  [[ "$status" == 0 ]] && grep -q 'required checks executed: 8 of 8' "$dir/good.out" && ok "$lane: the installed command accepts the project with all eight required checks" \
    || { bad "$lane: the installed command exited $status"; cat "$dir/good.out" "$dir/good.err" >&2; }
  printf '<?php\n$a=1;\n' > "$project/src/Bad.php"
  status=0
  (cd "$project" && tools/per-cs-kit/vendor/bin/per-cs-kit check src) >"$dir/bad.out" 2>"$dir/bad.err" || status=$?
  [[ "$status" == 8 ]] && grep -q 'VIOLATION STRATEGY_B_BASE_RULE_DIFFERENCE src/Bad.php' "$dir/bad.out" && ok "$lane: a violating file is exit 8" \
    || { bad "$lane: the violating project exited $status"; cat "$dir/bad.out" "$dir/bad.err" >&2; }
  rm -f "$project/src/Bad.php"
  [[ "$before" == "$(fingerprint "$project")" ]] && ok "$lane: the project's manifest, lock and sources are byte-identical after the runs" || bad "$lane: the project changed"
done

[[ "$failed" == 0 ]] || exit 1
echo 'PASS: Route B distribution'
