#!/usr/bin/env bash
set -euo pipefail

# Phase 2 evidence (F4-04): what the pinned tool does on PHP 8.6.0, and whether a consumer whose constraint admits 8.6
# can be linted by a separately installed copy of the same tool VERSION on an 8.5 interpreter. Three PHP roles are kept
# apart: the consumer runtime PHP (8.6.0), the tool execution PHP (8.5.13), and the source syntax level (up to PHP 8.5,
# the newest the pinned tool supports). This is NOT evidence that the tool, or the kit, runs natively on 8.6.
#
#   php86-path.sh <consumer-dir> <consumer-id> <out-dir>
consumer="$1" cid="$2" out="$3"
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
composer_phar="${P2_COMPOSER:?set P2_COMPOSER}"
work="$(mktemp -d "${TMPDIR:-/tmp}/p2-86.XXXXXXXX")"; trap 'rm -rf -- "$work"' EXIT
mkdir -p "$out/logs" "$work/spec/kit" "$work/consumer-run" "$work/tool86" "$work/tool85" "$work/narrow"
tsv="$out/results-php86-path.tsv"
rec() { printf '%s\t%s\t%s\t%s\n' "$cid" "$1" "$2" "${3:--}" >> "$tsv"; }
# An experiment outcome is the exit status of the program under test. Docker or shell failures (125 to 127) are
# operational errors: the script stops and records nothing as a result.
step() { # step <label> <detail> <logname> <docker args...>
  local label="$1" detail="$2" log="$out/logs/$cid.86.$3.log"; shift 3
  local status=0
  docker run --rm -e COMPOSER_HOME=/tmp/ch -e COMPOSER_CACHE_DIR=/cache -e COMPOSER_ROOT_VERSION=1.0.0 -v "$composer_phar:/usr/local/bin/composer:ro" \
    -v "$consumer:/ro:ro" -v "$work:/w" -v "${P2_CACHE:-$here/.cache}:/cache" "$@" > "$log" 2>&1 || status=$?
  if (( status >= 125 && status <= 127 )); then echo "OPERATIONAL ERROR in step $label (exit $status), see $log" >&2; exit 2; fi
  rec "$label" "exit $status" "$detail"
}
jq -n '{name:"maatify/php-per-cs-kit",version:"1.0.0",type:"library",require:{php:"^8.4","friendsofphp/php-cs-fixer":"3.95.32"}}' > "$work/spec/kit/composer.json"
cp "$consumer/composer.json" "$work/consumer-run/"; [[ -f "$consumer/composer.lock" ]] && cp "$consumer/composer.lock" "$work/consumer-run/"
install_tool='printf "{\"require\":{\"friendsofphp/php-cs-fixer\":\"3.95.32\"}}" > composer.json && composer update --no-scripts --no-plugins --no-progress --no-ansi'

# 1. Consumer runtime on 8.6.0: installation only. A test run of the consumer's application on 8.6 is not part of this study.
step consumer-8.6.0-install-from-own-lock "own lock, no ignore-platform switch" consumer-install -w /w/consumer-run kit-study:8.6.0 sh -c 'composer install --no-scripts --no-plugins --no-progress --no-ansi'
last="$(tail -n1 "$tsv" | cut -f3)"
if [[ "$last" != "exit 0" ]]; then
  step consumer-8.6.0-fresh-resolution-after-failed-lock "baseline condition: the existing lock does not install" consumer-update -w /w/consumer-run kit-study:8.6.0 sh -c 'rm -f composer.lock && composer update --no-scripts --no-plugins --no-progress --no-ansi'
fi
step consumer-source-php-l-8.6.0 "every src file parses on 8.6.0" lint-syntax kit-study:8.6.0 sh -c 'cd /ro && find src -name "*.php" -print0 | xargs -0 -n1 php -l >/dev/null'

# 2. The pinned tool version installs on 8.6.0 and refuses to run there.
step tool-root-install-on-8.6.0 "Composer is satisfied" tool-install-8.6 -w /w/tool86 kit-study:8.6.0 sh -c "$install_tool"
step tool-execution-on-8.6.0 "refuses: syntax support ends at PHP 8.5" tool-run-8.6 -w /ro kit-study:8.6.0 php /w/tool86/vendor/bin/php-cs-fixer check --rules=@PER-CS3x0 --using-cache=no --no-ansi --show-progress=none src

# 3. The same tool VERSION installed separately under 8.5.13 checks the same read-only source. This is a consumer
#    integration observation only. It does not show that the tool or the kit runs on 8.6.
step tool-root-install-on-8.5.13 "separate tool root on a separate interpreter" tool-install-8.5 -w /w/tool85 kit-study:8.5.13 sh -c "$install_tool"
step tool-execution-on-8.5.13-over-the-8.6-consumer-source "separately installed same version; not native 8.6 execution" tool-run-8.5 -w /ro kit-study:8.5.13 php /w/tool85/vendor/bin/php-cs-fixer check --rules=@PER-CS3x0 --using-cache=no --no-ansi --show-progress=none src

# 4. Option control: a kit-only constraint that excludes 8.6 makes Composer refuse the kit on 8.6.0 at install time.
jq -n '{name:"maatify/php-per-cs-kit",version:"1.0.0",type:"library",require:{php:">=8.4 <8.6","friendsofphp/php-cs-fixer":"3.95.32"}}' > "$work/spec/kit/composer.json"
printf '{"repositories":[{"type":"path","url":"../spec/kit","options":{"symlink":false}}],"require":{"maatify/php-per-cs-kit":"^1.0"}}' > "$work/narrow/composer.json"
step narrowed-kit-constraint-on-8.6.0 "Composer refuses the kit at install time" narrow-kit -w /w/narrow kit-study:8.6.0 sh -c 'composer update --no-scripts --no-plugins --no-progress --no-ansi'
