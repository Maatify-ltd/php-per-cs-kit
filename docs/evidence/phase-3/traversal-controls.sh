#!/usr/bin/env bash
set -euo pipefail

# Phase 3 controls for F5-01: the checker must examine EVERY file, and a traversal, comparison, diff or tool error is
# an error (exit 2), never an accept and never a style result (8). Real tool for the positive and mixed cases;
# one-line PHP stubs only to inject tool misbehavior deterministically.
#   traversal-controls.sh   (B_SCRIPT=<older copy> to show that the control fails against it)
source "$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)/control-lib.sh"
clear_switch="$H$(switch $'        // Deliberate fall-through\n')"
missing_switch="$H$(switch '')"

# the F5-01 reproduction: a permitted pattern in A.php must not stop the examination before Z.php
project "$tmp/az" A.php "$clear_switch" Z.php "$missing_switch"
expect "a violation in the LAST file is reported after a suppressed block in an earlier file" 8 "$tmp/az"
project "$tmp/za" A.php "$missing_switch" Z.php "$clear_switch"
expect "a violation in the FIRST file is reported when a later file only has a permitted pattern" 8 "$tmp/za"
project "$tmp/amz" A.php "$clear_switch" M.php "$missing_switch" Z.php "$clear_switch"
expect "a violation in the middle file is reported" 8 "$tmp/amz"
project "$tmp/allfp" A.php "$clear_switch" B.php "$clear_switch" Z.php "$clear_switch"
expect "several files with only permitted patterns are accepted" 0 "$tmp/allfp"

# errors are errors
project "$tmp/unreadable" A.php "$clear_switch" Z.php "$clear_switch"; chmod 000 "$tmp/unreadable/src/Z.php"
expect "an unreadable source file is an error" 2 "$tmp/unreadable"; chmod 644 "$tmp/unreadable/src/Z.php"
project "$tmp/link" A.php "$clear_switch"; ln -s A.php "$tmp/link/src/Link.php"
expect "a symbolic link inside src is refused" 2 "$tmp/link"
mkdir -p "$tmp/srclink-real/src"; printf '%s' "$clear_switch" > "$tmp/srclink-real/src/A.php"; mkdir -p "$tmp/srclink"; ln -s "$tmp/srclink-real/src" "$tmp/srclink/src"
expect "a src directory that is a symbolic link is refused" 2 "$tmp/srclink"
project "$tmp/added" A.php "$clear_switch"
stub tool-adds-file '$d = end($argv); file_put_contents($d . "/Added.php", "<?php\n");'
FIXER="$tmp/tool-adds-file" expect "a file added by the tool is an error" 2 "$tmp/added"
project "$tmp/removed" A.php "$clear_switch" Z.php "$clear_switch"
stub tool-removes-file '$d = end($argv); @unlink($d . "/Z.php");'
FIXER="$tmp/tool-removes-file" expect "a file removed by the tool is an error" 2 "$tmp/removed"
project "$tmp/cmp-error" A.php "$clear_switch"
stub tool-locks-output '$d = end($argv); if (str_contains(implode(" ", $argv), "\"@PER-CS3x0\":true")) { chmod($d . "/A.php", 0); }'
FIXER="$tmp/tool-locks-output" expect "a comparison failure on the other-rules copy is an error, not a style violation" 2 "$tmp/cmp-error"
project "$tmp/diff-error" A.php "$clear_switch"
stub tool-locks-rule-output '$d = end($argv); if (str_contains(implode(" ", $argv), "no_break_comment\":true")) { chmod($d . "/A.php", 0); }'
FIXER="$tmp/tool-locks-rule-output" expect "a diff failure on a rule lane is an error" 2 "$tmp/diff-error"

# unclassifiable diff output and unsupported inputs are errors, never accepts
realdiff="$(command -v diff)"; mkdir -p "$tmp/bin"
make_diff_stub() { # make_diff_stub <body for -U1 calls>
  printf '#!/usr/bin/env bash\nif [[ " $* " == *" -U1 "* ]]; then\n%s\nelse exec %s "$@"; fi\n' "$1" "$realdiff" > "$tmp/bin/diff"; chmod +x "$tmp/bin/diff"
}
project "$tmp/unclass" A.php "$clear_switch"
make_diff_stub 'echo "Binary files a and b differ"; exit 1'
PATH="$tmp/bin:$PATH" expect "a diff that reports only a binary-file notice (status 1) is an error" 2 "$tmp/unclass"
make_diff_stub 'printf -- "--- a\n+++ b\n"; exit 1'
PATH="$tmp/bin:$PATH" expect "a diff status 1 with no recognized hunk is an error" 2 "$tmp/unclass"
make_diff_stub 'printf -- "--- a\n+++ b\n@@ -1,1 +1,1 @@\n-x\n+y\n\\ No newline at end of file\n"; exit 1'
PATH="$tmp/bin:$PATH" expect "a diff with an unrecognized line (no-newline marker) is an error" 2 "$tmp/unclass"
rm -f "$tmp/bin/diff"
project "$tmp/unreadable-dir" A.php "$clear_switch"; mkdir "$tmp/unreadable-dir/src/sub"; printf 'x\n' > "$tmp/unreadable-dir/src/sub/a.txt"; chmod 000 "$tmp/unreadable-dir/src/sub"
expect "a traversal failure (unreadable subdirectory) is an error" 2 "$tmp/unreadable-dir"; chmod 755 "$tmp/unreadable-dir/src/sub"
project "$tmp/fifo" A.php "$clear_switch"; mkfifo "$tmp/fifo/src/pipe"
expect "a special file (named pipe) is refused" 2 "$tmp/fifo"
project "$tmp/newline-name" A.php "$clear_switch"; : > "$tmp/newline-name/src/$(printf 'bad\nname').php"
expect "a file name with a newline is refused" 2 "$tmp/newline-name"
project "$tmp/binary" A.php "$clear_switch"; printf 'a\000b\n' > "$tmp/binary/src/Data.bin"
expect "a file with a NUL byte is refused" 2 "$tmp/binary"
exit "$failed"
