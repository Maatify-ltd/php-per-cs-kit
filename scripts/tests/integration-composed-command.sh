#!/usr/bin/env bash
set -euo pipefail

# Real-tool integration of the composed command (P4-04): bin/per-cs-kit.php against the installed base tool, over scratch trees.
# Every case asserts the exit status and a finding, and that the verified tree is byte-identical afterwards (the command only reads).
#   integration-composed-command.sh <php-cs-fixer executable>
tool="${1:?php-cs-fixer executable}"
root="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)"
work="$(mktemp -d "${TMPDIR:-/tmp}/per-cs-kit-composed.XXXXXXXX")"
trap 'rm -rf -- "$work"' EXIT
failed=0
ok() { echo "PASS: $1"; }
bad() { echo "FAIL: $1" >&2; failed=1; }
fingerprint() { (cd "$1" && find . -type f -print0 | sort -z | xargs -0 shasum -a 256 | shasum -a 256); }
GOOD='<?php

declare(strict_types=1);

$value = 1;
'
# check <name> <expected exit> <expected output pattern> <tree> -- <arguments...>
check() {
  local name="$1" expected="$2" pattern="$3" tree="$work/$4"; shift 5
  local before after status=0
  before="$(fingerprint "$tree")"
  (cd "$tree" && php "$root/bin/per-cs-kit.php" check "$@") >"$work/out" 2>"$work/err" || status=$?
  after="$(fingerprint "$tree")"
  if [[ "$status" == "$expected" ]] && grep -Eq -- "$pattern" "$work/out" "$work/err" && [[ "$before" == "$after" ]]; then
    ok "$name (exit $expected, tree unchanged)"
  else
    bad "$name: exit $status (wanted $expected), tree $([[ "$before" == "$after" ]] && echo unchanged || echo CHANGED)"; cat "$work/out" "$work/err" >&2
  fi
}

mkdir -p "$work/declared/src" "$work/declared/views" "$work/declared-ok/src" "$work/declared-ok/views" "$work/rootform/src" "$work/rootform/file:/src" "$work/forms/src" "$work/positions/src" "$work/mixed-tpl/src" "$work/mixed-tpl-ok/src" "$work/ordinary-markup/src" "$work/extless/src" "$work/extless-ok/src" "$work/ordinary/src" "$work/good/src" "$work/bad/src" "$work/compile/src" "$work/mixed/src" "$work/empty/src" "$work/suffix/src" "$work/syntaxerror/src"
printf '%s' "$GOOD" > "$work/good/src/a.php"
printf '<?php\n\ndeclare(strict_types=1);\n\nfinal class Empty_ extends \\RuntimeException {}\n' > "$work/good/src/Empty.php"
printf '<?php\n$a=1;\n' > "$work/bad/src/a.php"
printf '<?php\n\nbreak;\n' > "$work/compile/src/a.php"
printf '%s' "$GOOD" > "$work/mixed/src/a.php"; printf '<?php\n$a=1;\n' > "$work/mixed/src/b.php"; printf '<?php\n\nbreak;\n' > "$work/mixed/src/c.php"
printf 'nothing\n' > "$work/empty/src/readme.txt"
printf '%s' "$GOOD" > "$work/suffix/src/a.php"; printf '<?php echo 1; ?>\n' > "$work/suffix/src/view.phtml"
printf '%s' "$GOOD" > "$work/extless/src/a.php"; printf '#!/usr/bin/env php\n<?php\n\nbreak;\n' > "$work/extless/src/console"
printf '%s' "$GOOD" > "$work/extless-ok/src/a.php"; printf '#!/usr/bin/env php\n<?php\n\ndeclare(strict_types=1);\n' > "$work/extless-ok/src/tool"
cat > "$work/forms/src/a.php" <<'FORMS'
<?php

declare(strict_types=1);

/* note */
final class A extends \RuntimeException {}

abstract class B implements \Countable, \Stringable {}

interface I extends \Countable {}

trait T {}

enum E {}

#[\Attribute]
/* note */
class C {}

$anonymous = new /* note */ class {};
$withParent = new class extends \Exception {};
$readonly = new /* note */ readonly class {};
FORMS
cat > "$work/positions/src/a.php" <<'POSITIONS'
<?php

