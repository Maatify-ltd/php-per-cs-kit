#!/usr/bin/env bash
set -euo pipefail

# Compare two composer.lock files by exact package name and version: what the candidate added, changed or removed, and
# which of those lie in the dependency closure of the given root package ("tool-related": inside the closure, not a
# proof that every version change was necessary) or outside it ("unrelated"). jq only: the study keeps no maintained PHP.
# Usage: lock-diff.sh <before.lock> <after.lock> <root package name>
jq -n --slurpfile before "$1" --slurpfile after "$2" --arg root "$3" '
  def packages: (.packages + .["packages-dev"]) | map({key: .name, value: .version}) | from_entries;
  ($before[0] | packages) as $b
  | ($after[0] | packages) as $a
  | ($after[0] | (.packages + .["packages-dev"]) | map({key: .name, value: ((.require // {}) | keys)}) | from_entries) as $requires
  | (reduce range(0; 64) as $i ([$root]; (. + [.[] as $n | ($requires[$n] // [])[]]) | unique)) as $closure
  | {
      added:   ($a | with_entries(select($b[.key] == null))),
      changed: ($a | with_entries(select($b[.key] != null and $b[.key] != .value)) | with_entries(.value = ($b[.key] + " -> " + .value))),
      removed: ($b | with_entries(select($a[.key] == null))),
      unchanged: ($a | to_entries | map(select($b[.key] == .value)) | length)
    }
  | . as $r
  | $r + {unrelated_changes: (([$r.added, $r.changed, $r.removed] | map(keys) | add) - $closure - [$root])}
  | . + {counts: {added: (.added | length), changed: (.changed | length), removed: (.removed | length), unrelated: (.unrelated_changes | length)}}'
