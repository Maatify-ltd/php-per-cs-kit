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

# F10-05: an indexed PHP source missing beneath a verified root must not make the tracked universe look complete.
new_repo missing
printf '<?php\n' > "$repo/src/b.php"
printf '#!/usr/bin/env php\n<?php\n' > "$repo/src/tool"
printf '{}\n' > "$repo/src/data.json"
track
rm "$repo/src/b.php"
status=0; guard "$repo" || status=$?
[[ "$status" == 2 ]] && grep -q 'src/b.php is a tracked PHP source under a verified root but is missing from the working tree' "$work/err" && ok 'an indexed PHP file missing under a verified root is an error while another valid file remains' || { bad "a missing indexed PHP file under a root exited $status"; cat "$work/out" "$work/err" >&2; }
git -C "$repo" checkout -q -- src/b.php; rm "$repo/src/tool"
status=0; guard "$repo" || status=$?
[[ "$status" == 2 ]] && grep -q 'src/tool is a tracked PHP source under a verified root but is missing' "$work/err" && ok 'a missing indexed extensionless script that starts as PHP is an error too' || { bad "a missing extensionless script exited $status"; cat "$work/out" "$work/err" >&2; }
git -C "$repo" checkout -q -- src/tool; rm "$repo/src/data.json"
status=0; guard "$repo" || status=$?
[[ "$status" == 0 && ! -s "$work/err" ]] && ok 'a missing indexed ordinary data file under a root is not a finding' || { bad "a missing data file exited $status"; cat "$work/out" "$work/err" >&2; }
git -C "$repo" rm -q --cached src/b.php; rm "$repo/src/b.php"
git -C "$repo" checkout -q -- src/data.json 2>/dev/null || true
status=0; guard "$repo" || status=$?
[[ "$status" == 0 && ! -s "$work/err" ]] && ok 'a genuine staged deletion is no longer tracked and is not a finding' || { bad "a staged deletion exited $status"; cat "$work/out" "$work/err" >&2; }
new_repo specimen-gone
printf '<?php\nbreak;\n' > "$repo/docs/evidence/phase-3/specimen.php"
track
rm "$repo/docs/evidence/phase-3/specimen.php"
status=0; guard "$repo" || status=$?
[[ "$status" == 0 ]] && ok 'the deliberate Phase 3 specimens stay outside the guard, present or not' || { bad "a missing specimen exited $status"; cat "$work/out" "$work/err" >&2; }

# F10-05: a tracked regular file reached through a directory replaced by a symbolic link is never read.
new_repo ancestor
mkdir -p "$repo/tools/legacy" "$repo/safe"
printf '#!/usr/bin/env php\n<?php\nbreak;\n' > "$repo/tools/legacy/console"
printf 'ordinary text\n' > "$repo/safe/console"
track
rm -rf "$repo/tools/legacy"
ln -s ../safe "$repo/tools/legacy"
status=0; guard "$repo" || status=$?
[[ "$status" == 2 ]] && grep -q 'tools/legacy/console is reached through the symbolic link tools/legacy' "$work/err" && ok 'a tracked file behind a substituted ancestor directory is refused before it is read' || { bad "a substituted ancestor exited $status"; cat "$work/out" "$work/err" >&2; }
new_repo ancestor-root
mkdir -p "$repo/src/sub" "$repo/elsewhere"
printf '<?php\n' > "$repo/src/sub/c.php"
track
rm -rf "$repo/src/sub"
ln -s ../elsewhere "$repo/src/sub"
status=0; guard "$repo" || status=$?
[[ "$status" == 2 ]] && grep -q 'src/sub/c.php is reached through the symbolic link src/sub' "$work/err" && ok 'a substituted ancestor directory under a verified root is refused too' || { bad "a substituted ancestor under a root exited $status"; cat "$work/out" "$work/err" >&2; }

