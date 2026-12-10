# `per-cs-kit check` reference

Status: development command. It is not released, not qualified on the full host matrix and not a claim of full PER Coding Style 3.1 compliance for any consumer: Phase 5 qualifies the complete command ([ledger](../implementation/PHASE4_OBLIGATION_LEDGER.md)); unit P5-01 recorded the run of the shared suite 2.0.0 and the displaced obligations through this command ([evidence](../evidence/phase-5/p5-01/README.md)), which is evidence for the cases it exercises and not a claim of full PER Coding Style 3.1 coverage. Every statement below is checked by a test or a script named beside it.

## Invocation

```bash
per-cs-kit check [--tool=<php-cs-fixer executable>] [--records=<file>] [--php-source=<file>]... <directory>...
per-cs-kit --help
```

`per-cs-kit` is the Composer binary `vendor/bin/per-cs-kit` (a launcher that runs [`bin/per-cs-kit.php`](../../bin/per-cs-kit.php) with the `php` found on `PATH`). From a source checkout without `vendor/`, run `php bin/per-cs-kit.php check ...`; the entry point loads the package classes from `src/`.

| Part | Meaning |
|---|---|
| `<directory>...` | One or more directories, relative to the current directory, without `..`. An empty argument, a NUL byte and a stream-wrapper form such as `file://src` are refused as `ROOT_PATH_REFUSED` (Error, nothing traversed): the form as given is judged before the lexical normalisation (`./src`, `src/`, `src//` are the same root as `src`, and `.` is the current directory), which therefore never turns a refused form into another path. None may repeat or contain another (`ROOT_OVERLAP`, Error). The paths in the report are the root normalised as above (`./src//` is `src`) joined with the file's path below it; the roots as given are shown only in the summary. |
| `--tool` | The php-cs-fixer executable. Default: the copy installed beside this package (`vendor/friendsofphp/php-cs-fixer/php-cs-fixer`), found by path. No environment variable chooses it and `PHP_CS_FIXER_IGNORE_ENV` is never passed to the tool. |
| `--records` | The review records of fall-through claims (the `DEC-009` exact records carried forward from `DEC-008`, one per line). Records are evidence for one occurrence and never override a mechanical finding. |
| `--php-source` | Repeatable. An exact file, relative to the current directory (no `..`, not absolute), that the consumer declares as maintained PHP source (`DEC-010`). It is an addition to the automatic identification, never an exemption or an allowlist. See [Declaring additional PHP source](#declaring-additional-php-source). |

The command only reads. The base tool works on disposable copies of the captured bytes, and the verified tree is never written (control: `scripts/tests/integration-composed-command.sh` fingerprints the tree around every case).

## What one run does

The roots are captured once (exact bytes, bytewise path order). Every required check then judges those same bytes, and the report lists a check as executed only when it ran to completion over every captured file.

| Required check | What runs |
|---|---|
| `source-inventory` | `SourceInventory` over each root: bounded exact reads, refusal of symbolic links and special files. |
| `php-syntax-validation` | `php -l` of the exact bytes of every source, through standard input, with the host PHP (see below). A rejection is an Error `PHP_SYNTAX_INVALID`; a validation that could not judge is an Error `SYNTAX_TOOL_FAILURE`. |
| `switch-case-verification` | Strategy A: switch and label ownership, termination and the fall-through wording, with the review records. |
| `supplemental-baseline-gaps` | The supplemental checks for the baseline gaps (pipe, anonymous-class attributes, `yield from`, arrays, enum visibility, attribute placement). |
| `class-definition-lane`, `method-argument-space-lane` | Strategy B: the rule alone on a disposable copy, exact token equality, complete accounting of every changed whitespace gap. |
| `base-preset-lane` | The unmodified `@PER-CS3x0` preset without the three displaced rules, on the same snapshot: it must make no change. |
| `token-comparison` | The exact non-whitespace token comparison that the three lanes rely on; executed only when all three lanes completed. |

If the inventory fails or finds nothing, nothing further runs. If a source cannot be parsed, the passes that need tokens are not executed. A lane whose tool failed is not executed. In each case the verdict says so (`INCOMPLETE_VERIFICATION`) and is never better than Unresolved.

What "executed" means, per check:

- `source-inventory` is executed when every root was traversed to the end. A traversal that found nothing (an empty root) is a completed traversal; a refused root or entry (a symbolic link, an unreadable file, a NUL byte, a root that does not exist) is not, and overlapping roots are refused before anything is traversed, so in those cases no check is counted as executed. A declaration (`--php-source`) that cannot be honoured has the same effect, although the roots were physically traversed: the requested scope was not established, so the inventory and the other checks are not counted (the findings already collected, such as an empty root's `EMPTY_INVENTORY`, are kept).
- A lane is executed when the tool ran and every changed file could be judged. A violation (a token difference, an unclassified edit, a base-preset difference) is a completed negative judgement and the lane stays executed. An Error for a file, such as a rewrite that cannot be parsed (so no token comparison exists for it), leaves its lane not executed; `token-comparison` is executed only when all three lanes are. The checks that did complete independently stay executed and every finding stays reported.
- `php files captured` counts the PHP files the inventory read; `php files examined` counts those that the examination checks actually ran over. They are equal for a run that got past the inventory and differ (examined 0) when the run stopped before any examination.

## Output and exit status

The output is deterministic (no time, no temporary path): five summary lines, one line per diagnostic in the total order of path, line, code, severity and message, and one result line. Every path and message printed in the summary and in the findings goes through one escape: valid UTF-8 text is kept exactly, and only what ends or hides a line changes (ASCII control characters and DEL as `\xNN`, C1 controls as `\u{NN}`, the Unicode line and paragraph separators as `\u{2028}` and `\u{2029}`, every byte that is not valid UTF-8 as `\xNN`, and a literal backslash that would read as the start of one of these escapes, `\x` or `\u{` followed by upper-case hexadecimal digits, as `\x5C`, so two different names never print the same), so a root, a file name or a text with a line break cannot add, split or forge a line. A finding about the base tool carries only the stable reason (the code, the exit status and its meaning, for example `exit status 16 (configuration error)`); what the tool or the file system said is volatile, so it is written apart, on standard error, as a note beginning `per-cs-kit: note (not part of the report):` (the exact workspace path named `<workspace>`, at most 400 bytes, escaped like the report) and is never part of the deterministic report. A file system failure the command can expect (an unreadable rewritten file, an unreadable tool output or review records file) gives its stable finding or usage error; PHP's own warning, with its temporary path, is never printed, whatever `display_errors` is. The location of a finding is its path, with `:line` when it has one; a finding of the run as a whole has no path and is written `-`. A real path that is spelled `-` (a file named `-` directly below the current directory, or a declaration naming it) is written `\x2D`, so the two are never confused, and an unmatched declaration of the current directory is written `.`.

```text
per-cs-kit check
roots: src
php files captured: 1
php files examined: 1
other files not examined: 0
required checks executed: 8 of 8
RESULT ACCEPTED exit=0 diagnostics=0
```

| Exit | Outcome | Meaning |
|---|---|---|
| 0 | Accepted | All eight required checks ran over every selected file and found nothing. |
| 8 | Violation | At least one proven violation (and no Error). |
| 3 | Unresolved | Nothing proven wrong, but something is undecided or a required check did not run (an empty inventory, a PHP-associated suffix, a switch claim the mechanical check cannot decide, an unused review record). |
| 2 | Error | An input, a tool, a root, a source that cannot be parsed or compiled, or a usage mistake. An Error outranks a Violation. |

The worst outcome wins. Nothing collapses an Error or an Unresolved result into a pass, and a partial run is never Accepted.

## Source selection (decided in P4-04)

The normative contract applies to every repository-owned PHP source file and names no suffix. The command selects a regular file as PHP source when its name ends in `.php`, compared without regard to case: this is also the only suffix the base tool's lanes examine. Nothing is dropped silently:

- Every other regular file is counted in `other files not examined`.
- A file with a conventionally PHP suffix (`.phtml`, `.inc`, `.php3`, `.php4`, `.php5`, `.php7`, `.php8`, `.pht`, `.phps`) is reported as Unresolved `PHP_SUFFIX_NOT_SELECTED`, so the run is not Accepted until the owner decides how such files are verified. The command has no option to exclude them, and declaring one with `--php-source` includes it in the scope without making the lanes able to examine it (it stays Unresolved): no exemption is invented.
- A file with none of these names whose first bytes positively identify PHP source (a `#!` line whose interpreter is `php`, directly, versioned such as `php8.4`, or through `env` with options, or a PHP opening tag `<?php` or `<?=` as the first token after an optional byte order mark and whitespace) is reported as Unresolved `PHP_SOURCE_NOT_SELECTED`: an executable PHP script without a suffix is never a silent omission, and the run is not Accepted while one exists, whether or not it conforms (the lanes cannot examine it). A markup template (`.html`, `.htm`, `.xhtml`, compared without regard to case) that holds a real PHP block (an opening-tag token of the engine's tokenizer, so an escaped example such as `&lt;?php` is not one) is reported the same way: PHP in a template is maintained mixed source that the lanes do not examine. Apart from these templates, only the start of the file is read for this: a data file or prose that merely contains an example of PHP further in, a shell script that runs `php`, or a file that starts with `<?xml` is data. Identified or declared maintained PHP that the lanes cannot examine is a non-success; an ordinary counted data file, or a mixed file that is neither identified nor declared, is not claimed to block a pass.
- **Limit:** a PHP file that is identifiable neither by its name nor by its start, and is not a `.html`, `.htm` or `.xhtml` template with a real PHP block (for example mixed PHP kept in a `.tpl`, in an extensionless file that starts with markup, or in a Markdown file), is not detected: a PHP tag alone does not make a file maintained source, because documentation examples contain tags. The consumer closes this limit for the files it knows by declaring them (`--php-source`, below); the kit claims no automatic complete discovery of PHP source. Mixed files (PHP and HTML) with the `.php` suffix are examined as a whole.
- Directories such as `vendor/` and generated code are outside the verified set by the choice of roots, not by an implicit rule: the caller names what is maintained. This repository's own verification lists `bin src tests scripts` and fails when a tracked file outside them is PHP source by the same automatic predicates (a `.php` name in any letter case, a PHP-associated suffix, a PHP `#!` line or an opening tag at the start, or an `html`, `htm` or `xhtml` template with a real PHP block; the guard has no declarations, and this repository declares none), or when the tracked files cannot be listed and read exactly, including a tracked PHP source missing beneath a root and an entry reached through a directory that is a symbolic link (`scripts/find-unverified-php.php`; the Phase 3 specimens excepted).

## Declaring additional PHP source

The consumer owns the scope of maintained PHP. Mixed templates under unconventional names (`.tpl`, an extensionless file that starts with markup) cannot be told from documentation or data mechanically, so the consumer declares them in the version-controlled command it already runs, one `--php-source=<relative-file>` per file (exact paths: no extension list, no wildcard, no manifest):

```bash
per-cs-kit check --php-source=views/page.tpl src views
```

For a tree with a conforming `src/a.php`, a `views/v.php` and a `views/page.tpl`, this prints `UNRESOLVED PHP_SOURCE_NOT_SELECTED views/page.tpl ... declared as PHP source (--php-source) but its name is not `.php`, so it was not examined.` and ends `RESULT UNRESOLVED exit=3 diagnostics=1`. **This is the expected, non-success result and not an example of success:** the lanes examine only `.php` names, so a declared file under any other name is never examined and the run cannot be Accepted, even when the file is flawless. Nothing is skipped silently, renamed or copied to reach the lanes, and no wider support is claimed. Without the option the same tree is Accepted: no declaration is no blanket claim.

- The path is judged as given (empty, NUL byte or a stream-wrapper form: Error `PHP_SOURCE_DECLARATION_REFUSED`, nothing examined; absolute or with `..`: usage error, as for a directory) and then normalised like a root (`./views//page.tpl` is `views/page.tpl`), then matched with the identity of a file a root captured. Repeating or re-spelling a declaration is one identity and one finding. `.` (or `./.`) normalises to the current directory itself, which no regular file is: an unmatched one is reported with the path `.`, not with an empty path. A declaration spelled `-` is the real relative file `-`; it is never the run-level location (see the output section).
- A selected `.php` file is already examined: declaring it changes nothing and removes none of its findings. A file the automatic identification already reports keeps its one finding and its message. A valid regular file below a root that is not selected by name is reported as Unresolved `PHP_SOURCE_NOT_SELECTED` (or `PHP_SUFFIX_NOT_SELECTED` for a conventional suffix) even when no heuristic could identify it.
- A declaration that names no file the roots captured (outside the roots, absent, a directory, a root, an empty root) is an Error `PHP_SOURCE_DECLARATION_UNMATCHED` (exit 2, no check counted as executed, the other findings kept); only an entry that the inventory itself refused with an Error (for example a symbolic link, an unreadable file) keeps that refusal alone and is not reported a second time. The summary of an empty root and the findings about the review records are not refusals of an entry.
- A refused argument keeps its identity: the message quotes the argument as given (valid UTF-8 JSON-quoted, an invalid byte not substituted), and the one escape of the report then names every invalid byte (`phar://` followed by the byte FF reads `\xFF`, followed by FE reads `\xFE`); two different arguments never read alike. The same holds for a refused root.
- The eight required checks and the order Error, Violation, Unresolved are unchanged: `8 of 8` over the captured files never turns an Unresolved scope into Accepted.

This repository's own verification declares no additional path, because it has no maintained PHP under a non-selected name.

## Host and syntax

The PHP that runs the command is the host that judges syntax: the engine parser (`TOKEN_PARSE`) and `php -l` both run on it, so a source that uses syntax newer than the host PHP is an Error, never accepted. `php -l` compiles and never executes the checked code. The base tool runs natively on PHP 8.4 and 8.5 only; on 8.6 and later it refuses, the lanes report an Error and the run is not a pass (no unsupported-version flag exists; native 8.6 qualification is a release blocker, `DEC-005`). One parser setting is carried to the child processes explicitly, because it changes what the bytes mean: the effective `short_open_tag` of the PHP that runs the command is passed (`-d short_open_tag=`) to `php -l` and to the base tool, so that the parser, the lint and the tool read `<?` the same way. Other ini settings of the host are not claimed to be carried over. The `php-syntax-validation` check proves PHP accepts the bytes; it does not prove style.

## Limits

The command proves what its mechanical checks prove (`DEC-009`, carried forward from `DEC-008`): it does not judge the meaning of a comment, and an Unresolved result is not a defect finding. The layout inside an attribute's own arguments, the spacing inside `#[` and before `]`, array indentation and the long `array(` form are verified through the retained preset and the strategy B lane, and the Phase 5 unit P5-01 evidence ([§5.3](../evidence/phase-5/p5-01/README.md)) shows conforming shapes Accepted and nonconforming shapes rejected for their cause through this command; that evidence is for the shapes it lists, not for every possible shape (attribute arguments that contain nested arrays, closures or attributes, named and spread arguments in a split list, and comments inside an attribute are not examined). Semantic contradictions that no closed test names are not examined and not claimed. A green run is not a PER-CS 3.1 compliance claim until Phase 5 completes its qualification against the host matrix and external consumers.
