#!/usr/bin/env bash
set -euo pipefail

# Dumps the php-slug regression corpus (117 named structural cases and 169 fall-through comment cases, each with the
# donor's own expected verdict) as JSON, by running a TEMPORARY COPY of the donor test with two dump statements
# inserted before its loops. The donor files are only read.
#   dump-slug-corpus.sh <donors directory> <output directory>
donors="$1" out="$2"
tmp="$(mktemp -d "${TMPDIR:-/tmp}/p3-slugx.XXXXXXXX")"; trap 'rm -rf -- "$tmp"' EXIT
mkdir -p "$tmp/tools/ci" "$out"
cp "$donors/php-slug/tools/ci/verify-per-cs31.php" "$donors/php-slug/tools/ci/test-per-cs31.php" "$tmp/tools/ci/"
cp "$donors/php-slug/.php-cs-fixer.php" "$tmp/"
awk '
  /^foreach \(\$cases as \$name => \[\$expectedPass, \$source\]\) \{$/ { print "file_put_contents(getenv(\"OUT\") . \"/cases.json\", json_encode($cases));" }
  /^foreach \(\$commentCases as \$case\) \{$/ { print "file_put_contents(getenv(\"OUT\") . \"/comment-cases.json\", json_encode($commentCases));"; print "exit(0);" }
  { print }' "$tmp/tools/ci/test-per-cs31.php" > "$tmp/tools/ci/t.php" && mv "$tmp/tools/ci/t.php" "$tmp/tools/ci/test-per-cs31.php"
OUT="$out" php "$tmp/tools/ci/test-per-cs31.php"
echo "cases: $(jq length "$out/cases.json"), comment cases: $(jq length "$out/comment-cases.json")"
