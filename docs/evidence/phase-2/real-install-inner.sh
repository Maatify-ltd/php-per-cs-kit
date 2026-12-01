#!/usr/bin/env bash
# Runs INSIDE a kit-study container. Real installs and real tool execution, with no ignore-platform switch.
# Mounts: /ro = consumer directory (read-only), /spec = kit specimen (read-only), /study = this directory (read-only),
# /out = results (read-write). Usage: real-install-inner.sh <consumer id>
set -uo pipefail
cid="$1"
w=/w; mkdir -p "$w" /out/logs
export COMPOSER_HOME=/tmp/ch COMPOSER_CACHE_DIR=/cache COMPOSER_ROOT_VERSION=1.0.0 COMPOSER_NO_INTERACTION=1
cflags=(--no-scripts --no-plugins --no-progress --no-ansi)
rec() { printf '%s\t%s\t%s\t%s\t%s\n' "$cid" "$PHP_VERSION" "$1" "$2" "$3" >> /out/results-real-install.tsv; }
treehash() { (cd /ro && find . -type f ! -path './vendor/*' ! -path './.git/*' -print0 | sort -z | xargs -0 sha256sum | sha256sum | cut -c1-16); }
packages() { jq -S '[(.packages + .["packages-dev"])[] | {(.name): .version}] | add // {}' "$1"; }
run() { # run <label> <logname> <cmd...>
  local label="$1" log="/out/logs/$cid.$PHP_VERSION.$2.log"; shift 2
  "$@" > "$log" 2>&1; local status=$?
  rec "$label" "exit $status" "$(grep -m1 -E 'does not satisfy|Your requirements could not be resolved|Problem 1|Nothing to install|Installing dependencies|Found [0-9]+ of|Warning' "$log" | tr -s ' ' | cut -c1-160)"
  return $status
}

hash_before="$(treehash)"
rec consumer-tree "sha256-16 $hash_before" "read-only mount"

# --- baseline: the consumer as it is (its own lock when it has one; otherwise a resolved lock)
mkdir -p "$w/base" && cp /ro/composer.json "$w/base/" && { [[ -f /ro/composer.lock ]] && cp /ro/composer.lock "$w/base/"; }
cd "$w/base"
if [[ -f composer.lock ]]; then run baseline-install baseline composer install "${cflags[@]}"; rec baseline-lock "existing" "$(packages composer.lock | jq 'length') packages"
else run baseline-update baseline composer update "${cflags[@]}"; rec baseline-lock "resolved" "$(packages composer.lock | jq 'length') packages"; fi

kit_setup() { # kit_setup <dir>
  mkdir -p "$1/pkg" && cp -R /spec/kit "$1/pkg/kit"
  (cd "$1" && composer config repositories.kit '{"type":"path","url":"pkg/kit","options":{"symlink":false}}' --no-interaction)
}
tool_run() { # tool_run <label> <php-cs-fixer bin> <cwd>
  local label="$1" bin="$2" cwd="$3"
  (cd "$cwd" && php "$bin" check --rules=@PER-CS3x0 --using-cache=no --no-ansi --show-progress=none /ro/src) > "/out/logs/$cid.$PHP_VERSION.$label.rules.log" 2>&1
  rec "$label-tool-rules" "exit $?" "$(grep -m1 -E 'Found [0-9]+ of|supports PHP syntax only' "/out/logs/$cid.$PHP_VERSION.$label.rules.log" | cut -c1-100)"
  local cfg; cfg="$(ls /ro/.php-cs-fixer.dist.php /ro/.php-cs-fixer.php 2>/dev/null | head -1)"
  if [[ -n "$cfg" ]]; then
    (cd "$cwd" && php "$bin" check --config="$cfg" --using-cache=no --no-ansi --show-progress=none) > "/out/logs/$cid.$PHP_VERSION.$label.ownconfig.log" 2>&1
    rec "$label-tool-existing-config" "exit $?" "$(grep -m1 -E 'Found [0-9]+ of|supports PHP syntax only|rror' "/out/logs/$cid.$PHP_VERSION.$label.ownconfig.log" | cut -c1-100)"
  fi
}

# --- route A: the documented transition, `composer require --dev`, with the consumer's declared platform kept
for variant in declared highest; do
  d="$w/A-$variant"; mkdir -p "$d"; cp "$w/base/composer.json" "$d/"; [[ -f "$w/base/composer.lock" ]] && cp "$w/base/composer.lock" "$d/"
  [[ -f "$d/composer.lock" ]] || cp "$w/base/composer.lock" "$d/" 2>/dev/null
  cd "$d" || continue
  [[ "$variant" == highest ]] && composer config --unset platform.php --no-interaction >/dev/null 2>&1
  kit_setup "$d"
  if run "A-$variant-require" "A-$variant" composer require --dev maatify/php-per-cs-kit:1.0.0 --update-with-dependencies "${cflags[@]}"; then
    php /study/lock-diff.php "$w/base/composer.lock" "$d/composer.lock" maatify/php-per-cs-kit > "/out/logs/$cid.$PHP_VERSION.A-$variant.lockdiff.json"
    rec "A-$variant-lock-diff" "$(jq -c '.counts' "/out/logs/$cid.$PHP_VERSION.A-$variant.lockdiff.json")" "unrelated: $(jq -c '.unrelated_changes' "/out/logs/$cid.$PHP_VERSION.A-$variant.lockdiff.json" | cut -c1-120)"
    run "A-$variant-audit" "A-$variant.audit" composer audit --locked
    tool_run "A-$variant" "$d/vendor/bin/php-cs-fixer" "$d"
  fi
done

# --- route B: an isolated tool root; the consumer is only read, its cwd is the (read-only) consumer
for lane in highest lowest; do
  d="$w/B-$lane"; mkdir -p "$d"; cd "$d" || continue
  printf '{"require":{}}\n' > composer.json; kit_setup "$d"
  extra=(); [[ "$lane" == lowest ]] && extra=(--prefer-lowest)
  if run "B-$lane-require" "B-$lane" composer require maatify/php-per-cs-kit:1.0.0 "${extra[@]}" "${cflags[@]}"; then
    run "B-$lane-audit" "B-$lane.audit" composer audit --locked
    [[ "$lane" == highest ]] && tool_run "B-$lane" "$d/vendor/bin/php-cs-fixer" /ro
  fi
done

hash_after="$(treehash)"
[[ "$hash_before" == "$hash_after" ]] && rec consumer-tree-after "identical" "sha256-16 $hash_after" || rec consumer-tree-after "CHANGED" "$hash_after"
