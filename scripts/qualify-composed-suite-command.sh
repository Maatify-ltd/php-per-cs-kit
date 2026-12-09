#!/usr/bin/env bash
# The verification command that the suite runner starts (P5-01): the real `per-cs-kit check`, unchanged, with a per-fixture copy of its
# output, standard error and status, and the proof that THIS invocation left the checkout and the records it was given byte-identical
# (the same fingerprint as scripts/tests/integration-composed-command.sh).
#
# Fail closed: every step must succeed. The marker `ok` (the proof of preservation) is written only after the fingerprints before and
# after were both computed successfully and are equal and the saved output and standard error exist; any other outcome (a fingerprint
# or a record that cannot be prepared, an output that cannot be produced, a changed tree) leaves no `ok` marker and an exit status that
# is not the status of the command (98 for an aborted invocation, 99 for a changed tree), which the runner rejects.
#
# Environment: KIT_CLI (the installed command) and LOGS (the directory of the saved results). Working directory: the checkout.
set -euo pipefail

completed=no
name=baseline
finish() {
  if [[ "$completed" != yes ]]; then
    rm -f -- "$LOGS/$name.preserved"
    echo "suite-command: the invocation of '$name' was aborted before its preservation proof" >&2
    exit 98
  fi
}
trap finish EXIT

fingerprint() { find . -type f -print0 | LC_ALL=C sort -z | xargs -0 shasum -a 256 | shasum -a 256; }

fixture="$(cd src && ls per-cs-fixture-*.php 2>/dev/null | head -n1 || true)"
name="${fixture:-baseline}"
name="${name%.php}"
rm -f -- "$LOGS/$name.out" "$LOGS/$name.err" "$LOGS/$name.status" "$LOGS/$name.preserved" "$LOGS/$name.records"
# The records of the marked fixtures, exactly as prepared, but only the one of the fixture that is present: the command reports a record
# that matches no occurrence as Unresolved (RECORD_UNUSED), so a records file that names a file that is not there would fail the
# baseline run that the runner makes before injecting anything (the F-P5-01-1 finding of the evidence).
awk -F'\t' -v target="src/$fixture" '$1 == target' records.txt > "$LOGS/$name.records"
tree_before="$(fingerprint)"
records_before="$(shasum -a 256 < "$LOGS/$name.records")"
status=0
"$KIT_CLI" check --records="$LOGS/$name.records" src >"$LOGS/$name.out" 2>"$LOGS/$name.err" || status=$?
tree_after="$(fingerprint)"
records_after="$(shasum -a 256 < "$LOGS/$name.records")"
[[ -f "$LOGS/$name.out" && -f "$LOGS/$name.err" && -n "$tree_before" && -n "$records_before" ]]
printf '%s\n' "$status" > "$LOGS/$name.status"
if [[ "$tree_before" == "$tree_after" && "$records_before" == "$records_after" ]]; then
  echo ok > "$LOGS/$name.preserved"
else
  echo changed > "$LOGS/$name.preserved"
  status=99
fi
cat "$LOGS/$name.out"
completed=yes
exit "$status"
