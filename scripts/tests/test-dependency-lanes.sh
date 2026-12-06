#!/usr/bin/env bash
set -euo pipefail

# Controls for the two dependency lanes with a disposable specimen. The repository has no dependencies, so green CI
# alone cannot show that the lanes differ. The specimen offers vendor/probe 1.0.0 (PHP >= 8.4) and 2.0.0 (PHP >= 8.5)
# through one path repository, so resolution under the emulated minimum platform 8.4.0 selects 1.0.0 while resolution
# against an actual PHP 8.5 or later selects 2.0.0. The lane must also leave the checkout untouched, byte for byte,
# on success and on failure, and ignore a developer's global Composer platform setting.
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)"
for tool in php composer jq; do command -v "$tool" >/dev/null || { echo "$tool is required" >&2; exit 1; }; done
workspace="$(mktemp -d "${TMPDIR:-/tmp}/php-per-cs-kit-lanes.XXXXXXXX")"
trap 'rm -rf -- "$workspace"' EXIT
trap 'exit 1' HUP INT TERM
failed=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1" >&2; failed=1; }

specimen() { # specimen <name> <abandoned for 2.0.0: true|false>
  local dir="$workspace/$1"
  mkdir -p "$dir/scripts" "$dir/pkgs/a" "$dir/pkgs/b"
  cp "$root/scripts/verify-dependency-lane.sh" "$root/scripts/verify-dependency-policy.sh" "$dir/scripts/"
  jq -n '{name: "vendor/probe", version: "1.0.0", require: {php: ">=8.4"}}' > "$dir/pkgs/a/composer.json"
  jq -n --argjson abandoned "$2" '{name: "vendor/probe", version: "2.0.0", require: {php: ">=8.5"}, abandoned: $abandoned}' > "$dir/pkgs/b/composer.json"
  jq '.repositories = [{"type": "path", "url": "pkgs/*", "options": {"symlink": false}}, {"packagist.org": false}]
      | del(.["require-dev"], .autoload, .bin, .require["friendsofphp/php-cs-fixer"]) | .require["vendor/probe"] = "^1.0 || ^2.0"' "$root/composer.json" > "$dir/composer.json"
  # The lane has no opt-out: a specimen owns an explicit no-op hook, which the hook controls below replace or remove.
  mkdir -p "$dir/scripts/lane-checks"
  printf '#!/usr/bin/env bash\n# Specimen-owned no-op hook: the specimen has no repository checks.\ntrue\n' > "$dir/scripts/lane-checks/root.sh"
  echo "$dir"
}
lane() { bash "$1/scripts/verify-dependency-lane.sh" "$2" >"$1.$2.out" 2>&1; }
selected() { jq -r '.[0]["vendor/probe"] // "none"' < <(sed -n 's/^Resolved packages: //p' "$1.$2.out"); }

if php -r 'exit(PHP_VERSION_ID >= 80500 ? 0 : 1);'; then expected_highest=2.0.0; else expected_highest=1.0.0; fi

d="$(specimen lanes false)"; cp "$d/composer.json" "$d/composer.before"
lane "$d" highest && lane "$d" lowest || { bad 'a lane failed on the clean specimen'; cat "$d.highest.out" "$d.lowest.out" >&2; }
[[ "$(selected "$d" highest)" == "$expected_highest" ]] && ok "highest lane resolves vendor/probe $expected_highest on the actual platform" \
  || bad "highest lane selected $(selected "$d" highest), expected $expected_highest"
[[ "$(selected "$d" lowest)" == 1.0.0 ]] && ok 'lowest lane resolves vendor/probe 1.0.0 under the emulated minimum platform 8.4.0' \
  || bad "lowest lane selected $(selected "$d" lowest), expected 1.0.0"
grep -q 'effective actual PHP platform' "$d.highest.out" && grep -q 'technical minimum platform PHP 8.4.0' "$d.lowest.out" \
  && ok 'each lane records the platform it selected' || bad 'a lane did not record its selected platform'
cmp -s "$d/composer.json" "$d/composer.before" && [[ ! -e "$d/composer.lock" && ! -e "$d/vendor" ]] \
  && ok 'the checkout is unchanged after successful lanes, with no lock file or vendor/' || bad 'a lane modified the checkout'

