#!/usr/bin/env bash
set -euo pipefail

# Tells whether the mutation controls can qualify on a PHP minor.
#
#   check-mutation-host.sh <8.4|8.5|8.6>        (default: the minor of the php on PATH)
#
# Exit 0: the pipe operator parses natively (PHP 8.5 and later), so every mutant, the pipe mutants included, can be killed by
# an assertion: the mutation controls run. Exit 3: PHP 8.4 parses no pipe operator, so the pipe mutants cannot be killed there
# and a run would fail on a mutant that proves nothing; the controls are UNQUALIFIED on this minor, are not attempted, and the
# caller must not report success for them (CI runs them on 8.5). Exit 2: unrecognised input.
minor="${1:-$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')}"
case "$minor" in
  8.5 | 8.[6-9] | 8.[1-9][0-9] | 9.*) echo "mutation controls: supported host PHP $minor" ;;
  8.4)
    echo "mutation controls: UNQUALIFIED on PHP $minor (the pipe operator does not parse here, so the pipe mutants cannot be killed; run them on PHP 8.5 or newer). Not attempted." >&2
    exit 3
    ;;
  *) echo "unsupported or unknown PHP minor: $minor" >&2; exit 2 ;;
esac
