#!/usr/bin/env bash
set -euo pipefail

# Phase 2 evidence: isolate the exact cause of the failed direct transition for the consumer that requires
# `php-cs-fixer/shim` (C18). php-cs-fixer/shim replaces friendsofphp/php-cs-fixer, so a locked shim older than the kit's
# tool floor blocks a minimal `composer require --dev` of the kit. Disposable copies only; no -W, no consumer change.
#
#   shim-conflict-repro.sh <consumer-dir> <consumer-id> <out-dir>
consumer="$1" cid="$2" out="$3"
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
composer_phar="${P2_COMPOSER:?set P2_COMPOSER}"
work="$(mktemp -d "${TMPDIR:-/tmp}/p2-shim.XXXXXXXX")"; trap 'rm -rf -- "$work"' EXIT
mkdir -p "$out/logs" "$work/spec/kit"
jq -n '{name:"maatify/php-per-cs-kit",version:"1.0.0",type:"library",require:{php:"^8.4","friendsofphp/php-cs-fixer":"3.95.32"}}' > "$work/spec/kit/composer.json"
tsv="$out/results-shim-conflict.tsv"
rec() { printf '%s\t%s\t%s\t%s\n' "$cid" "$1" "$2" "${3:--}" >> "$tsv"; }
case_run() { # case_run <label> <shim constraint> <extra require flags...>
  local label="$1" shim="$2" d="$work/$1"; mkdir -p "$d/pkg"; cp -R "$work/spec/kit" "$d/pkg/kit"
  jq --arg s "$shim" '.["require-dev"]["php-cs-fixer/shim"] = $s | .config.platform.php = "8.5.13"' "$consumer/composer.json" > "$d/composer.json"
  local status=0 log="$out/logs/$cid.shim.$label.log"
  docker run --rm -e COMPOSER_HOME=/tmp/ch -e COMPOSER_CACHE_DIR=/cache -e COMPOSER_ROOT_VERSION=1.0.0 -v "$composer_phar:/usr/local/bin/composer:ro" \
    -v "$d:/w" -v "${P2_CACHE:-$here/.cache}:/cache" -w /w kit-study:8.5.13 sh -c '
      f="--no-scripts --no-plugins --no-progress --no-ansi"
      composer update $f >/dev/null 2>&1 || { echo "BASELINE UPDATE FAILED"; exit 3; }
      echo "shim locked: $(jq -r ".[\"packages-dev\"][] | select(.name==\"php-cs-fixer/shim\") | .version" composer.lock)"
      composer config repositories.kit "{\"type\":\"path\",\"url\":\"pkg/kit\",\"options\":{\"symlink\":false}}"
      composer require --dev maatify/php-per-cs-kit:^1.0 --update-with-dependencies $f' > "$log" 2>&1 || status=$?
  if (( status >= 125 && status <= 127 )); then echo "OPERATIONAL ERROR in $label (exit $status)" >&2; exit 2; fi
  rec "$label" "exit $status" "$(grep -m1 -E 'shim locked|not loaded|BASELINE' "$log" | cut -c1-120); $(grep -m1 -E 'not loaded|Package operations|could not be resolved' "$log" | cut -c1-120)"
}
case_run shim-resolved-fresh '^3.95'
case_run shim-pinned-below-the-kit-floor '3.95.27'
