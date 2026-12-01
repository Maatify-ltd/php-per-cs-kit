#!/usr/bin/env bash
set -euo pipefail

# Phase 2 evidence: does adding the kit to a real consumer manifest change that consumer's dependency resolution?
# Inputs are READ-ONLY copies of consumer composer.json files (never composer.lock, never the consumer directory).
# Each case runs in an isolated workspace under an external root, with an empty COMPOSER_HOME, inside a php:<host>-cli
# container, so the actual interpreter is the PHP host under test.
#
#   consumer-resolution.sh <host 8.4|8.5|8.6> <lane highest|lowest> <model baseline|A> <consumer-dir> <out-dir>
#
# baseline = the consumer manifest unchanged. A = the same manifest plus the kit in require-dev (specimen below).
# Only extension requirements are ignored (--ignore-platform-req=ext-*): the stock php image lacks extensions that are
# unrelated to the kit. PHP-version requirements are never ignored. highest emulates the qualified host PHP (see below); lowest keeps the consumer's own declared platform and --prefer-lowest (CI Workflow Standard section 6).
host="$1" lane="$2" model="$3" consumer="$4" out="$5"
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
composer_phar="${P2_COMPOSER:?set P2_COMPOSER to a composer.phar path that Docker can mount}"
name="$(basename "$consumer")"
work="$(mktemp -d "${TMPDIR:-/tmp}/p2-$name.XXXXXXXX")"
trap 'rm -rf -- "$work"' EXIT
mkdir -p "$out" "$work/pkg/kit"

# Kit specimen: what the published kit would require. The exact php-cs-fixer pin is the Phase 2 base under test.
jq -n --arg fixer "${KIT_FIXER:-3.95.32}" --arg php "${KIT_PHP:-^8.4}" \
  '{name:"maatify/php-per-cs-kit",version:"1.0.0",type:"library",require:{php:$php,"friendsofphp/php-cs-fixer":$fixer}}' \
  > "$work/pkg/kit/composer.json"

jq 'del(.scripts, .autoload, .["autoload-dev"], .extra)' "$consumer/composer.json" > "$work/composer.json"
if [[ "$model" == A ]]; then
  jq '.repositories = ((.repositories // []) + [{"type":"path","url":"pkg/kit","options":{"symlink":false}}])
      | .["require-dev"]["maatify/php-per-cs-kit"] = "1.0.0"' "$work/composer.json" > "$work/c.json" && mv "$work/c.json" "$work/composer.json"
fi
# highest: the consumer's own platform override is replaced by the qualified host PHP of the minor under test. The stock
# php images are older than the security floors (8.4.25 and 8.5.11 against 8.4.28 and 8.5.13), so the qualified patch
# is emulated for resolution only; behaviour tests run on the real interpreters and make no qualification claim.
case "$host" in 8.4) qualified=8.4.28 ;; 8.5) qualified=8.5.13 ;; 8.6) qualified=8.6.0 ;; *) echo "unknown host $host" >&2; exit 2 ;; esac
if [[ "$lane" == highest ]]; then
  jq --arg v "$qualified" '.config.platform.php = $v' "$work/composer.json" > "$work/c.json" && mv "$work/c.json" "$work/composer.json"
fi

# lowest: when the consumer declares no config.platform.php, resolve against the lowest version its require.php admits
# (the technical minimum), never against the host interpreter. The first version in the constraint is that lower bound.
if [[ "$lane" == lowest ]] && ! jq -e '.config.platform.php' "$work/composer.json" >/dev/null 2>&1; then
  minimum="$(jq -r '.require.php' "$work/composer.json" | grep -oE '[0-9]+\.[0-9]+(\.[0-9]+)?' | head -1)"
  [[ "$minimum" == *.*.* ]] || minimum="$minimum.0"
  jq --arg v "$minimum" '.config.platform.php = $v' "$work/composer.json" > "$work/c.json" && mv "$work/c.json" "$work/composer.json"
fi

flags=(--no-install --no-scripts --no-plugins --no-audit --no-progress --no-interaction --no-ansi --ignore-platform-req='ext-*')
[[ "$lane" == lowest ]] && flags+=(--prefer-lowest)

set +e
docker run --rm -e COMPOSER_HOME=/tmp/ch -e COMPOSER_CACHE_DIR=/cache -e COMPOSER_ROOT_VERSION=1.0.0 \
  -v "$composer_phar:/usr/local/bin/composer:ro" -v "$work:/w" -v "${P2_CACHE:-$here/.cache}:/cache" -w /w \
  "php:$host-cli" sh -c "composer update ${flags[*]}" > "$out/$name.$host.$lane.$model.log" 2>&1
status=$?
set -e
resolved="none"
if [[ -f "$work/composer.lock" ]]; then
  resolved="$(jq -c '{fixer: ([(.packages + .["packages-dev"])[] | select(.name=="friendsofphp/php-cs-fixer") | .version][0] // null), kit: ([(.["packages-dev"])[] | select(.name=="maatify/php-per-cs-kit") | .version][0] // null), packages: ((.packages + .["packages-dev"]) | length)}' "$work/composer.lock")"
fi
printf '%s\t%s\t%s\t%s\t%s\t%s\n' "$name" "$host" "$lane" "$model" "$status" "$resolved" >> "$out/results.tsv"
