#!/usr/bin/env bash
set -euo pipefail

# Controls for scripts/report-own-source-constructs.php: it must find every construct whose obligation the raw preset
# cannot verify, must not count strings or comments that only mention one, and must refuse an empty input.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)"
work="$(mktemp -d "${TMPDIR:-/tmp}/per-cs-kit-report.XXXXXXXX")"
trap 'rm -rf -- "$work"' EXIT
failed=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1" >&2; failed=1; }
report() { php "$root/scripts/report-own-source-constructs.php" "$1" >"$work/out" 2>&1; }

mkdir -p "$work/clean/src" "$work/clean/tests" "$work/clean/scripts"
printf '<?php\n// switch #[x] |> yield from new class\n$s = "switch |> #[x] yield from new class";\n' > "$work/clean/src/a.php"
status=0; report "$work/clean" || status=$?
[[ "$status" == 0 ]] && ok 'strings and comments that only mention constructs are not counted' || { bad 'a mention in a string or comment was counted'; cat "$work/out" >&2; }

constructs=('switch (1) { case 1: break; }' '$o = new class {};' '$o = new readonly class {};' '#[A] function f() {}' 'function g() { yield from []; }')
if php -r 'exit(PHP_VERSION_ID >= 80500 ? 0 : 1);'; then
  constructs+=('$r = "a" |> trim(...);')
else
  echo 'SKIP: the pipe operator cannot be parsed on this PHP (needs 8.5); the report refuses such a source instead (checked below)'
fi
for construct in "${constructs[@]}"; do
  mkdir -p "$work/hit/src" "$work/hit/tests" "$work/hit/scripts"
  printf '<?php\n%s\n' "$construct" > "$work/hit/src/a.php"
  status=0; report "$work/hit" || status=$?
  [[ "$status" == 1 ]] && grep -q '^FOUND src/a.php:2 ' "$work/out" && ok "found: $construct" || { bad "not found: $construct (status $status)"; cat "$work/out" >&2; }
done

printf '<?php\n$x = ;\n' > "$work/clean/src/broken.php"
status=0; report "$work/clean" || status=$?
[[ "$status" == 2 ]] && ok 'a source the running PHP cannot parse is refused, never reported as clean' || bad "an unparsable source exited $status"
rm "$work/clean/src/broken.php"

if ! php -r 'exit(PHP_VERSION_ID >= 80500 ? 0 : 1);'; then
  printf '<?php\n$r = "a" |> trim(...);\n' > "$work/clean/src/pipe.php"
  status=0; report "$work/clean" || status=$?
  [[ "$status" == 2 ]] && grep -q 'cannot parse' "$work/out" && ok 'the unsupported pipe operator on this PHP is refused explicitly, not skipped' || { bad "an unsupported pipe source exited $status"; cat "$work/out" >&2; }
  rm "$work/clean/src/pipe.php"
fi

printf '<?php\n' > "$work/clean/src/Upper.PHP"
status=0; report "$work/clean" || status=$?
[[ "$status" == 2 ]] && grep -q 'lower-case suffix' "$work/out" && ok 'an alternate-case PHP suffix is refused, so no file escapes one of the checks' || { bad "an upper-case suffix exited $status"; cat "$work/out" >&2; }
rm "$work/clean/src/Upper.PHP"
ln -s a.php "$work/clean/src/link.php"
status=0; report "$work/clean" || status=$?
[[ "$status" == 2 ]] && ok 'a symbolic link named like PHP is refused' || bad "a symlinked PHP name exited $status"
rm "$work/clean/src/link.php"

for minor in 8.4 8.5; do
  bash "$root/scripts/check-own-source-host.sh" "$minor" >/dev/null 2>&1 && ok "own-source verification is supported on PHP $minor" || bad "own-source raw check refused on PHP $minor"
done
for minor in 8.6 8.7 9.0; do
  status=0; bash "$root/scripts/check-own-source-host.sh" "$minor" >/dev/null 2>&1 || status=$?
  [[ "$status" == 3 ]] && ok "own-source verification is explicitly UNQUALIFIED (exit 3) on PHP $minor" || bad "PHP $minor gave status $status, expected 3"
done
for minor in 8.3 7.4 junk 8.; do
  status=0; bash "$root/scripts/check-own-source-host.sh" "$minor" >/dev/null 2>&1 || status=$?
  [[ "$status" == 2 ]] && ok "unknown minor '$minor' is refused" || bad "unknown minor '$minor' gave status $status"
done

# The tool's environment-check bypass (an unsupported mode, DEC-005) is refused wherever the tool would be started.
for minor in 8.4 8.5 8.6; do
  status=0; PHP_CS_FIXER_IGNORE_ENV=1 bash "$root/scripts/check-own-source-host.sh" "$minor" >/dev/null 2>&1 || status=$?
  [[ "$status" == 2 ]] && ok "an inherited PHP_CS_FIXER_IGNORE_ENV is refused on PHP $minor (never an unsupported-mode run)" || bad "PHP $minor with the override gave status $status, expected 2"
done
status=0; PHP_CS_FIXER_IGNORE_ENV= bash "$root/scripts/check-own-source-host.sh" 8.5 >/dev/null 2>&1 || status=$?
[[ "$status" == 2 ]] && ok 'an empty but set PHP_CS_FIXER_IGNORE_ENV is refused too' || bad "an empty override gave status $status, expected 2"
status=0; PHP_CS_FIXER_IGNORE_ENV=1 bash "$root/scripts/lane-checks/php-cs-fixer.sh" "$work" "$root" highest >"$work/out" 2>&1 || status=$?
[[ "$status" == 1 ]] && grep -q 'unsupported-mode override is refused' "$work/out" && ok 'the own-source lane hook refuses the override before starting the tool' || bad "the lane hook with the override gave status $status"

mkdir -p "$work/empty/src" "$work/empty/tests" "$work/empty/scripts"
status=0; report "$work/empty" || status=$?
[[ "$status" == 2 ]] && ok 'an input without PHP files is refused, not reported as clean' || bad "an empty input exited $status"
status=0; php "$root/scripts/report-own-source-constructs.php" "$work/missing" >/dev/null 2>&1 || status=$?
[[ "$status" == 2 ]] && ok 'a missing root is refused' || bad "a missing root exited $status"
exit "$failed"