# F10-05-R2: the actual entry kind is reconciled with the index mode before an entry is treated as covered or skipped.
new_repo kind-dir
printf '<?php\n' > "$repo/src/b.php"
printf '{}\n' > "$repo/src/data.json"
track
rm "$repo/src/b.php"; mkdir "$repo/src/b.php"
status=0; guard "$repo" || status=$?
[[ "$status" == 2 ]] && grep -q 'src/b.php is a tracked PHP source under a verified root but its working tree entry is not a regular file' "$work/err" && ok 'a directory at the path of an indexed PHP file cannot stand in for it' || { bad "a directory replacing an indexed PHP file exited $status"; cat "$work/out" "$work/err" >&2; }
rmdir "$repo/src/b.php"; git -C "$repo" checkout -q -- src/b.php; rm "$repo/src/data.json"; mkdir "$repo/src/data.json"
status=0; guard "$repo" || status=$?
[[ "$status" == 0 && ! -s "$work/err" ]] && ok 'a directory at the path of an indexed ordinary data file is not a finding' || { bad "a directory replacing a data file exited $status"; cat "$work/out" "$work/err" >&2; }

new_repo kind-link
mkdir -p "$repo/tools"
printf 'ordinary text\n' > "$repo/note.txt"
ln -s ../note.txt "$repo/tools/console"
track
rm "$repo/tools/console"
printf '#!/usr/bin/env php\n<?php\nbreak;\n' > "$repo/tools/console"
status=0; guard "$repo" || status=$?
[[ "$status" == 1 ]] && grep -qx 'UNVERIFIED tools/console' "$work/out" && ok 'a regular PHP file that replaces an indexed link outside the roots is found, not skipped' || { bad "a regular PHP file replacing an indexed link exited $status"; cat "$work/out" "$work/err" >&2; }
printf 'ordinary text\n' > "$repo/tools/console"
status=0; guard "$repo" || status=$?
[[ "$status" == 0 && ! -s "$work/out" ]] && ok 'an ordinary file that replaces an indexed link is not a finding' || { bad "an ordinary file replacing an indexed link exited $status"; cat "$work/out" "$work/err" >&2; }

# Byte-preserving names: two distinct tracked names that differ only by a space before a line feed. A line-oriented capture of the
# NUL-delimited listing trims the first name's trailing space and reads the second one twice, so the PHP file was never seen.
new_repo names
mkdir -p "$repo/tools"
printf '<?php\nbreak;\n' > "$repo/tools/script "$'\n'"plain"
printf 'ordinary data\n' > "$repo/tools/script"$'\n'"plain"
track
status=0; guard "$repo" || status=$?
[[ "$status" == 1 && "$(wc -l < "$work/out" | tr -d ' ')" == 1 ]] && grep -qxF 'UNVERIFIED tools/script \x0Aplain' "$work/out" && [[ ! -s "$work/err" ]] \
  && ok 'two tracked names that differ only by a space before a line feed are two entries: the PHP one is found, the data one is not' \
  || { bad "the names that differ by a space before a line feed exited $status"; cat "$work/out" "$work/err" >&2; }

gitlink() {
  new_repo "gitlink-$1"
  mkdir -p "$repo/$(dirname -- "$2")"
  git -C "$repo" update-index --add --cacheinfo "160000,1234567890123456789012345678901234567890,$2"
}
gitlink outside external/submodule
status=0; guard "$repo" || status=$?
[[ "$status" == 2 ]] && grep -q 'external/submodule is a submodule: its content cannot be inspected' "$work/err" && ok 'a submodule outside the roots is an error' || { bad "a submodule outside the roots exited $status"; cat "$work/out" "$work/err" >&2; }
gitlink inside src/submodule
status=0; guard "$repo" || status=$?
[[ "$status" == 2 ]] && grep -q 'src/submodule is a submodule: its content cannot be inspected' "$work/err" && ok 'a submodule under a verified root is the same error, not a skip' || { bad "a submodule under a root exited $status"; cat "$work/out" "$work/err" >&2; }
git -C "$repo" update-index --force-remove src/submodule
status=0; guard "$repo" || status=$?
[[ "$status" == 0 ]] && ok 'a submodule removed from the index is no longer a finding' || { bad "a removed submodule exited $status"; cat "$work/out" "$work/err" >&2; }
gitlink specimen docs/evidence/phase-3/submodule
status=0; guard "$repo" || status=$?
[[ "$status" == 0 ]] && ok 'the deliberate Phase 3 exclusion also covers a submodule there' || { bad "a Phase 3 submodule exited $status"; cat "$work/out" "$work/err" >&2; }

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
