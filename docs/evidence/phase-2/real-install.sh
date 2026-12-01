#!/usr/bin/env bash
set -euo pipefail

# Phase 2 evidence (R1): real clean installs and real tool execution for a representative consumer, on an exact
# qualified PHP patch, with no ignore-platform switch, never touching the consumer directory.
#
#   real-install.sh <php-version 8.4.28|8.5.13|8.6.0> <consumer-dir> <consumer-id> <out-dir>
php="$1" consumer="$2" cid="$3" out="$4"
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
composer_phar="${P2_COMPOSER:?set P2_COMPOSER to an executable composer.phar that Docker can mount}"
mkdir -p "$out" "${P2_CACHE:-$here/.cache}"
spec="$(mktemp -d "${TMPDIR:-/tmp}/p2-spec.XXXXXXXX")"; trap 'rm -rf -- "$spec"' EXIT
mkdir -p "$spec/kit"
jq -n --arg fixer "${KIT_FIXER:-3.95.32}" '{name:"maatify/php-per-cs-kit",version:"1.0.0",type:"library",require:{php:"^8.4","friendsofphp/php-cs-fixer":$fixer}}' > "$spec/kit/composer.json"
docker run --rm -v "$composer_phar:/usr/local/bin/composer:ro" -v "$consumer:/ro:ro" -v "$spec:/spec:ro" -v "$here:/study:ro" -v "$here/../../..:/kit:ro" -e STUDY_LOCKDIFF=/study/lock-diff.sh \
  -v "$out:/out" -v "${P2_CACHE:-$here/.cache}:/cache" "kit-study:$php" bash /study/real-install-inner.sh "$cid"
