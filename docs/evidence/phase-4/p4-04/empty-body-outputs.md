# P4-04 evidence: empty class-like bodies and the proposed `EmptyClassBodyBrace` edit

**Status: PROPOSED adjustment, undecided.** DEC-008 part 2 enumerates two permitted Strategy B contexts (parameter-attribute blank-line deletion, anonymous-class attribute join). `EmptyClassBodyBrace` would be a third. It is implemented and tested in this branch so that its effect can be judged, but no decision permits it; the Owner decides whether this narrow edit, or another standards-compliant solution under DEC-008, is adopted. Nothing here activates a decision.

## 1. The standards obligation

PER Coding Style (php-fig `per-coding-style` specification text, read from its repository master on the day of this work; the exact 3.1 pin of the central standard is to be confirmed by the Lead against the manifest):

- §4.1: "The opening brace for the class MUST go on its own line, and MUST NOT be preceded or followed by a blank line." It states no empty-body exception for classes.
- §4.4: the `{}` abbreviation on the same line applies to "a function or method" with no statements or comments, not to a class-like declaration.
- §8 (anonymous classes) permits the brace on the `class` line; named classes do not have that permission.

Read literally, an empty-bodied named class-like must have its `{` on its own line (`class A` / `{` / `}`). The unmodified `@PER-CS3x0` preset disagrees: its `single_line_empty_body` rule joins it back to `class A {}`, which §4.1 does not state. The kit's contract is "the unmodified preset, plus the proven false-positive handling", so the two layouts below cannot both satisfy the isolated `class_definition` rule and the preset. This is evidence about the tool, not a claim about which layout the standard wants beyond the quoted text.

## 2. Summary (all outputs below were produced by the real tool 3.95.32 on PHP 8.5.13, not by the unit tests)

| Layout | isolated `class_definition` | `other_rules` (preset minus the two displaced rules) | unmodified `@PER-CS3x0` | Strategy B class_definition / other_rules |
|---|---|---|---|---|
| `class A {}` (inline) | exit 8: rewrites to `class A` + `{}` on the next line | exit 0, no change | exit 0, no change | accepted with one counted edit (`EmptyClassBodyBrace`) / accepted |
| `class A` / `{` / `}` (own lines) | exit 0, no change | exit 8: joins to `class A {}` (`single_line_empty_body`) | exit 8 | accepted, no edit / `STRATEGY_B_BASE_RULE_DIFFERENCE` |

The same two rows hold for all six claimed forms: `class`, `final class ... extends`, `abstract class ... implements` (two interfaces), `interface ... extends`, `trait`, and `enum ...: string implements`. Without the pattern the inline layout fails the `class_definition` lane with `STRATEGY_B_UNCLASSIFIED_EDIT` and the own-line layout fails the base-preset lane, so no layout passes the composed command.

Controls (section 4): anonymous classes, an empty method body and an empty function body produce no edit and are not claimed; an empty class beside a forbidden method-argument edit keeps that edit rejected (`STRATEGY_B_UNCLASSIFIED_EDIT` in the `method_argument_space` lane); an empty class beside a non-whitespace change keeps it rejected (`STRATEGY_B_TOKEN_DIFFERENCE`). The unit tests (`tests/Unit/StrategyBLaneTest.php`) additionally pin the pattern's exact shape (one line break and spaces, original gap without a line break, comment or member makes the body non-empty, anonymous classes with attributes and `readonly`).

Reproduction: each case was generated with the lane's own configuration (`ProcessFixerRunner::configuration`), `fix --dry-run --diff` on a copy of the file, and the unmodified preset with `--rules=@PER-CS3x0`; the verdict lines come from `StrategyBLane::verify` with the real runner.

## 3. Raw outputs


### inline `class A {}`

```php
<?php

class A {}
```

isolated `class_definition` lane, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.
   1) copy/a.php
      ---------- begin diff ----------
--- copy/a.php
+++ copy/a.php
@@ -1,3 +1,4 @@
 <?php

-class A {}
+class A
+{}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.009 seconds, 16.00 MB memory used
```

isolated `other_rules` lane, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.

Found 0 of 1 files that can be fixed in 0.003 seconds, 16.00 MB memory used
```

unmodified `@PER-CS3x0`, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default.
Running analysis on 7 cores with 10 files per process.
Rules from configuration have been overridden by rules provided as command argument.

Found 0 of 1 files that can be fixed in 0.003 seconds, 16.00 MB memory used
```

Strategy B verdicts:

```
class_definition: accepted (changed files 1, accepted edits 1)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: accepted (changed files 0, accepted edits 0)
```

### own-line `class A` + `{`,`}`

```php
<?php

class A
{
}
```

isolated `class_definition` lane, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.

Found 0 of 1 files that can be fixed in 0.003 seconds, 16.00 MB memory used
```

