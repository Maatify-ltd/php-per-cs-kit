#!/usr/bin/env bash
set -euo pipefail

# Phase 3 evidence: operational properties of the composed strategy-B prototype (differential-b.sh): non-mutating from
# start to finish on pass and on fail, deterministic classification, fail-closed on every tool or input error, no cache
# or other file left in the project, paths with spaces, and a documented exit-code contract (0 accept, 8 violations,
# 2 error). Tool failures are simulated with stub binaries, so no Docker is needed.
#   operational-controls.sh   (needs PHP_CS_FIXER for the real-tool cases)
here="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
real="${PHP_CS_FIXER:?set PHP_CS_FIXER}"
tmp="$(mktemp -d "${TMPDIR:-/tmp}/p3-ops.XXXXXXXX")"; trap 'rm -rf -- "$tmp"' EXIT
failed=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1" >&2; failed=1; }
tree() { (cd "$1" && find . -type f -print0 | sort -z | xargs -0 shasum -a 256 | shasum -a 256 | cut -d' ' -f1); }
b() { PHP_CS_FIXER="${FIXER:-$real}" "$here/differential-b.sh" "$@"; }
valid='<?php

declare(strict_types=1);

final class Probe
{
    public function run(int $a): int
    {
        return $a + 1;
    }
}
'
invalid="${valid/return \$a + 1;/return \$a+1;}"
project() { mkdir -p "$1/src"; printf '%s' "$2" > "$1/src/Probe.php"; }

# 1. non-mutating, on accept and on reject, and nothing is left in the project (no cache file)
project "$tmp/pass" "$valid"; project "$tmp/fail" "$invalid"
for p in pass fail; do
  before="$(tree "$tmp/$p")"; st=0; b "$tmp/$p" >/dev/null 2>&1 || st=$?; after="$(tree "$tmp/$p")"
  [[ "$before" == "$after" ]] && ok "the project is byte-identical after a $p run (exit $st)" || bad "the project changed during a $p run"
done
[[ -z "$(find "$tmp/pass" "$tmp/fail" -name '.php-cs-fixer*' -o -name '*.cache')" ]] && ok 'no cache or tool file is left in the project' || bad 'a cache file was left in the project'

# 2. exit-code contract
st=0; b "$tmp/pass" >/dev/null 2>&1 || st=$?; [[ "$st" == 0 ]] && ok 'a conforming project exits 0' || bad "a conforming project exited $st"
st=0; b "$tmp/fail" >/dev/null 2>&1 || st=$?; [[ "$st" == 8 ]] && ok 'a project with a violation exits 8' || bad "a violation exited $st"

# 3. deterministic: the same input gives byte-identical output, from another working directory and another TMPDIR
o1="$(b "$tmp/fail" 2>&1 || true)"; o2="$(cd / && TMPDIR="$tmp" b "$tmp/fail" 2>&1 || true)"
[[ "$o1" == "$o2" ]] && ok 'classification output is identical across working directories and TMPDIR' || bad 'classification output differs between runs'

# 4. paths with spaces
project "$tmp/with space" "$invalid"; st=0; b "$tmp/with space" >/dev/null 2>&1 || st=$?
[[ "$st" == 8 ]] && ok 'a project path with spaces is handled' || bad "a path with spaces exited $st"

# 5. fail closed: every tool or input error is exit 2, never 0 and never 8
stub() { printf '<?php\n%s\n' "$2" > "$tmp/$1"; } # the tool is a PHP script, so stubs are PHP scripts
expect_error() { # expect_error <name> <fixer path or stub> <project>
  local st=0; FIXER="$2" b "$3" >/dev/null 2>&1 || st=$?
  [[ "$st" == 2 ]] && ok "$1 fails closed (exit 2)" || bad "$1 exited $st instead of 2"
}
stub tool-crash 'exit(255);'
stub tool-refuse 'fwrite(STDERR, "PHP CS Fixer currently supports PHP syntax only up to PHP 8.5\n"); exit(1);'
stub tool-lint-error 'exit(4);'
stub tool-config-error 'exit(32);'
stub tool-killed 'posix_kill(getmypid(), 9);'
expect_error 'a tool crash' "$tmp/tool-crash" "$tmp/pass"
expect_error 'a tool that refuses the PHP version' "$tmp/tool-refuse" "$tmp/pass"
expect_error 'a lint error reported by the tool' "$tmp/tool-lint-error" "$tmp/pass"
expect_error 'a tool configuration error' "$tmp/tool-config-error" "$tmp/pass"
expect_error 'a tool killed by a signal' "$tmp/tool-killed" "$tmp/pass"
expect_error 'a missing tool binary' "$tmp/does-not-exist" "$tmp/pass"
mkdir -p "$tmp/nosrc"; expect_error 'a project without src' "$real" "$tmp/nosrc"
project "$tmp/syntax" '<?php
function broken( {
'; expect_error 'a source file with a syntax error' "$real" "$tmp/syntax"
exit "$failed"
