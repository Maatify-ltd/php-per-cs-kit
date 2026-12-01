#!/usr/bin/env bash
set -euo pipefail

# Phase 2 evidence (R1, F4-04): can a consumer that admits PHP 8.6 be linted end-to-end while its claimed host is 8.6?
# Three different PHP roles are kept apart: the consumer runtime PHP (8.6.0), the tool execution PHP (8.5.13), and the
# source syntax level (up to PHP 8.5, the newest syntax the pinned tool supports).
#
#   php86-path.sh <consumer-dir> <consumer-id> <out-dir>
consumer="$1" cid="$2" out="$3"
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
composer_phar="${P2_COMPOSER:?set P2_COMPOSER}"
work="$(mktemp -d "${TMPDIR:-/tmp}/p2-86.XXXXXXXX")"; trap 'rm -rf -- "$work"' EXIT
mkdir -p "$out" "$work/spec/kit" "$work/consumer-run" "$work/tool"
tsv="$out/results-php86-path.tsv"
rec() { printf '%s\t%s\t%s\t%s\n' "$cid" "$1" "$2" "$3" >> "$tsv"; }
jq -n '{name:"maatify/php-per-cs-kit",version:"1.0.0",type:"library",require:{php:"^8.4","friendsofphp/php-cs-fixer":"3.95.32"}}' > "$work/spec/kit/composer.json"
d() { docker run --rm -e COMPOSER_HOME=/tmp/ch -e COMPOSER_CACHE_DIR=/cache -e COMPOSER_ROOT_VERSION=1.0.0 -v "$composer_phar:/usr/local/bin/composer:ro" \
  -v "$consumer:/ro:ro" -v "$work:/w" -v "${P2_CACHE:-$here/.cache}:/cache" "$@"; }

# 1. Consumer runtime on PHP 8.6.0: its own dependencies install from its lock and every source file lints on 8.6.0.
cp "$consumer/composer.json" "$work/consumer-run/"; [[ -f "$consumer/composer.lock" ]] && cp "$consumer/composer.lock" "$work/consumer-run/"
set +e
d -w /w/consumer-run kit-study:8.6.0 sh -c 'composer install --no-scripts --no-plugins --no-progress --no-ansi' > "$out/logs/$cid.86.consumer-install.log" 2>&1; status=$?
rec consumer-runtime-8.6.0-install-from-own-lock "exit $status" "own lock, no ignore-platform switch"
if [[ "$status" != 0 ]]; then # an existing lock can be stale for its own manifest; that is a baseline condition, not the kit
  d -w /w/consumer-run kit-study:8.6.0 sh -c 'rm -f composer.lock && composer update --no-scripts --no-plugins --no-progress --no-ansi' > "$out/logs/$cid.86.consumer-update.log" 2>&1; rec consumer-runtime-8.6.0-resolved-install "exit $?" "fresh resolution after a stale existing lock"
fi
d kit-study:8.6.0 sh -c 'cd /ro && find src -name "*.php" -print0 | xargs -0 -n1 php -l >/dev/null' > "$out/logs/$cid.86.lint-syntax.log" 2>&1; rec consumer-source-php-l-8.6.0 "exit $?" "every src file parses on 8.6.0"

# 2. The pinned tool refuses on 8.6.0 (the finding), in an isolated tool root.
d -w /w/tool kit-study:8.6.0 sh -c 'printf "{\"require\":{\"friendsofphp/php-cs-fixer\":\"3.95.32\"}}" > composer.json && composer update --no-scripts --no-plugins --no-progress --no-ansi' > "$out/logs/$cid.86.tool-install-8.6.log" 2>&1; rec tool-root-install-on-8.6.0 "exit $?" "Composer resolves and installs the tool on 8.6.0"
d -w /ro kit-study:8.6.0 php /w/tool/vendor/bin/php-cs-fixer check --rules=@PER-CS3x0 --using-cache=no --no-ansi --show-progress=none src > "$out/logs/$cid.86.tool-run-8.6.log" 2>&1; rec tool-execution-on-8.6.0 "exit $?" "$(grep -m1 -o 'supports PHP syntax only up to PHP 8.5' "$out/logs/$cid.86.tool-run-8.6.log" || true)"

# 3. The same installed tool executed by a separate qualified interpreter, 8.5.13, over the same read-only source.
mkdir -p "$work/tool85"
d -w /w/tool85 kit-study:8.5.13 sh -c 'printf "{\"require\":{\"friendsofphp/php-cs-fixer\":\"3.95.32\"}}" > composer.json && composer update --no-scripts --no-plugins --no-progress --no-ansi' > "$out/logs/$cid.86.tool-install-8.5.log" 2>&1; rec tool-root-install-on-8.5.13 "exit $?" "separate tool host"
d -w /ro kit-study:8.5.13 php /w/tool85/vendor/bin/php-cs-fixer check --rules=@PER-CS3x0 --using-cache=no --no-ansi --show-progress=none src > "$out/logs/$cid.86.tool-run-8.5.log" 2>&1; rec tool-execution-on-8.5.13-over-8.6-consumer "exit $?" "$(grep -m1 -E 'Found [0-9]+ of' "$out/logs/$cid.86.tool-run-8.5.log" | cut -c1-80)"

# 4. Option control: a kit-only constraint that excludes 8.6 makes Composer refuse the kit on 8.6.0 at install time.
jq -n '{name:"maatify/php-per-cs-kit",version:"1.0.0",type:"library",require:{php:">=8.4 <8.6","friendsofphp/php-cs-fixer":"3.95.32"}}' > "$work/spec/kit/composer.json"
mkdir -p "$work/narrow"; printf '{"repositories":[{"type":"path","url":"../spec/kit","options":{"symlink":false}}],"require":{"maatify/php-per-cs-kit":"1.0.0"}}' > "$work/narrow/composer.json"
d -w /w/narrow kit-study:8.6.0 sh -c 'composer update --no-scripts --no-plugins --no-progress --no-ansi' > "$out/logs/$cid.86.narrow-kit.log" 2>&1; rec narrowed-kit-constraint-on-8.6.0 "exit $?" "$(grep -m1 'does not satisfy' "$out/logs/$cid.86.narrow-kit.log" | tr -s ' ' | cut -c1-150)"
set -e