isolated `other_rules` lane, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.
   1) copy/a.php
      ---------- begin diff ----------
--- copy/a.php
+++ copy/a.php
@@ -1,5 +1,3 @@
 <?php

-class A
-{
-}
+class A {}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.003 seconds, 16.00 MB memory used
```

unmodified `@PER-CS3x0`, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default.
Running analysis on 7 cores with 10 files per process.
Rules from configuration have been overridden by rules provided as command argument.
   1) a.php
      ---------- begin diff ----------
--- a.php
+++ a.php
@@ -1,5 +1,3 @@
 <?php

-class A
-{
-}
+class A {}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.005 seconds, 16.00 MB memory used
```

Strategy B verdicts:

```
class_definition: accepted (changed files 0, accepted edits 0)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: STRATEGY_B_BASE_RULE_DIFFERENCE (changed files 1, accepted edits 0)
```

### inline `final class A extends \RuntimeException {}`

```php
<?php

final class A extends \RuntimeException {}
```

isolated `class_definition` lane, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.
   1) copy/a.php
      ---------- begin diff ----------
--- copy/a.php
+++ copy/a.php
@@ -1,3 +1,4 @@
 <?php

-final class A extends \RuntimeException {}
+final class A extends \RuntimeException
+{}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.004 seconds, 16.00 MB memory used
```

isolated `other_rules` lane, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.

Found 0 of 1 files that can be fixed in 0.004 seconds, 16.00 MB memory used
```

unmodified `@PER-CS3x0`, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default.
Running analysis on 7 cores with 10 files per process.
Rules from configuration have been overridden by rules provided as command argument.

Found 0 of 1 files that can be fixed in 0.003 seconds, 16.00 MB memory used
```

Strategy B verdicts:

```
class_definition: accepted (changed files 1, accepted edits 1)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: accepted (changed files 0, accepted edits 0)
```

### own-line `final class A extends \RuntimeException` + `{`,`}`

```php
<?php

final class A extends \RuntimeException
{
}
```

isolated `class_definition` lane, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.

Found 0 of 1 files that can be fixed in 0.003 seconds, 16.00 MB memory used
```

isolated `other_rules` lane, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.
   1) copy/a.php
      ---------- begin diff ----------
--- copy/a.php
+++ copy/a.php
@@ -1,5 +1,3 @@
 <?php

-final class A extends \RuntimeException
-{
-}
+final class A extends \RuntimeException {}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.006 seconds, 16.00 MB memory used
```

unmodified `@PER-CS3x0`, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default.
Running analysis on 7 cores with 10 files per process.
Rules from configuration have been overridden by rules provided as command argument.
   1) a.php
      ---------- begin diff ----------
--- a.php
+++ a.php
@@ -1,5 +1,3 @@
 <?php

-final class A extends \RuntimeException
-{
-}
+final class A extends \RuntimeException {}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.003 seconds, 16.00 MB memory used
```

Strategy B verdicts:

```
class_definition: accepted (changed files 0, accepted edits 0)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: STRATEGY_B_BASE_RULE_DIFFERENCE (changed files 1, accepted edits 0)
```

### inline `abstract class A implements \Countable, \Stringable {}`

```php
<?php

abstract class A implements \Countable, \Stringable {}
```

isolated `class_definition` lane, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.
   1) copy/a.php
      ---------- begin diff ----------
--- copy/a.php
+++ copy/a.php
@@ -1,3 +1,4 @@
 <?php

-abstract class A implements \Countable, \Stringable {}
+abstract class A implements \Countable, \Stringable
+{}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.004 seconds, 16.00 MB memory used
```

isolated `other_rules` lane, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.

Found 0 of 1 files that can be fixed in 0.003 seconds, 16.00 MB memory used
```

unmodified `@PER-CS3x0`, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default.
Running analysis on 7 cores with 10 files per process.
Rules from configuration have been overridden by rules provided as command argument.

Found 0 of 1 files that can be fixed in 0.004 seconds, 16.00 MB memory used
```

Strategy B verdicts:

```
class_definition: accepted (changed files 1, accepted edits 1)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: accepted (changed files 0, accepted edits 0)
```

### own-line `abstract class A implements \Countable, \Stringable` + `{`,`}`

```php
<?php

abstract class A implements \Countable, \Stringable
{
}
```

isolated `class_definition` lane, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.

Found 0 of 1 files that can be fixed in 0.003 seconds, 16.00 MB memory used
```

isolated `other_rules` lane, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.
   1) copy/a.php
      ---------- begin diff ----------
--- copy/a.php
+++ copy/a.php
@@ -1,5 +1,3 @@
 <?php

