#!/usr/bin/env bash
set -euo pipefail

# Phase 2 evidence, distribution model B: the kit lives in its own isolated tool environment (a separate Composer
# root, for example tools/per-cs-kit/), never in the consumer's dependency graph.
#
#   isolated-tool-env.sh <host 8.4|8.5|8.6> <consumer-dir> <out-dir>
#
# Proves, per host: (1) the isolated root resolves on its own; (2) the consumer manifest is byte-identical before and
# after, because nothing is added to it; (3) therefore the consumer's own resolution is unchanged by construction.
# The consumer directory is only read.
host="$1" consumer="$2" out="$3"
composer_phar="${P2_COMPOSER:?set P2_COMPOSER to a composer.phar path that Docker can mount}"
case "$host" in 8.4) qualified=8.4.28 ;; 8.5) qualified=8.5.13 ;; 8.6) qualified=8.6.0 ;; *) echo "unknown host $host" >&2; exit 2 ;; esac
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
name="$(basename "$consumer")"
work="$(mktemp -d "${TMPDIR:-/tmp}/p2b-$name.XXXXXXXX")"
trap 'rm -rf -- "$work"' EXIT
mkdir -p "$out" "$work/pkg/kit" "$work/tools/per-cs-kit"
jq -n --arg fixer "${KIT_FIXER:-3.95.32}" '{name:"maatify/php-per-cs-kit",version:"1.0.0",require:{php:"^8.4","friendsofphp/php-cs-fixer":$fixer}}' > "$work/pkg/kit/composer.json"
jq --arg v "$qualified" -n '{repositories:[{"type":"path","url":"../../pkg/kit","options":{"symlink":false}}],require:{"maatify/php-per-cs-kit":"1.0.0"},config:{platform:{php:$v}}}' > "$work/tools/per-cs-kit/composer.json"
cp "$consumer/composer.json" "$work/consumer.composer.json"; before="$(shasum -a 256 < "$work/consumer.composer.json")"
set +e
docker run --rm -e COMPOSER_HOME=/tmp/ch -e COMPOSER_CACHE_DIR=/cache -v "$composer_phar:/usr/local/bin/composer:ro" \
  -v "$work:/w" -v "${P2_CACHE:-$here/.cache}:/cache" -w /w/tools/per-cs-kit "php:$host-cli" \
  composer update --no-install --no-scripts --no-plugins --no-audit --no-progress --no-interaction --no-ansi > "$out/$name.$host.B.log" 2>&1
status=$?
set -e
after="$(shasum -a 256 < "$consumer/composer.json")"
[[ "$before" == "$after" ]] && same=identical || same=CHANGED
fixer="$(jq -r '[.packages[]|select(.name=="friendsofphp/php-cs-fixer")|.version][0] // "none"' "$work/tools/per-cs-kit/composer.lock" 2>/dev/null || echo none)"
printf '%s\t%s\tB\t%s\t%s\t%s\n' "$name" "$host" "$status" "$fixer" "$same" >> "$out/results-B.tsv"
