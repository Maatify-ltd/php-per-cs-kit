#!/usr/bin/env bash
# Runs INSIDE a kit-study container. Real installs and real tool execution, with no ignore-platform switch.
# Mounts: /ro = consumer directory (read-only), /spec = kit specimen (read-only), /study = this directory (read-only),
# /kit = this repository (read-only, for the pinned dependency-policy gate), /out = results (read-write).
# Usage: real-install-inner.sh <consumer id>
set -uo pipefail
cid="$1"
w=/w; mkdir -p "$w" /out/logs
export COMPOSER_HOME=/tmp/ch COMPOSER_CACHE_DIR=/cache COMPOSER_ROOT_VERSION=1.0.0 COMPOSER_NO_INTERACTION=1
cflags=(--no-scripts --no-plugins --no-progress --no-ansi)
policy="$(jq -c .config.policy /kit/composer.json)"
rec() { printf '%s\t%s\t%s\t%s\t%s\n' "$cid" "$PHP_VERSION" "$1" "$2" "${3:--}" >> /out/results-real-install.tsv; }
logf() { echo "/out/logs/$cid.$PHP_VERSION.$1.log"; }
# full-length identities of the inputs (never truncated)
tree_sha() { (cd /ro && find . -type f ! -path './vendor/*' ! -path './.git/*' -print0 | sort -z | xargs -0 sha256sum | sha256sum | cut -d' ' -f1); }
graph_sha() { jq -r '[(.packages + .["packages-dev"])[] | .name + "@" + .version] | sort | join("\n")' "$1" | sha256sum | cut -d' ' -f1; }
run() { # run <label> <logname> <cmd...>
  local label="$1" log; log="$(logf "$2")"; shift 2
  "$@" > "$log" 2>&1; local status=$?
  rec "$label" "exit $status" "$(grep -m1 -E 'failed|does not satisfy|could not be resolved|Problem 1|conflicts|FAIL|Found [0-9]+ of|Found [0-9]+ security|No security|PASS|Warning|success' "$log" | tr -s ' ' | cut -c1-170)"
  return $status
}
gate() { # gate <label> <root>: the pinned dependency-policy gate, then a platform check against the ACTUAL interpreter
  local label="$1" root="$2"
  mkdir -p "$root/scripts" && cp /kit/scripts/verify-dependency-policy.sh "$root/scripts/"
  (cd "$root" && run "$label-policy-effective" "$label.policy" bash scripts/verify-dependency-policy.sh policy)
  [[ -f "$root/composer.lock" ]] || return 0
  (cd "$root" && run "$label-policy-audit-locked-and-installed" "$label.gate-audit" bash scripts/verify-dependency-policy.sh audit)
  local chk="$root.platform-check"; rm -rf "$chk"; mkdir -p "$chk" && cp "$root/composer.json" "$root/composer.lock" "$chk/"
  (cd "$chk" && composer config --unset platform.php >/dev/null 2>&1; run "$label-check-platform-reqs-actual-php" "$label.platform" composer check-platform-reqs --lock --no-ansi)
}
kit_setup() { mkdir -p "$1/pkg" && rm -rf "$1/pkg/kit" && cp -R /spec/kit "$1/pkg/kit" && (cd "$1" && composer config repositories.kit '{"type":"path","url":"pkg/kit","options":{"symlink":false}}' --no-interaction); }
# Tool execution. Kit rules: neutral cwd and an explicit rule set and path, so no config file is loaded (checked in the
# log). The consumer's own config is a separate migration observation with an explicit --config.
tool_rules() { # tool_rules <label> <php-cs-fixer bin>
  local log; log="$(logf "$1.rules")"
  (cd /w && php "$2" check --rules=@PER-CS3x0 --using-cache=no --no-ansi --show-progress=none /ro/src) > "$log" 2>&1; local s=$?
  local loaded; loaded="$(grep -c 'Loaded config .* from' "$log" || true)"
  rec "$1-tool-kit-rules" "exit $s" "config files loaded: $loaded; $(grep -m1 -E 'Found [0-9]+ of|supports PHP syntax only' "$log" | cut -c1-90)"
}
tool_ownconfig() { # tool_ownconfig <label> <php-cs-fixer bin>
  local cfg; cfg="$(ls /ro/.php-cs-fixer.dist.php /ro/.php-cs-fixer.php 2>/dev/null | head -1)"; [[ -n "$cfg" ]] || return 0
  local log; log="$(logf "$1.ownconfig")"
  (cd /w && php "$2" check --config="$cfg" --using-cache=no --no-ansi --show-progress=none) > "$log" 2>&1
  rec "$1-tool-existing-config" "exit $?" "$(grep -m1 -E 'Found [0-9]+ of|supports PHP syntax only|rror' "$log" | cut -c1-90)"
}

# --- identities of the read-only inputs
rec input-manifest-sha256 "$(sha256sum /ro/composer.json | cut -d' ' -f1)" "composer.json"
[[ -f /ro/composer.lock ]] && rec input-lock-sha256 "$(sha256sum /ro/composer.lock | cut -d' ' -f1)" "existing composer.lock"
tree_before="$(tree_sha)"; rec input-tree-sha256 "$tree_before" "all files except vendor/ and .git/"

