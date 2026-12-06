#!/usr/bin/env bash
set -euo pipefail

# Tells whether the composed verification of the repository's own PHP (which runs the base tool) can run natively on a PHP minor.
#
#   check-own-source-host.sh <8.4|8.5|8.6>        (default: the minor of the php on PATH)
#
# Exit 0: supported host (8.4, 8.5): the check can run. Exit 3: the pinned base tool does not run natively on this minor
# (PHP 8.6 and later; DEC-005 release gate), so the verification is UNQUALIFIED here: it is not attempted, no unsupported
# version flag is used, and the caller must not report success for it. Exit 2: unrecognised input.
# CI runs the verification on 8.4 and 8.5 only; the PHP 8.6 core lane is paired with it, never replaced by it.
# An inherited PHP_CS_FIXER_IGNORE_ENV (set, even empty) lets the tool skip its own environment checks, which is the unsupported
# mode that DEC-005 forbids as a way to run on an unqualified PHP: it is refused, never honoured and never silently scrubbed.
if [[ -n "${PHP_CS_FIXER_IGNORE_ENV+set}" ]]; then
  echo 'own-source verification: refused, PHP_CS_FIXER_IGNORE_ENV is set (unsupported-mode override; DEC-005)' >&2
  exit 2
fi
minor="${1:-$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')}"
case "$minor" in
  8.4 | 8.5) echo "own-source verification: supported host PHP $minor" ;;
  8.[6-9] | 8.[1-9][0-9] | 9.*)
    echo "own-source verification: UNQUALIFIED on PHP $minor (the pinned base tool is not supported natively here; DEC-005 release gate). Not attempted." >&2
    exit 3
    ;;
  *) echo "unsupported or unknown PHP minor: $minor" >&2; exit 2 ;;
esac
