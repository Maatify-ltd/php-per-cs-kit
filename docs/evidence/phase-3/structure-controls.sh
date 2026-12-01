#!/usr/bin/env bash
set -euo pipefail

# Phase 3 controls for F5-03: a suppressed edit must (1) sit in its structural context, (2) be the expected edit only,
# and (3) preserve every non-whitespace token, including string contents. The real tool never produces an edit in the
# wrong context or with a changed token, so stub tools inject exactly those edits: each stub performs ONE rule-specific
# regular-expression edit on the copy it is given, only in the lane of its rule, and nothing else. Positive controls use
# the real tool. A project-level configuration file must not change any verdict.
#   structure-controls.sh
source "$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)/control-lib.sh"
# write_stub <name> <rule>: reads the PHP edit (variables $pattern, $replacement) from stdin
write_stub() {
  { printf '<?php\n$d = end($argv); $rules = implode(" ", $argv);\n'
    printf 'if (!str_contains($rules, "\\"%s\\":{") && !str_contains($rules, "\\"%s\\":true")) { exit(0); }\n' "$2" "$2"
    cat
    printf 'foreach (glob($d . "/*.php") as $f) { file_put_contents($f, preg_replace($pattern, $replacement, file_get_contents($f))); }\n'
  } > "$tmp/$1"
}

# 1. context: a blank line before a #[ line is only the permitted pattern inside a parameter list
project "$tmp/param" P.php "$H"$'function combine(\n    #[Load]\n    string $foo,\n\n    #[Load]\n    string $bar,\n): string {\n    return $foo . $bar;\n}'
expect "positive (real tool): the blank line before a parameter attribute is accepted" 0 "$tmp/param"
project "$tmp/members" M.php "$H"$'final class Probe\n{\n    #[Marker]\n    public int $a = 1;\n\n    #[Marker]\n    public int $b = 2;\n}'
write_stub stub-mas-members method_argument_space <<'PHP'
$pattern = '~(\$a = 1;)\n\n(\s*#\[)~'; $replacement = "\$1\n\$2";
PHP
FIXER="$tmp/stub-mas-members" expect "a deleted blank line before #[ OUTSIDE a parameter list (class members) is a violation" 8 "$tmp/members"

# 2. context: a joined multi-line attribute is only the permitted pattern on an anonymous class
project "$tmp/anon" A.php "$H"$'$a = new\n    #[Marker(\n        name: \'value\',\n    )]\n    class {\n        public int $value = 1;\n    };'
expect "positive (real tool): the multi-line anonymous-class attribute is accepted" 0 "$tmp/anon"
project "$tmp/named" N.php "$H"$'#[Marker(\n    name: \'value\',\n)]\nfinal class Named\n{\n    public int $value = 1;\n}'
write_stub stub-cd-named class_definition <<'PHP'
$pattern = '~#\[Marker\(\s+name: \'value\',\s+\)\]~'; $replacement = "#[Marker(name: 'value', )]";
PHP
FIXER="$tmp/stub-cd-named" expect "a joined attribute on a NAMED class (not an anonymous class) is a violation" 8 "$tmp/named"

# 3. token preservation: the same join with a changed string literal is not suppressed
project "$tmp/strings" S.php "$H"$'$a = new\n    #[Marker(\n        name: \'a  b\',\n    )]\n    class {\n        public int $value = 1;\n    };'
write_stub stub-cd-changes-token class_definition <<'PHP'
$pattern = '~#\[Marker\(\s+name: \'a  b\',\s+\)\]~'; $replacement = "#[Marker(name: 'a b', )]";
PHP
FIXER="$tmp/stub-cd-changes-token" expect "a join that changes a string literal (spaces inside quotes) is a violation" 8 "$tmp/strings"
write_stub stub-cd-keeps-token class_definition <<'PHP'
$pattern = '~#\[Marker\(\s+name: \'a  b\',\s+\)\]~'; $replacement = "#[Marker(name: 'a  b', )]";
PHP
FIXER="$tmp/stub-cd-keeps-token" expect "the same join that keeps the string literal is accepted" 0 "$tmp/strings"

# 3b. numeric token fusion and comment whitespace: removing whitespace is not token preservation
project "$tmp/num" Num.php "$H"$'$a = new\n    #[Marker(\n        value: 1 . 2,\n    )]\n    class {\n        public int $value = 1;\n    };'
expect "positive (real tool): a multi-line attribute with 1 . 2 is joined and accepted" 0 "$tmp/num"
write_stub stub-cd-fuses-number class_definition <<'PHP'
$pattern = '~#\[Marker\(\s+value: 1 \. 2,\s+\)\]~'; $replacement = "#[Marker(value: 1.2, )]";
PHP
FIXER="$tmp/stub-cd-fuses-number" expect "a join that fuses 1 . 2 into the float 1.2 is a violation" 8 "$tmp/num"
project "$tmp/cmt" Cmt.php "$H"$'$a = new\n    #[Marker(\n        value: 1, /* a  b */\n    )]\n    class {\n        public int $value = 1;\n    };'
expect "positive (real tool): a multi-line attribute with a block comment is joined and accepted" 0 "$tmp/cmt"
write_stub stub-cd-changes-comment class_definition <<'PHP'
$pattern = '~#\[Marker\(\s+value: 1, /\* a  b \*/\s+\)\]~'; $replacement = "#[Marker(value: 1, /* a b */ )]";
PHP
FIXER="$tmp/stub-cd-changes-comment" expect "a join that changes whitespace inside a comment is a violation" 8 "$tmp/cmt"
write_stub stub-cd-squeezes-spaces class_definition <<'PHP'
$pattern = '~#\[Marker\(\s+value: 1 \. 2,\s+\)\]~'; $replacement = "#[Marker(value: 1. 2, )]";
PHP
FIXER="$tmp/stub-cd-squeezes-spaces" expect "a join that changes operator spacing inside the line is a violation (exact, not normalized)" 8 "$tmp/num"

# 4. the expected edit only: an extra change in the same block as the permitted deletion is not suppressed
write_stub stub-mas-extra method_argument_space <<'PHP'
$pattern = '~,\n\n(\s*#\[Load\]\n\s*string \$bar)~'; $replacement = ",\n\$1 /* extra */";
PHP
FIXER="$tmp/stub-mas-extra" expect "an extra change in the same block as the permitted deletion is a violation" 8 "$tmp/param"

# 5. configuration: a project-level tool configuration must not change any verdict
project "$tmp/config" Probe.php "$H"$'function f($a ,$b): void\n{\n    echo 1;\n}'
printf '<?php\n\nreturn (new PhpCsFixer\\Config())->setRules(["@PER-CS3x0" => true, "method_argument_space" => false]);\n' > "$tmp/config/.php-cs-fixer.dist.php"
printf '{"name":"study/project","require":{"php":"^8.4"}}\n' > "$tmp/config/composer.json"
expect "a project configuration that disables a rule does not hide a violation" 8 "$tmp/config"
exit "$failed"