# A global platform setting must not change the highest lane.
d="$(specimen global-platform false)"; mkdir -p "$workspace/globalhome"
printf '{"config": {"platform": {"php": "8.4.0"}}}\n' > "$workspace/globalhome/config.json"
status=0; COMPOSER_HOME="$workspace/globalhome" lane "$d" highest || status=$?
if [[ "$status" == 0 && "$(selected "$d" highest)" == "$expected_highest" ]]; then ok 'a global Composer platform setting does not mask the highest lane'
else bad "global platform setting changed the highest lane (selected $(selected "$d" highest))"; cat "$d.highest.out" >&2; fi

# Developer state: a preexisting local edit of composer.json survives byte for byte, on failure too.
d="$(specimen failing-lane true)"; jq '.description = "local developer edit"' "$d/composer.json" > "$d/c.json" && mv "$d/c.json" "$d/composer.json"
cp "$d/composer.json" "$d/composer.before"
if lane "$d" lowest; then ok 'the lowest lane ignores the abandoned 2.0.0 that its platform cannot install'; else bad 'lowest lane failed unexpectedly'; cat "$d.lowest.out" >&2; fi
if php -r 'exit(PHP_VERSION_ID >= 80500 ? 0 : 1);'; then
  if lane "$d" highest; then bad 'highest lane accepted an abandoned package'; else grep -qi abandoned "$d.highest.out" && ok 'a failing highest lane reports the abandoned package' || { bad 'failing lane failed for another reason'; cat "$d.highest.out" >&2; }; fi
fi
cmp -s "$d/composer.json" "$d/composer.before" && [[ ! -e "$d/composer.lock" && ! -e "$d/vendor" ]] \
  && ok 'a local edit of composer.json survives byte for byte after success and failure' || bad 'developer state changed'

# Installation paths: COMPOSER_VENDOR_DIR and COMPOSER_BIN_DIR survive an isolated COMPOSER_HOME, so the lane must
# not let them (or a vendor-dir/bin-dir in composer.json) move installation outside its disposable workspace.
d="$(specimen env-paths false)"; mkdir -p "$workspace/escape"
status=0; COMPOSER_VENDOR_DIR="$workspace/escape/vendor" COMPOSER_BIN_DIR="$workspace/escape/bin" lane "$d" highest || status=$?
if [[ "$status" == 0 && -z "$(ls -A "$workspace/escape")" && ! -e "$d/vendor" ]]; then ok 'COMPOSER_VENDOR_DIR and COMPOSER_BIN_DIR cannot move installation out of the workspace'
else bad "an installation path environment variable escaped the workspace (status $status)"; cat "$d.highest.out" >&2; fi
d="$(specimen manifest-paths false)"; mkdir -p "$workspace/escape2"
jq --arg v "$workspace/escape2/vendor" '.config["vendor-dir"] = $v' "$d/composer.json" > "$d/c.json" && mv "$d/c.json" "$d/composer.json"
status=0; lane "$d" highest || status=$?
if [[ "$status" != 0 && -z "$(ls -A "$workspace/escape2")" ]] && grep -q 'outside the workspace' "$d.highest.out"; then ok 'a vendor-dir outside the workspace in composer.json is refused before resolution'
else bad "a manifest vendor-dir was not refused (status $status)"; cat "$d.highest.out" >&2; fi

d="$(specimen weak-policy false)"
jq '.config.policy.advisories.block = false' "$d/composer.json" > "$d/c.json" && mv "$d/c.json" "$d/composer.json"
status=0; lane "$d" highest || status=$?
if [[ "$status" != 0 ]] && grep -q 'config.policy must equal' "$d.highest.out" && ! grep -qiE 'Updating dependencies|Lock file operations' "$d.highest.out"; then ok 'a weakened policy fails inside the workspace before any resolution'
else bad "a weakened policy was not stopped before resolution (status $status)"; cat "$d.highest.out" >&2; fi
d="$(specimen manifest-bin false)"; mkdir -p "$workspace/escape3"
jq --arg v "$workspace/escape3/bin" '.config["bin-dir"] = $v' "$d/composer.json" > "$d/c.json" && mv "$d/c.json" "$d/composer.json"
status=0; lane "$d" lowest || status=$?
if [[ "$status" != 0 && -z "$(ls -A "$workspace/escape3")" ]] && grep -q 'outside the workspace' "$d.lowest.out"; then ok 'a bin-dir outside the workspace in composer.json is refused before resolution'
else bad "a manifest bin-dir was not refused (status $status)"; cat "$d.lowest.out" >&2; fi