-abstract class A implements \Countable, \Stringable
-{
-}
+abstract class A implements \Countable, \Stringable {}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.007 seconds, 16.00 MB memory used
```

unmodified `@PER-CS3x0`, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default.
Running analysis on 7 cores with 10 files per process.
Rules from configuration have been overridden by rules provided as command argument.
   1) a.php
      ---------- begin diff ----------
--- a.php
+++ a.php
@@ -1,5 +1,3 @@
 <?php

-abstract class A implements \Countable, \Stringable
-{
-}
+abstract class A implements \Countable, \Stringable {}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.004 seconds, 16.00 MB memory used
```

Strategy B verdicts:

```
class_definition: accepted (changed files 0, accepted edits 0)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: STRATEGY_B_BASE_RULE_DIFFERENCE (changed files 1, accepted edits 0)
```

### inline `interface I extends \Countable {}`

```php
<?php

interface I extends \Countable {}
```

isolated `class_definition` lane, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.
   1) copy/a.php
      ---------- begin diff ----------
--- copy/a.php
+++ copy/a.php
@@ -1,3 +1,4 @@
 <?php

-interface I extends \Countable {}
+interface I extends \Countable
+{}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.004 seconds, 16.00 MB memory used
```

isolated `other_rules` lane, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.

Found 0 of 1 files that can be fixed in 0.004 seconds, 16.00 MB memory used
```

unmodified `@PER-CS3x0`, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default.
Running analysis on 7 cores with 10 files per process.
Rules from configuration have been overridden by rules provided as command argument.

Found 0 of 1 files that can be fixed in 0.005 seconds, 16.00 MB memory used
```

Strategy B verdicts:

```
class_definition: accepted (changed files 1, accepted edits 1)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: accepted (changed files 0, accepted edits 0)
```

### own-line `interface I extends \Countable` + `{`,`}`

```php
<?php

interface I extends \Countable
{
}
```

isolated `class_definition` lane, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.

Found 0 of 1 files that can be fixed in 0.003 seconds, 16.00 MB memory used
```

isolated `other_rules` lane, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.
   1) copy/a.php
      ---------- begin diff ----------
--- copy/a.php
+++ copy/a.php
@@ -1,5 +1,3 @@
 <?php

-interface I extends \Countable
-{
-}
+interface I extends \Countable {}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.004 seconds, 16.00 MB memory used
```

unmodified `@PER-CS3x0`, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default.
Running analysis on 7 cores with 10 files per process.
Rules from configuration have been overridden by rules provided as command argument.
   1) a.php
      ---------- begin diff ----------
--- a.php
+++ a.php
@@ -1,5 +1,3 @@
 <?php

-interface I extends \Countable
-{
-}
+interface I extends \Countable {}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.004 seconds, 16.00 MB memory used
```

Strategy B verdicts:

```
class_definition: accepted (changed files 0, accepted edits 0)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: STRATEGY_B_BASE_RULE_DIFFERENCE (changed files 1, accepted edits 0)
```

### inline `trait T {}`

```php
<?php

trait T {}
```

isolated `class_definition` lane, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.
   1) copy/a.php
      ---------- begin diff ----------
--- copy/a.php
+++ copy/a.php
@@ -1,3 +1,4 @@
 <?php

-trait T {}
+trait T
+{}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.004 seconds, 16.00 MB memory used
```

isolated `other_rules` lane, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.

Found 0 of 1 files that can be fixed in 0.003 seconds, 16.00 MB memory used
```

unmodified `@PER-CS3x0`, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default.
Running analysis on 7 cores with 10 files per process.
Rules from configuration have been overridden by rules provided as command argument.

Found 0 of 1 files that can be fixed in 0.004 seconds, 16.00 MB memory used
```

Strategy B verdicts:

```
class_definition: accepted (changed files 1, accepted edits 1)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: accepted (changed files 0, accepted edits 0)
```

### own-line `trait T` + `{`,`}`

```php
<?php

trait T
{
}
```

isolated `class_definition` lane, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.

Found 0 of 1 files that can be fixed in 0.003 seconds, 16.00 MB memory used
```

isolated `other_rules` lane, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.
   1) copy/a.php
      ---------- begin diff ----------
--- copy/a.php
+++ copy/a.php
@@ -1,5 +1,3 @@
 <?php

-trait T
-{
-}
+trait T {}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.006 seconds, 16.00 MB memory used
```

unmodified `@PER-CS3x0`, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default.
Running analysis on 7 cores with 10 files per process.
Rules from configuration have been overridden by rules provided as command argument.
   1) a.php
      ---------- begin diff ----------
--- a.php
+++ a.php
@@ -1,5 +1,3 @@
 <?php

-trait T
-{
-}
+trait T {}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.005 seconds, 16.00 MB memory used
```

