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
