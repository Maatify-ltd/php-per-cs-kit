#!/usr/bin/env bash
set -euo pipefail

# Controls for scripts/evidence-self-scan.php (F9-12): a scan that covered no file, or whose git inventory failed, is never a
# success. The scan runs on scratch repositories through its optional repository-root argument.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)"
work="$(mktemp -d "${TMPDIR:-/tmp}/per-cs-kit-selfscan.XXXXXXXX")"
trap 'rm -rf -- "$work"' EXIT
failed=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1" >&2; failed=1; }
run() { php "$root/scripts/evidence-self-scan.php" "$@" >"$work/out" 2>"$work/err"; }
repo() { # repo <dir>: a scratch repository with no commit needed (ls-files reads the index)
  mkdir -p "$1"; git -C "$1" init -q; git -C "$1" config user.email t@example.invalid; git -C "$1" config user.name t
}

repo "$work/excluded"; mkdir -p "$work/excluded/docs/evidence/phase-3"
printf '<?php\n\n$x = 1;\n' > "$work/excluded/docs/evidence/phase-3/a.php"; git -C "$work/excluded" add -A
status=0; run "$work/excluded" || status=$?
[[ "$status" == 2 ]] && grep -q 'no tracked PHP file is in scope' "$work/err" && ok 'a tracked list that is entirely excluded scans nothing and fails (exit 2)' || { bad "an empty scope exited $status"; cat "$work/out" "$work/err" >&2; }

repo "$work/empty"
status=0; run "$work/empty" || status=$?
[[ "$status" == 2 ]] && grep -q 'list of tracked PHP files is empty' "$work/err" && ok 'a repository with no tracked PHP file fails (exit 2)' || bad "no tracked file exited $status"

status=0; run "$work/not-a-repository" || status=$?
[[ "$status" == 2 ]] && grep -q 'git ls-files exited with status' "$work/err" && ok 'a failing git inventory fails (exit 2), never a scan of nothing' || bad "a git failure exited $status"

repo "$work/normal"
printf '<?php\n\n$x = 1;\n' > "$work/normal/a.php"; git -C "$work/normal" add -A
status=0; run "$work/normal" || status=$?
[[ "$status" == 0 ]] && grep -q '^files scanned: 1$' "$work/out" && grep -q '^findings: 0$' "$work/out" && ok 'a repository with one in-scope file is scanned and passes' || { bad "a normal scan exited $status"; cat "$work/out" "$work/err" >&2; }

printf '<?php\n\n$x = (;\n' > "$work/normal/b.php"; git -C "$work/normal" add -A
status=0; run "$work/normal" || status=$?
[[ "$status" == 2 ]] && grep -q '^files not scanned: 1$' "$work/out" && ok 'a file that does not parse still fails the scan (exit 2)' || bad "an unparsable file exited $status"

repo "$work/mixed"; mkdir -p "$work/mixed/docs/evidence/phase-3"
printf '<?php\n\n$x = 1;\n' > "$work/mixed/docs/evidence/phase-3/a.php"; printf '<?php\n\n$y = 2;\n' > "$work/mixed/b.php"; git -C "$work/mixed" add -A
status=0; run "$work/mixed" || status=$?
[[ "$status" == 0 ]] && grep -q '^files scanned: 1$' "$work/out" && ok 'the Phase 3 exclusion is kept while another file is scanned' || bad "a mixed scope exited $status"

# A tracked path whose working-tree entry is no longer a regular file (F9-12-R20): a directory reads as an empty string and
# would parse as an empty file, so it must be refused before reading and counted as not scanned (exit 2). A genuinely empty regular
# file is a valid source and stays scanned. A symlink and a named pipe follow the source inventory's policy (refused, never read).
repo "$work/directory"
printf '<?php\n\n$x = 1;\n' > "$work/directory/ok.php"; printf '<?php\n\n$x = 1;\n' > "$work/directory/a.php"; git -C "$work/directory" add -A
rm "$work/directory/a.php"; mkdir "$work/directory/a.php"
status=0; run "$work/directory" || status=$?
[[ "$status" == 2 ]] && grep -q '^files scanned: 1$' "$work/out" && grep -q '^files not scanned: 1$' "$work/out" && grep -q 'a.php is not a regular file' "$work/err" \
  && ok 'a tracked path replaced by a directory is not scanned and fails (exit 2)' \
  || { bad "a directory in place of a file exited $status"; cat "$work/out" "$work/err" >&2; }

repo "$work/emptyfile"
: > "$work/emptyfile/a.php"; git -C "$work/emptyfile" add -A
status=0; run "$work/emptyfile" || status=$?
[[ "$status" == 0 ]] && grep -q '^files scanned: 1$' "$work/out" && grep -q '^files not scanned: 0$' "$work/out" \
  && ok 'a genuinely empty regular file is scanned and passes' || { bad "an empty regular file exited $status"; cat "$work/out" "$work/err" >&2; }

repo "$work/symlink"
printf '<?php\n\n$x = 1;\n' > "$work/symlink/real.php"; git -C "$work/symlink" add -A
rm "$work/symlink/real.php"; printf '<?php\n\n$x = 1;\n' > "$work/symlink/target.txt"; ln -s target.txt "$work/symlink/real.php"
printf '<?php\n\n$y = 1;\n' > "$work/symlink/b.php"; git -C "$work/symlink" add b.php
status=0; run "$work/symlink" || status=$?
[[ "$status" == 2 ]] && grep -q '^files not scanned: 1$' "$work/out" && ok 'a tracked path replaced by a symbolic link is refused and fails (exit 2)' \
  || { bad "a symbolic link in place of a file exited $status"; cat "$work/out" "$work/err" >&2; }

repo "$work/pipe"
printf '<?php\n\n$x = 1;\n' > "$work/pipe/a.php"; git -C "$work/pipe" add -A
rm "$work/pipe/a.php"; mkfifo "$work/pipe/a.php"
status=0; run "$work/pipe" || status=$?
[[ "$status" == 2 ]] && grep -q 'a.php is not a regular file' "$work/err" && ok 'a tracked path replaced by a named pipe is refused without being read (exit 2)' \
  || { bad "a named pipe in place of a file exited $status"; cat "$work/out" "$work/err" >&2; }

# Partial output with a failing exit status: a stand-in `git` prints a valid-looking file name and exits 7. The scan must not read
# the partial list as an inventory.
mkdir -p "$work/stub"
printf '#!/bin/sh\nprintf "a.php\\0"\nexit 7\n' > "$work/stub/git"; chmod +x "$work/stub/git"
status=0; PATH="$work/stub:$PATH" run "$work/normal" || status=$?
[[ "$status" == 2 ]] && grep -q 'git ls-files exited with status 7' "$work/err" && ! grep -q '^files scanned' "$work/out" \
  && ok 'partial git output with a nonzero exit status fails (exit 2) before anything is scanned' \
  || { bad "partial git output exited $status"; cat "$work/out" "$work/err" >&2; }

[[ "$failed" == 0 ]] || exit 1
echo 'PASS: evidence self-scan controls'
