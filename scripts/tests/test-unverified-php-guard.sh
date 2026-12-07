#!/usr/bin/env bash
set -euo pipefail

# Controls for scripts/find-unverified-php.php, the own-source completeness guard: PHP kept outside the verified roots must be
# found whatever its name (upper-case suffix, extensionless script with a PHP `#!` line or an opening tag, PHP-associated
# suffix), the Phase 3 specimens are the only exception, ordinary files are not PHP, and an unreadable universe fails closed.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)"
work="$(mktemp -d "${TMPDIR:-/tmp}/per-cs-kit-guard.XXXXXXXX")"
trap 'rm -rf -- "$work"' EXIT
failed=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1" >&2; failed=1; }
guard() { php "$root/scripts/find-unverified-php.php" "$1" docs/evidence/phase-3 bin src tests scripts >"$work/out" 2>"$work/err"; }

new_repo() {
  repo="$work/$1"
  mkdir -p "$repo/src" "$repo/docs/evidence/phase-3"
  git -C "$repo" init -q
  printf '<?php\n' > "$repo/src/a.php"
  printf 'text\n' > "$repo/README.md"
}
track() { git -C "$repo" add -A && git -C "$repo" -c user.email=t@example.test -c user.name=t commit -q -m t; }

new_repo clean
printf '<?php\nbreak;\n' > "$repo/docs/evidence/phase-3/specimen.php"
printf '#!/bin/sh\nexec php x.php\n' > "$repo/run"
printf '# Notes\n\n```php\n<?php\necho 1;\n```\n' > "$repo/docs/notes.md"
printf '{}\n' > "$repo/data.json"
printf '<html><body>text</body></html>\n' > "$repo/index.html"
printf '<pre>&lt;?php</pre>\n' > "$repo/escaped.html"
track
status=0; guard "$repo" || status=$?
[[ "$status" == 0 && ! -s "$work/out" ]] && ok 'verified roots, the Phase 3 specimens, scripts without PHP and prose are not findings' || { bad "a clean repository exited $status"; cat "$work/out" "$work/err" >&2; }

# A tracked file with the upper-case suffix is invisible to `git ls-files -- '*.php'` and must be found; so must the others.
found_case() {
  local path="$1" contents="$2" status=0
  new_repo found
  mkdir -p "$repo/$(dirname -- "$path")"
  printf '%s' "$contents" > "$repo/$path"
  track
  guard "$repo" || status=$?
  [[ "$status" == 1 ]] && grep -qx "UNVERIFIED $path" "$work/out" && ok "found outside the roots: $path" || { bad "not found: $path (exit $status)"; cat "$work/out" "$work/err" >&2; }
  rm -rf -- "$repo"
}
found_case 'lib/Tool.PHP' '<?php'
found_case 'tools/console' $'#!/usr/bin/env php\n<?php\n\nbreak;\n'
found_case 'tools/bare' $'<?php\n'
found_case 'views/page.phtml' '<?php echo 1;'
found_case 'tools/versioned' $'#!/usr/local/bin/php8.4\n'
found_case 'views/page.html' $'<html>\n<?php break; ?>\n</html>\n'
new_repo symlink
ln -s src/a.php "$repo/link.PHP"
track
status=0; guard "$repo" || status=$?
[[ "$status" == 1 ]] && grep -qx 'UNVERIFIED link.PHP' "$work/out" && ok 'a tracked symbolic link with a PHP name is found, not followed' || { bad "a symlink exited $status"; cat "$work/out" "$work/err" >&2; }

new_repo swapped
mkdir -p "$repo/tools"
printf '#!/usr/bin/env php\n<?php\nbreak;\n' > "$repo/tools/console"
printf 'ordinary text\n' > "$repo/note.txt"
track
rm "$repo/tools/console"
ln -s ../note.txt "$repo/tools/console"
status=0; guard "$repo" || status=$?
[[ "$status" == 2 ]] && grep -q 'tools/console is tracked as a regular file but the working tree entry is a symbolic link' "$work/err" && ok 'an indexed regular file replaced by a symbolic link is refused, never followed' || { bad "a swapped entry exited $status"; cat "$work/out" "$work/err" >&2; }

new_repo notgit
rm -rf -- "$repo/.git"
status=0; guard "$repo" || status=$?
[[ "$status" == 2 ]] && ok 'a universe that cannot be listed is an error, never an empty set' || { bad "a missing git repository exited $status"; cat "$work/out" "$work/err" >&2; }

new_repo gone
printf '<?php\n' > "$repo/lib.txt"
track
rm "$repo/lib.txt"
status=0; guard "$repo" || status=$?
[[ "$status" == 2 ]] && grep -q 'lib.txt cannot be read' "$work/err" && ok 'a tracked file that cannot be read is an error' || { bad "a missing tracked file exited $status"; cat "$work/out" "$work/err" >&2; }

new_repo noroot
status=0; php "$root/scripts/find-unverified-php.php" "$repo" '' >"$work/out" 2>"$work/err" || status=$?
[[ "$status" == 2 ]] && ok 'no verified root is a usage error' || bad "a missing root exited $status"

[[ "$failed" == 0 ]] || exit 1
echo 'All controls of the own-source completeness guard passed.'