# Lane checks (hooks): a repository-owned hook runs inside the disposable workspace against the RESOLVED vendor/, receives
# the workspace, the repository root and the lane, and its failure fails the lane.
d="$(specimen hook-pass false)"
cat > "$d/scripts/lane-checks/root.sh" <<'HOOK'
#!/usr/bin/env bash
set -euo pipefail
[[ -f "$1/vendor/autoload.php" && -f "$1/composer.lock" && "$3" =~ ^(highest|lowest)$ && -f "$2/composer.json" ]] || exit 1
[[ "$1" != "$2" ]] || exit 1
echo "hook saw resolved vendor in $3 lane"
HOOK
if lane "$d" highest && grep -q 'hook saw resolved vendor in highest lane' "$d.highest.out"; then ok 'a lane hook runs in the workspace against the resolved vendor/ and gets the lane'
else bad 'the lane hook did not run against the resolved vendor/'; cat "$d.highest.out" >&2; fi
d="$(specimen hook-fail false)"
printf '#!/usr/bin/env bash\necho hook-failed >&2\nexit 1\n' > "$d/scripts/lane-checks/root.sh"
status=0; lane "$d" lowest || status=$?
if [[ "$status" != 0 ]] && grep -q 'hook-failed' "$d.lowest.out"; then ok 'a failing lane hook fails the lane'
else bad "a failing lane hook did not fail the lane (status $status)"; cat "$d.lowest.out" >&2; fi
d="$(specimen hook-absent false)"; rm "$d/scripts/lane-checks/root.sh"
status=0; lane "$d" highest || status=$?
if [[ "$status" != 0 ]] && grep -q 'required lane hook scripts/lane-checks/root.sh is missing or empty' "$d.highest.out"; then ok 'an absent required lane hook fails the lane even though resolution and audit pass'
else bad "an absent required lane hook did not fail the lane (status $status)"; cat "$d.highest.out" >&2; fi
# The lane has no opt-out: a variable inherited from a caller or the environment cannot make a missing hook pass.
for value in optional required 1 true; do
  status=0; PER_CS_KIT_LANE_HOOKS="$value" lane "$d" highest || status=$?
  if [[ "$status" != 0 ]] && grep -q 'is missing or empty' "$d.highest.out"; then ok "an inherited PER_CS_KIT_LANE_HOOKS=$value cannot opt a missing hook out"
  else bad "PER_CS_KIT_LANE_HOOKS=$value let a missing hook pass (status $status)"; cat "$d.highest.out" >&2; fi
done
# An empty hook, or one with only blanks and comments, is a no-op that runs nothing: it fails like a missing hook.
d="$(specimen hook-empty false)"; : > "$d/scripts/lane-checks/root.sh"
status=0; lane "$d" highest || status=$?
if [[ "$status" != 0 ]] && grep -q 'is missing or empty' "$d.highest.out"; then ok 'an empty lane hook fails the lane'
else bad "an empty lane hook passed (status $status)"; cat "$d.highest.out" >&2; fi
printf '#!/usr/bin/env bash\n\n   # only a comment\n\n' > "$d/scripts/lane-checks/root.sh"
status=0; PER_CS_KIT_LANE_HOOKS=optional lane "$d" highest || status=$?
if [[ "$status" != 0 ]] && grep -q 'is missing or empty' "$d.highest.out"; then ok 'a lane hook with only blanks and comments fails the lane, also under an inherited optional variable'
else bad "a comment-only lane hook passed (status $status)"; cat "$d.highest.out" >&2; fi
for real in root php-cs-fixer; do
  [[ -s "$root/scripts/lane-checks/$real.sh" ]] && ok "the real required hook scripts/lane-checks/$real.sh exists and is not empty" || bad "the real required hook $real.sh is missing or empty"
done
for manifest in ../escape /abs/path a/../b missing-dir; do
  status=0; bash "$d/scripts/verify-dependency-lane.sh" highest "$manifest" >"$d.manifest.out" 2>&1 || status=$?
  [[ "$status" == 2 ]] && ok "the manifest directory '$manifest' is refused" || bad "the manifest directory '$manifest' was not refused (status $status)"
done

exit "$failed"
