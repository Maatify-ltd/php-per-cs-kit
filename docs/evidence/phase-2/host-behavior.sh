#!/usr/bin/env bash
set -euo pipefail

# Phase 2 evidence: how the pinned php-cs-fixer behaves on each PHP host, for source that does and does not use
# syntax newer than the host. It runs the exact qualified interpreters of the kit-study images (see toolchain.md) and
# makes no security-qualification claim.
#
# The two specimen files are study fixtures, not maintained library code. They are verified by the pinned tool itself
# under @PER-CS3x0 on a supporting host (exit 0 below) and by php -l, and no other claim is made about them.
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
printf 'host\tmode\tfile\texit\tsummary\n'
for host in 8.4.28 8.5.13 8.6.0; do
  for mode in default allow-unsupported; do
    for file in plain pipe; do
      args=(--rules=@PER-CS3x0)
      [[ "$mode" == allow-unsupported ]] && args+=(--allow-unsupported-php-version=yes)
      set +e
      out="$(docker run --rm -v "$tool:/tool:ro" -v "$work:/w" -w /w "kit-study:$host" php /tool/vendor/bin/php-cs-fixer check "${args[@]}" --using-cache=no --no-ansi --show-progress=none "src/$file.php" 2>&1)"
      status=$?
      set -e
      if (( status >= 125 && status <= 127 )); then echo "OPERATIONAL ERROR on host $host (exit $status): $out" >&2; exit 2; fi
      summary="$(grep -E 'Found |supports PHP syntax only|errors reported during linting' <<<"$out" | head -1 | cut -c1-110)"
      printf '%s\t%s\t%s\t%s\t%s\n' "$host" "$mode" "$file" "$status" "$summary"
    done
  done
done