declare(strict_types=1);

if (true):
    class A {}
endif;

switch (1) {
    case 1:
        class B {}
        break;
}

start:
class C {}

class /* note */ D {}
POSITIONS
printf '%s' "$GOOD" > "$work/rootform/src/a.php"; printf '%s' "$GOOD" > "$work/rootform/file:/src/a.php"
printf '%s' "$GOOD" > "$work/mixed-tpl/src/a.php"; printf '<html>\n<?php break; ?>\n</html>\n' > "$work/mixed-tpl/src/page.html"
printf '%s' "$GOOD" > "$work/mixed-tpl-ok/src/a.php"; printf '<ul><?php foreach ([1] as $i): ?><li><?= $i ?></li><?php endforeach; ?></ul>\n' > "$work/mixed-tpl-ok/src/view.html"
printf '%s' "$GOOD" > "$work/ordinary-markup/src/a.php"; printf '<html><body>text</body></html>\n' > "$work/ordinary-markup/src/plain.html"; printf '<pre>&lt;?php break;</pre>\n' > "$work/ordinary-markup/src/escaped.html"; printf '# N\n\n```php\n<?php break;\n```\n' > "$work/ordinary-markup/src/notes.md"
printf '%s' "$GOOD" > "$work/ordinary/src/a.php"; printf '#!/bin/sh\nexec php a.php\n' > "$work/ordinary/src/run"; printf '# Notes\n\n```php\n<?php\n```\n' > "$work/ordinary/src/notes.md"; printf '{}\n' > "$work/ordinary/src/data.json"
printf '%s' "$GOOD" > "$work/declared/src/a.php"; printf '%s' "$GOOD" > "$work/declared/views/v.php"; printf '<html>\n<?php break; ?>\n</html>\n' > "$work/declared/views/page.tpl"; printf '<html>\n<?php break; ?>\n</html>\n' > "$work/declared/views/plain"
printf '%s' "$GOOD" > "$work/declared-ok/src/a.php"; printf '%s' "$GOOD" > "$work/declared-ok/views/v.php"; printf '%s' "$GOOD" > "$work/declared-ok/views/page.tpl"
printf '%s' "$GOOD" > "$work/syntaxerror/src/a.php"; printf '<?php\n$x = (;\n' > "$work/syntaxerror/src/b.php"