Strategy B verdicts:

```
class_definition: accepted (changed files 0, accepted edits 0)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: STRATEGY_B_BASE_RULE_DIFFERENCE (changed files 1, accepted edits 0)
```

### inline `enum E: string implements \JsonSerializable {}`

```php
<?php

enum E: string implements \JsonSerializable {}
```

isolated `class_definition` lane, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.
   1) copy/a.php
      ---------- begin diff ----------
--- copy/a.php
+++ copy/a.php
@@ -1,3 +1,4 @@
 <?php

-enum E: string implements \JsonSerializable {}
+enum E: string implements \JsonSerializable
+{}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.007 seconds, 16.00 MB memory used
```

isolated `other_rules` lane, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.

Found 0 of 1 files that can be fixed in 0.004 seconds, 16.00 MB memory used
```

unmodified `@PER-CS3x0`, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default.
Running analysis on 7 cores with 10 files per process.
Rules from configuration have been overridden by rules provided as command argument.

Found 0 of 1 files that can be fixed in 0.003 seconds, 16.00 MB memory used
```

Strategy B verdicts:

```
class_definition: accepted (changed files 1, accepted edits 1)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: accepted (changed files 0, accepted edits 0)
```

### own-line `enum E: string implements \JsonSerializable` + `{`,`}`

```php
<?php

enum E: string implements \JsonSerializable
{
}
```

isolated `class_definition` lane, raw tool output:

```
exit 0
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.

Found 0 of 1 files that can be fixed in 0.003 seconds, 16.00 MB memory used
```

isolated `other_rules` lane, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default from "c.php".
Running analysis on 7 cores with 10 files per process.
   1) copy/a.php
      ---------- begin diff ----------
--- copy/a.php
+++ copy/a.php
@@ -1,5 +1,3 @@
 <?php

-enum E: string implements \JsonSerializable
-{
-}
+enum E: string implements \JsonSerializable {}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.004 seconds, 16.00 MB memory used
```

unmodified `@PER-CS3x0`, raw tool output:

```
exit 8
Unable to determine minimum PHP version supported by your project from composer.json: Failed to read file "composer.json".
If you need help while solving warnings, ask at https://github.com/PHP-CS-Fixer/PHP-CS-Fixer/discussions/, we will help you!

PHP CS Fixer 3.95.32 Adalbertus by Fabien Potencier, Dariusz Ruminski and contributors.
PHP runtime: 8.5.13
Loaded config default.
Running analysis on 7 cores with 10 files per process.
Rules from configuration have been overridden by rules provided as command argument.
   1) a.php
      ---------- begin diff ----------
--- a.php
+++ a.php
@@ -1,5 +1,3 @@
 <?php

-enum E: string implements \JsonSerializable
-{
-}
+enum E: string implements \JsonSerializable {}

      ----------- end diff -----------


Found 1 of 1 files that can be fixed in 0.005 seconds, 16.00 MB memory used
```

Strategy B verdicts:

```
class_definition: accepted (changed files 0, accepted edits 0)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: STRATEGY_B_BASE_RULE_DIFFERENCE (changed files 1, accepted edits 0)
```

## 4. Controls

### control: anonymous class

```php
<?php

$o = new class {};
```

Strategy B verdicts:

```
class_definition: accepted (changed files 0, accepted edits 0)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: accepted (changed files 0, accepted edits 0)
```

### control: empty method body

```php
<?php

class A
{
    public function m(): void {}
}
```

Strategy B verdicts:

```
class_definition: accepted (changed files 0, accepted edits 0)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: accepted (changed files 0, accepted edits 0)
```

### control: empty function body

```php
<?php

function f() {}
```

Strategy B verdicts:

```
class_definition: accepted (changed files 0, accepted edits 0)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: accepted (changed files 0, accepted edits 0)
```

### mixed: empty class plus method-argument edit

```php
<?php

class A {}
function g($a,
    #[X]

    $b) {}
```

Strategy B verdicts:

```
class_definition: accepted (changed files 1, accepted edits 1)
method_argument_space: STRATEGY_B_UNCLASSIFIED_EDIT,STRATEGY_B_UNCLASSIFIED_EDIT,STRATEGY_B_UNCLASSIFIED_EDIT (changed files 1, accepted edits 0)
other_rules: accepted (changed files 0, accepted edits 0)
```

### mixed: empty class plus forbidden non-whitespace edit (array() long form)

```php
<?php

class A {}
$x = array(1);
```

Strategy B verdicts:

```
class_definition: accepted (changed files 1, accepted edits 1)
method_argument_space: accepted (changed files 0, accepted edits 0)
other_rules: STRATEGY_B_TOKEN_DIFFERENCE (changed files 1, accepted edits 0)
```

