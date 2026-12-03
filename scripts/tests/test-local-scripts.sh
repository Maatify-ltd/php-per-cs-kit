#!/usr/bin/env bash
set -euo pipefail

# Regression controls for the local scripts: the whitespace check must see a defect wherever it hides, must not
# read a Git failure as "clean", and verify-local.sh must never delete developer state or claim full parity
# when it did not run every gate. Every case runs in a disposable repository or directory.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)"
for tool in git jq composer php; do command -v "$tool" >/dev/null || { echo "$tool is required" >&2; exit 1; }; done

workspace="$(mktemp -d "${TMPDIR:-/tmp}/php-per-cs-kit-local.XXXXXXXX")"
trap 'rm -rf -- "$workspace"' EXIT
trap 'exit 1' HUP INT TERM
export GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_SYSTEM=/dev/null
failed=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1" >&2; failed=1; }

new_repo() { # new_repo <name> [full]: a committed clean copy of the scripts
  local dir="$workspace/$1"
  mkdir -p "$dir/scripts"
  cp "$root"/scripts/*.sh "$dir/scripts/"
  if [[ "${2:-}" == full ]]; then
    # Everything the gates before the whitespace check read, so a run reaches the gate a case means to exercise.
    mkdir -p "$dir/scripts/tests" "$dir/.github/workflows" "$dir/docs"
    cp "$root/composer.json" "$dir/"
    cp -R "$root/docs/php-engineering-standards" "$root/docs/evidence" "$dir/docs/"
  fi
  git -C "$dir" init -q
  git -C "$dir" config user.email t@example.invalid
  git -C "$dir" config user.name t
  git -C "$dir" add -A
  git -C "$dir" commit -q -m base
  echo "$dir"
}
ws() { bash "$1/scripts/check-whitespace.sh" >"$1.out" 2>&1; }

d="$(new_repo ws-clean)"
if ws "$d"; then ok 'clean repository passes'; else bad 'clean repository rejected'; cat "$d.out" >&2; fi

d="$(new_repo ws-index)"; printf 'a\nb \n' > "$d/f.txt"; git -C "$d" add f.txt; git -C "$d" commit -q -m clean-baseline
printf 'a\nb\n' > "$d/f.txt"; git -C "$d" add f.txt; git -C "$d" commit -q -m clean
printf 'a\nc \n' > "$d/f.txt"; git -C "$d" add f.txt; printf 'a\nc\n' > "$d/f.txt"
if ws "$d"; then bad 'staged defect hidden by a clean working file was accepted'; else grep -q 'index against HEAD' "$d.out" && ok 'staged defect with a clean working file fails' || { bad 'staged defect failed for another reason'; cat "$d.out" >&2; }; fi

d="$(new_repo ws-worktree)"; printf 'x \n' > "$d/g.txt"; git -C "$d" add g.txt; git -C "$d" commit -q -m g --no-verify || true
git -C "$d" reset -q --hard HEAD~1 2>/dev/null || true
printf 'ok\n' > "$d/h.txt"; git -C "$d" add h.txt; git -C "$d" commit -q -m h; printf 'dirty \n' > "$d/h.txt"
if ws "$d"; then bad 'unstaged defect accepted'; else grep -q 'working tree against index' "$d.out" && ok 'unstaged defect fails' || { bad 'unstaged defect failed for another reason'; cat "$d.out" >&2; }; fi

d="$(new_repo ws-untracked)"; printf 'x \n' > "$d/u.txt"
if ws "$d"; then bad 'untracked defect accepted'; else grep -q 'untracked' "$d.out" && ok 'untracked defect fails' || { bad 'untracked defect failed for another reason'; cat "$d.out" >&2; }; fi

d="$(new_repo ws-committed)"; printf 'x \n' > "$d/c.txt"; git -C "$d" add c.txt; git -C "$d" commit -q -m c
if ws "$d"; then bad 'committed defect accepted'; else grep -q 'committed tree' "$d.out" && ok 'committed defect fails' || { bad 'committed defect failed for another reason'; cat "$d.out" >&2; }; fi

d="$(new_repo ws-upstream)"; mkdir -p "$d/docs/php-engineering-standards"; printf 'x \n' > "$d/docs/php-engineering-standards/pinned.md"
if ws "$d"; then ok 'the pinned upstream copy is excluded'; else bad 'the pinned upstream copy was checked'; cat "$d.out" >&2; fi

d="$workspace/not-a-repo"; mkdir -p "$d/scripts"; cp "$root/scripts/check-whitespace.sh" "$d/scripts/"
status=0; bash "$d/scripts/check-whitespace.sh" >"$d.out" 2>&1 || status=$?
if [[ "$status" == 1 ]] && grep -q 'ERROR' "$d.out"; then ok 'a Git operational failure is an error, not clean'; else bad "operational failure handled wrongly (status $status)"; cat "$d.out" >&2; fi

# verify-local.sh never deletes pre-existing developer state
for artifact in composer.lock vendor; do
  d="$(new_repo "local-preexisting-$artifact" full)"
  if [[ "$artifact" == vendor ]]; then mkdir "$d/vendor"; echo keep > "$d/vendor/marker"; else echo keep > "$d/composer.lock"; fi
  status=0; bash "$d/scripts/verify-local.sh" --without-lint >"$d.out" 2>&1 || status=$?
  marker="$d/$artifact"; [[ "$artifact" == vendor ]] && marker="$d/vendor/marker"
  if [[ "$status" == 1 && -f "$marker" && "$(cat "$marker")" == keep ]] && grep -q 'Refusing to run' "$d.out"; then
    ok "pre-existing $artifact is refused and preserved"
  else bad "pre-existing $artifact was not preserved (status $status)"; cat "$d.out" >&2; fi
done

# Dangling symlinks count as pre-existing state too
for artifact in composer.lock vendor; do
  d="$(new_repo "local-dangling-$artifact" full)"
  ln -s "$workspace/does-not-exist" "$d/$artifact"
  status=0; bash "$d/scripts/verify-local.sh" --without-lint >"$d.out" 2>&1 || status=$?
  if [[ "$status" == 1 && -L "$d/$artifact" && "$(readlink "$d/$artifact")" == "$workspace/does-not-exist" ]] && grep -q 'Refusing to run' "$d.out"; then
    ok "pre-existing dangling $artifact symlink is refused and preserved"
  else bad "dangling $artifact symlink was not preserved (status $status)"; cat "$d.out" >&2; fi
done

# An early gate failure leaves no disposable state behind and claims no success
d="$(new_repo local-early-failure full)"; printf 'x \n' > "$d/bad.txt"; git -C "$d" add bad.txt; git -C "$d" commit -q -m bad
status=0; bash "$d/scripts/verify-local.sh" --without-lint >"$d.out" 2>&1 || status=$?
if [[ "$status" != 0 && "$status" != 3 && ! -e "$d/composer.lock" && ! -e "$d/vendor" ]] && git -C "$d" diff --quiet -- composer.json \
  && grep -q 'FAIL (committed tree)' "$d.out" && ! grep -q 'Composer validate' "$d.out" && ! grep -q 'passed' "$d.out"; then
  ok 'an early whitespace failure stops at that gate, leaves nothing, and claims no success'
else bad "early failure handled wrongly (status $status)"; cat "$d.out" >&2; fi

# The PHP qualification reads the floors from the pinned standard and fails closed. A stub php reports a version.
stubphp="$workspace/stubphp"; mkdir -p "$stubphp"
cat > "$stubphp/php" <<'STUB'
#!/usr/bin/env bash
v="$STUB_PHP_VERSION"; IFS=. read -r a b c <<<"${v%%[!0-9.]*}"
case "$2" in
  'echo PHP_VERSION;') printf '%s' "$v" ;;
  'echo PHP_VERSION_ID;') printf '%s' "$((a * 10000 + b * 100 + c))" ;;
  'echo PHP_SAPI;') printf cli ;;
  'echo PHP_ZTS;') ;;
esac
STUB
chmod +x "$stubphp/php"
floor_case() { # floor_case <minor> <version> <expected: pass|fail>
  local d="$workspace/floor-$1-$2" status=0
  mkdir -p "$d/scripts" "$d/docs"
  cp "$root/scripts/check-php-floor.sh" "$d/scripts/"
  cp -R "$root/docs/php-engineering-standards" "$d/docs/"; cp -R "$root/docs/evidence" "$d/docs/"
  PATH="$stubphp:$PATH" STUB_PHP_VERSION="$2" bash "$d/scripts/check-php-floor.sh" "$1" >"$d.out" 2>&1 || status=$?
  if [[ "$3" == pass && "$status" == 0 ]] || [[ "$3" == fail && "$status" != 0 ]]; then ok "PHP $2 on minor $1 -> $3"
  else bad "PHP $2 on minor $1 expected $3 (status $status)"; cat "$d.out" >&2; fi
}
floor_case 8.4 8.4.27 fail; floor_case 8.4 8.4.28 pass; floor_case 8.5 8.5.12 fail; floor_case 8.5 8.5.13 pass
floor_case 8.5 8.5.14 pass; floor_case 8.4 8.5.13 fail; floor_case 8.6 8.6.0 pass; floor_case 8.6 8.6.1 fail
floor_case 8.5 8.5.13RC1 fail

# Mutated fixtures: the exact-token match, the readable table, and the snapshot identity all fail closed.
floor_mutation() { # floor_mutation <label> <minor> <version> <sed script on which file> <file> <expected>
  local label="$1" minor="$2" version="$3" file="$4" script="$5" expected="$6" status=0
  local d="$workspace/floor-mut-$label"
  mkdir -p "$d/scripts" "$d/docs"
  cp "$root/scripts/check-php-floor.sh" "$d/scripts/"
  cp -R "$root/docs/php-engineering-standards" "$d/docs/"; cp -R "$root/docs/evidence" "$d/docs/"
  sed -i.bak "$script" "$d/$file" && rm -f "$d/$file.bak"
  PATH="$stubphp:$PATH" STUB_PHP_VERSION="$version" bash "$d/scripts/check-php-floor.sh" "$minor" >"$d.out" 2>&1 || status=$?
  if [[ "$expected" == pass && "$status" == 0 ]] || [[ "$expected" == fail && "$status" != 0 ]]; then ok "$label -> $expected"
  else bad "$label expected $expected (status $status)"; cat "$d.out" >&2; fi
}
evidence=docs/evidence/php-8.6-security-evidence.md
standard=docs/php-engineering-standards/standards/php/PHP_RUNTIME_SECURITY_STANDARD.md
floor_mutation 'evidence lists 8x6x0 instead of 8.6.0 (regex lookalike)' 8.6 8.6.0 $evidence 's/`8\.6\.0`/`8x6x0`/' fail
floor_mutation 'evidence lists 8.6.0 among several versions' 8.6 8.6.0 $evidence 's/`8\.6\.0`/`8.6.0`, `8.6.1`/' pass
floor_mutation 'evidence lists only a prefix 8.6.00' 8.6 8.6.0 $evidence 's/`8\.6\.0`/`8.6.00`/' fail
floor_mutation 'evidence lacks its official source' 8.6 8.6.0 $evidence '/Official source/d' fail
floor_mutation 'floor section removed from the standard' 8.5 8.5.13 $standard 's/## 2\. Canonical PHP Security Patch Floors/## 2. Other/' fail
floor_mutation 'floor rows removed from the standard' 8.5 8.5.13 $standard '/^| 8\.[0-9]* | 8\./d' fail
floor_mutation 'floor raised in the pinned standard is enforced' 8.5 8.5.13 $standard 's/^| 8\.5 | 8\.5\.13 |/| 8.5 | 8.5.14 |/' fail

# The security-policy identity is required: a Git that cannot hash the pinned standard cannot qualify.
nogit="$workspace/nogit"; mkdir -p "$nogit"; printf '#!/usr/bin/env bash\nexit 1\n' > "$nogit/git"; chmod +x "$nogit/git"
d="$workspace/floor-nogit"; mkdir -p "$d/scripts" "$d/docs"; cp "$root/scripts/check-php-floor.sh" "$d/scripts/"; cp -R "$root/docs/php-engineering-standards" "$root/docs/evidence" "$d/docs/"
status=0; PATH="$nogit:$stubphp:$PATH" STUB_PHP_VERSION=8.5.13 bash "$d/scripts/check-php-floor.sh" 8.5 >"$d.out" 2>&1 || status=$?
if [[ "$status" != 0 ]] && grep -q 'Cannot establish the identity' "$d.out"; then ok 'an unobtainable policy identity fails instead of passing as unknown'; else bad "unobtainable policy identity passed (status $status)"; cat "$d.out" >&2; fi

# The mutation controls qualify only where the pipe operator parses: PHP 8.4 is explicitly unqualified (exit 3), never a failure of
# the script and never a success; 8.5 and later run them; unknown input is refused. verify-local.sh honours that as a reduced run.
mutation_case() { # mutation_case <minor> <expected status>
  local status=0
  bash "$root/scripts/check-mutation-host.sh" "$1" >"$workspace/mutation-$1.out" 2>&1 || status=$?
  if [[ "$status" == "$2" ]]; then ok "mutation host PHP $1 -> exit $2"; else bad "mutation host PHP $1 expected $2 (status $status)"; cat "$workspace/mutation-$1.out" >&2; fi
}
mutation_case 8.4 3; mutation_case 8.5 0; mutation_case 8.6 0; mutation_case 8.3 2; mutation_case garbage 2
grep -q 'UNQUALIFIED' "$workspace/mutation-8.4.out" && ok 'the 8.4 notice says UNQUALIFIED' || bad 'the 8.4 notice is not explicit'
grep -q 'check-mutation-host.sh' "$root/scripts/verify-local.sh" && grep -q 'mutation == 0' "$root/scripts/verify-local.sh" && ok 'verify-local.sh turns an unqualified mutation host into a reduced run' || bad 'verify-local.sh does not honour the mutation host'

# A missing actionlint fails the full run; a reduced run is never reported as full parity
farm="$workspace/bin"; mkdir -p "$farm"
for tool in php composer jq git bash env grep sed tr wc uname dirname cat mktemp rm mkdir cp awk sort head tail cut date; do
  path="$(command -v "$tool" 2>/dev/null || true)"; [[ -n "$path" ]] && ln -sf "$path" "$farm/$tool"
done
d="$(new_repo local-no-actionlint full)"
status=0; PATH="$farm" bash "$d/scripts/verify-local.sh" >"$d.out" 2>&1 || status=$?
if [[ "$status" == 1 ]] && grep -q 'Missing prerequisite: actionlint' "$d.out"; then ok 'missing actionlint fails the full run'; else bad "missing actionlint handled wrongly (status $status)"; cat "$d.out" >&2; fi
grep -q 'REDUCED RUN' "$root/scripts/verify-local.sh" && grep -q 'exit 3' "$root/scripts/verify-local.sh" && ok 'the reduced run is explicit and exits 3' || bad 'the reduced run is not explicit'

exit "$failed"
