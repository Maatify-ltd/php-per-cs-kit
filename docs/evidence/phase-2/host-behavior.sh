#!/usr/bin/env bash
set -euo pipefail

# Phase 2 evidence: how the pinned php-cs-fixer behaves on each PHP host, for source that does and does not use
# syntax newer than the host. It runs the real interpreters from the stock php:<minor>-cli images and makes no
# security-qualification claim (the stock 8.4 and 8.5 images are older than the security floors).
#
#   host-behavior.sh <tool-dir with vendor/bin/php-cs-fixer> <work-dir>
tool="$1" work="$2"
mkdir -p "$work/src"
cat > "$work/src/plain.php" <<'PHP'
<?php

declare(strict_types=1);

namespace Probe;

final class Plain
{
    public function run(int $a): int
    {
        return $a + 1;
    }
}
PHP
cat > "$work/src/pipe.php" <<'PHP'
<?php

declare(strict_types=1);

namespace Probe;

function pipe(string $s): string
{
    return $s |> trim(...) |> strtoupper(...);
}
PHP
cat > "$work/allow.php" <<'PHP'
<?php

return (new PhpCsFixer\Config())->setUnsupportedPhpVersionAllowed(true)->setRules(['@PER-CS3x0' => true]);
PHP
printf 'host\tmode\tfile\texit\tsummary\n'
for host in 8.4 8.5 8.6; do
  for mode in default allow-unsupported; do
    for file in plain pipe; do
      args=(--rules=@PER-CS3x0)
      [[ "$mode" == allow-unsupported ]] && args=(--config=/w/allow.php)
      set +e
      out="$(docker run --rm -v "$tool:/tool:ro" -v "$work:/w" -w /w "php:$host-cli" php /tool/vendor/bin/php-cs-fixer check "${args[@]}" --using-cache=no --no-ansi --show-progress=none "src/$file.php" 2>&1)"
      status=$?
      set -e
      summary="$(grep -E 'Found |supports PHP syntax only|errors reported during linting' <<<"$out" | head -1 | cut -c1-110)"
      printf '%s\t%s\t%s\t%s\t%s\n' "$host" "$mode" "$file" "$status" "$summary"
    done
  done
done