check 'a conforming tree, with an empty-bodied class, is accepted by all eight checks' 0 'required checks executed: 8 of 8' good -- --tool="$tool" src
check 'a base-preset difference is a violation' 8 'VIOLATION STRATEGY_B_BASE_RULE_DIFFERENCE src/a.php' bad -- --tool="$tool" src
check 'a source that parses but does not compile is an error' 2 'ERROR PHP_SYNTAX_INVALID src/a.php:3' compile -- --tool="$tool" src
check 'a source that does not parse is an error' 2 'ERROR PARSE_FAILURE src/b.php' syntaxerror -- --tool="$tool" src
check 'a mixed tree reports every file and exits with the worst outcome' 2 'VIOLATION STRATEGY_B_BASE_RULE_DIFFERENCE src/b.php' mixed -- --tool="$tool" src
grep -q 'ERROR PHP_SYNTAX_INVALID src/c.php:3' "$work/out" && ok 'the mixed tree also names the compile failure' || bad 'the mixed tree lost a finding'
check 'a tree without PHP is not a success' 3 'EMPTY_INVENTORY src' empty -- --tool="$tool" src
check 'a PHP-associated suffix is reported, never dropped silently' 3 'UNRESOLVED PHP_SUFFIX_NOT_SELECTED src/view.phtml' suffix -- --tool="$tool" src
check 'a compliant file beside a malformed extensionless PHP script is not a success' 3 'UNRESOLVED PHP_SOURCE_NOT_SELECTED src/console' extless -- --tool="$tool" src
check 'a conforming extensionless PHP script is reported too: it was not examined' 3 'UNRESOLVED PHP_SOURCE_NOT_SELECTED src/tool' extless-ok -- --tool="$tool" src
check 'an empty directory argument is refused, not read as the current directory' 2 'ROOT_PATH_REFUSED' rootform -- --tool="$tool" ''
check 'a wrapper-shaped directory argument is refused, not read as its local lookalike' 2 'ROOT_PATH_REFUSED' rootform -- --tool="$tool" file://src
check 'valid relative forms are still accepted' 0 'required checks executed: 8 of 8' rootform -- --tool="$tool" ./src/
check 'every named empty class-like form (with comments and attributes) and the comment-separated anonymous classes pass all eight checks' 0 'required checks executed: 8 of 8' forms -- --tool="$tool" src
check 'a named empty class after an alternative-syntax colon, a case and a label, and with a comment before its name, passes all eight checks' 0 'required checks executed: 8 of 8' positions -- --tool="$tool" src
check 'a compliant file beside a maintained HTML/PHP template that does not compile is not a success' 3 'UNRESOLVED PHP_SOURCE_NOT_SELECTED src/page.html' mixed-tpl -- --tool="$tool" src
check 'a conforming HTML/PHP template is reported too: it was not examined' 3 'UNRESOLVED PHP_SOURCE_NOT_SELECTED src/view.html' mixed-tpl-ok -- --tool="$tool" src
check 'ordinary HTML, escaped examples and Markdown with a PHP example are data, not a finding' 0 'required checks executed: 8 of 8' ordinary-markup -- --tool="$tool" src
check 'ordinary files and prose that mention PHP are data, not a finding' 0 'required checks executed: 8 of 8' ordinary -- --tool="$tool" src
check 'a mixed template under an unconventional name is not found without a declaration (no blanket claim)' 0 'required checks executed: 8 of 8' declared -- --tool="$tool" src views
check 'the same files declared with --php-source are reported as not examined, never a success' 3 'UNRESOLVED PHP_SOURCE_NOT_SELECTED views/page.tpl' declared -- --tool="$tool" --php-source=views/page.tpl --php-source=views/plain src views
grep -q 'UNRESOLVED PHP_SOURCE_NOT_SELECTED views/plain' "$work/out" && ok 'the extensionless declared file is reported too' || bad 'the declared extensionless file is missing from the report'
check 'a conforming declared file under a name the lanes do not select is unresolved, not accepted' 3 'RESULT UNRESOLVED exit=3 diagnostics=1' declared-ok -- --tool="$tool" --php-source=views/page.tpl src views
check 'a declaration that names no file of the roots is an error' 2 'ERROR PHP_SOURCE_DECLARATION_UNMATCHED views/gone.tpl' declared-ok -- --tool="$tool" --php-source=views/gone.tpl src views
check 'declaring a selected .php file removes none of its real findings' 8 'VIOLATION STRATEGY_B_BASE_RULE_DIFFERENCE src/a.php' bad -- --tool="$tool" --php-source=src/a.php src
printf '#!/bin/sh\nexit 1\n' > "$work/failing-tool"; chmod +x "$work/failing-tool"
check 'a tool that fails is an error and no lane is counted' 2 'required checks executed: 4 of 8' good -- --tool="$work/failing-tool" src
check 'a missing tool is an error' 2 'php-cs-fixer executable was not found' good -- --tool="$work/no-such-tool" src

# The launcher found through a symbolic link, the way Composer links vendor/bin/per-cs-kit.
mkdir -p "$work/link/vendor/bin"; ln -s "$root/bin/per-cs-kit" "$work/link/vendor/bin/per-cs-kit"
status=0; (cd "$work/good" && "$work/link/vendor/bin/per-cs-kit" check --tool="$tool" src) >"$work/out" 2>"$work/err" || status=$?
[[ "$status" == 0 ]] && grep -q 'RESULT ACCEPTED exit=0' "$work/out" && ok 'the launcher runs through a symbolic link' || { bad "the launcher exited $status"; cat "$work/out" "$work/err" >&2; }

# Output is deterministic.
(cd "$work/mixed" && php "$root/bin/per-cs-kit.php" check --tool="$tool" src) >"$work/first" 2>&1 || true
(cd "$work/mixed" && php "$root/bin/per-cs-kit.php" check --tool="$tool" src) >"$work/second" 2>&1 || true
cmp -s "$work/first" "$work/second" && ok 'two runs print identical output' || bad 'the output differs between runs'

[[ "$failed" == 0 ]] || exit 1
echo 'PASS: composed command integration'