# --- baseline
mkdir -p "$w/base" && cp /ro/composer.json "$w/base/" && { [[ -f /ro/composer.lock ]] && cp /ro/composer.lock "$w/base/"; }
cd "$w/base" || exit 1
if [[ -f composer.lock ]]; then run baseline-install baseline composer install "${cflags[@]}"; base_status=$?
else run baseline-update baseline composer update "${cflags[@]}"; base_status=$?; fi
[[ -f composer.lock ]] && rec baseline-graph-sha256 "$(graph_sha composer.lock)" "$(jq '(.packages + .["packages-dev"]) | length' composer.lock) packages"
gate baseline "$w/base"
[[ -x "$w/base/vendor/bin/php-cs-fixer" ]] && tool_ownconfig baseline "$w/base/vendor/bin/php-cs-fixer"

# --- clean-baseline diagnosis when the consumer's own lock does not install: a disposable manifest-only baseline, then the kit
if [[ "$base_status" != 0 ]]; then
  mkdir -p "$w/clean" && cp /ro/composer.json "$w/clean/" && cd "$w/clean" || exit 1
  run clean-baseline-update clean-baseline composer update "${cflags[@]}"
  kit_setup "$w/clean"
  run clean-baseline-plus-kit clean-kit composer require --dev maatify/php-per-cs-kit:^1.0 --update-with-dependencies "${cflags[@]}"
  rec clean-baseline-requires-fixer "$(jq -r '(.["require-dev"] // {}) + (.require // {}) | to_entries | map(select(.key | test("php-cs-fixer"))) | map(.key + ":" + .value) | join(",") | if . == "" then "none" else . end' /ro/composer.json)" "root requirements that name a php-cs-fixer package"
fi

# --- route A: the documented transition, `composer require --dev`; the consumer's own policy and platform are inherited
for variant in declared highest; do
  d="$w/A-$variant"; mkdir -p "$d"; cp "$w/base/composer.json" "$d/"; [[ -f "$w/base/composer.lock" ]] && cp "$w/base/composer.lock" "$d/"
  cd "$d" || continue
  [[ "$variant" == highest ]] && composer config --unset platform.php --no-interaction >/dev/null 2>&1
  kit_setup "$d"
  rec "A-$variant-effective-policy" "$(composer config policy --json 2>/dev/null | jq -c . 2>/dev/null || echo unreadable)" "inherited from the consumer manifest"
  if run "A-$variant-require" "A-$variant" composer require --dev maatify/php-per-cs-kit:^1.0 --update-with-dependencies "${cflags[@]}"; then
    [[ -f "$w/base/composer.lock" ]] && "$STUDY_LOCKDIFF" "$w/base/composer.lock" "$d/composer.lock" maatify/php-per-cs-kit > "$(logf "A-$variant.lockdiff").json" \
      && rec "A-$variant-lock-diff" "$(jq -c .counts "$(logf "A-$variant.lockdiff").json")" "unrelated: $(jq -c .unrelated_changes "$(logf "A-$variant.lockdiff").json" | cut -c1-120)"
    rec "A-$variant-graph-sha256" "$(graph_sha composer.lock)" "$(jq '(.packages + .["packages-dev"]) | length' composer.lock) packages; fixer $(jq -r '[(.packages + .["packages-dev"])[] | select(.name=="friendsofphp/php-cs-fixer") | .version][0]' composer.lock)"
    gate "A-$variant" "$d"
    tool_rules "A-$variant" "$d/vendor/bin/php-cs-fixer"; tool_ownconfig "A-$variant" "$d/vendor/bin/php-cs-fixer"
  fi
done

# --- route B: an isolated tool root with the kit's exact policy; the consumer is only read.
#     highest = actual qualified platform; lowest = the kit's technical minimum (8.4.0) with --prefer-lowest.
for lane in highest lowest; do
  d="$w/B-$lane"; mkdir -p "$d"; cd "$d" || continue
  if [[ "$lane" == lowest ]]; then platform='{"php":"8.4.0"}'; extra=(--prefer-lowest); else platform='{}'; extra=(); fi
  jq -n --argjson policy "$policy" --argjson platform "$platform" \
    '{name:"study/per-cs-kit-tool-root",description:"Isolated tool root used by the Phase 2 study",license:"proprietary",type:"project",require:{},config:{policy:$policy,platform:$platform}}' > composer.json
  kit_setup "$d"
  (cd "$d" && run "B-$lane-policy-before-resolution" "B-$lane.pre" bash -c 'mkdir -p scripts && cp /kit/scripts/verify-dependency-policy.sh scripts/ && bash scripts/verify-dependency-policy.sh policy')
  if run "B-$lane-require" "B-$lane" composer require maatify/php-per-cs-kit:^1.0 "${extra[@]}" "${cflags[@]}"; then
    rec "B-$lane-graph-sha256" "$(graph_sha composer.lock)" "$(jq '(.packages + .["packages-dev"]) | length' composer.lock) packages; fixer $(jq -r '[(.packages + .["packages-dev"])[] | select(.name=="friendsofphp/php-cs-fixer") | .version][0]' composer.lock); platform $(composer config platform --json | jq -c .)"
    gate "B-$lane" "$d"
    tool_rules "B-$lane" "$d/vendor/bin/php-cs-fixer"
    [[ "$lane" == highest ]] && tool_ownconfig "B-$lane" "$d/vendor/bin/php-cs-fixer"
  fi
done

tree_after="$(tree_sha)"
[[ "$tree_before" == "$tree_after" ]] && rec input-tree-after "identical" "$tree_after" || rec input-tree-after "CHANGED" "$tree_after"
