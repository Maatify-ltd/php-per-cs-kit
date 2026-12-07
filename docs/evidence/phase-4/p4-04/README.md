# Phase 4, unit P4-04: the composed command, isolated distribution and self-verification

Scope of this unit (Roadmap [#1](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1#issuecomment-7432795557)): one non-mutating Composer binary over every required check, source selection decided, Route B distribution of [DEC-005](../../../decisions/DEC-005-distribution-model-base-tool-pin-and-php-host-matrix.md), the repository's own source verified through the same command, documentation. Not in scope and not claimed: Phase 5 (suite 28/28, host matrix, external consumer harness, native PHP 8.6), a release, a tag, Packagist, any change to a central, donor or consumer repository, and any change to a standard or a decision. The contract of the command is the [command reference](../../../reference/per-cs-kit-check.md). Local runs are named as local (PHP 8.5.13 on the executor's host); CI is the exact-head record.

## 1. What was built

| Piece | Role | Controls |
|---|---|---|
| `bin/per-cs-kit` and `bin/per-cs-kit.php` | The Composer binary: a POSIX launcher (it is not PHP source, so no PHP file escapes verification) that resolves its own symbolic link and runs the entry point with the `php` on `PATH`; the entry point loads the Composer autoloader or, in a checkout without `vendor/`, the `src/` classes. | `scripts/tests/integration-composed-command.sh` (the launcher through a link), `scripts/tests/test-distribution-route-b.sh` |
| `src/Cli/Application` | Arguments, usage, the printed summary and the exit status (0, 8, 3, 2). | `tests/Unit/ApplicationTest.php` |
| `src/Cli/ComposedVerification` | One snapshot, every required check, one verdict; a check is executed only when it ran to completion; roots must not repeat or overlap; an empty inventory, a failed inventory or an unparsable source stops what depends on them and is never a pass. | `tests/Unit/ComposedVerificationTest.php`, mutants 119 to 142 |
| `src/Cli/PhpSyntaxValidator` | `php -l` of the exact captured bytes through standard input, never executing the code. | `tests/Unit/PhpSyntaxValidatorTest.php` |
| `RequiredChecks::implemented()` removed | Every identifier exists; the old tripwire test is replaced by one that asserts that only a run with all eight executed and no finding is Accepted. | `tests/Unit/VerificationReportTest.php` |
| `StrategyB\EmptyClassBodyBrace` | A narrow pattern of the `class_definition` lane, see section 3. | `tests/Unit/StrategyBLaneTest.php`, the F10-01 recognition mutants |

## 2. Results (local, PHP 8.5.13)

- Unit suite: 256 tests, 0 skipped. Mutation controls: 177 mutants (34 P4-02, 84 P4-03, 24 P4-04, 21 F10-02, 8 F10-03, the F10-01 name-token recognition rows in place of two older ones, and 3 F10-04), 177 killed; the first run of the new rows left one survivor (an absolute-root refusal hidden behind another usage error), the test now names its own cause and the mutant is killed.
- The composed command over `bin src tests scripts` of this repository: 89 PHP files examined at the first candidate (90 since the own-source guard script was added; a historical count, not the current one), 8 of 8 required checks executed, `RESULT ACCEPTED exit=0` (tool 3.95.32, the pinned own-source tool root, and the same result with 3.95.33). The first run of the command on this source reported three findings, none exempted: two real class-definition findings (the empty-bodied classes of the test runner, see section 3) and one trailing blank line in a new test.
- Real-tool integration of the command (`scripts/tests/integration-composed-command.sh`): a conforming tree with an empty-bodied class (0), a base-preset difference (8), a source that parses but does not compile (2, `PHP_SYNTAX_INVALID`), an unparsable source (2), a mixed tree (2, with the violation and the compile failure both named), no PHP (3), a PHP-associated suffix (3), a failing tool (2, four of eight checks executed), a missing tool (2), the launcher through a link, deterministic output. Every case fingerprints the tree before and after: unchanged.
- Route B (`scripts/tests/test-distribution-route-b.sh`, the example manifest with its repository entry replaced by a copy of the working tree): `composer update` under the fail-closed policy and `composer check-platform-reqs` pass at the lowest and at the highest resolution (no `--ignore-platform-reqs`); the lowest resolves php-cs-fixer 3.95.32, the highest resolved 3.95.33 on the day of the run; the installed command, run after the checkout copy and the installed tests, scripts and docs were deleted, accepts the scratch project with eight of eight checks and returns 8 for a violating file; the project's manifest, lock and sources are byte-identical.
- The strategy B real-tool integration also passes on php-cs-fixer 3.95.33. That observation is evidence about the provisional range `^3.95.32`, not a requalification: the lanes' tool root stays pinned to exactly 3.95.32, and Phase 5 requalifies the range.

## 3. Finding of the self-verification: empty class bodies

Running the command on this repository's own source showed that no layout of a named class, interface, trait or enum with an empty body could pass: `class A {}` was rejected by the `class_definition` lane (the rule alone moves the brace to its own line, `STRATEGY_B_UNCLASSIFIED_EDIT`), and `class A` followed by `{` and `}` on separate lines was rejected by the base-preset lane (`single_line_empty_body`), while the unmodified preset accepts `{}` on the declaration line. Probe of the real tool, before the change: the six `{}` forms (class, final class with `extends`, class with `implements`, interface, trait, enum) were rejected by the `class_definition` lane, the multi-line form by the base-preset lane, and none was accepted by both. The decision was put to the person relaying between the executor and the Lead before the change, and a narrow pattern was chosen (a distinct component with its own tests, `src/StrategyB/EmptyClassBodyBrace.php`, which the Lead may reject): the `class_definition` lane now accepts exactly one edit, the line break before the `{` of a named class-like whose body is exactly `{}`, because the base-preset lane of the same run requires the preset's final layout to be unchanged. Anonymous classes, non-empty bodies, a comment inside the body, any other gap of the header, a rewrite that is not one line break plus spaces and the `method_argument_space` lane are not covered, each with a test.

**Status (Lead review F10-01):** the Owner approved the concept (concept and scope only, not the code, not a merge permission) and the third context is recorded as [`DEC-009`](../../decisions/DEC-009-empty-class-body-brace-in-strategy-b.md), `PROPOSED`. `DEC-008` stays `ACTIVE` and enumerates two contexts until the authorized merge activates `DEC-009` and supersedes it, so the implementation is a candidate and not yet authorized by an `ACTIVE` decision. The named/anonymous recognition is positive and rests on the name token (the declaration keyword is directly followed, comments aside, by the name), so it holds in every statement position (R2: after a label, a `case`, an alternative-syntax colon), with paired named and anonymous controls in the unit tests, the mutation controls and the real-tool integration. The exact raw outputs of the real tool for the two layouts of the six forms, the controls and the standards text are in [empty-body-outputs.md](empty-body-outputs.md).

**F10-01-R2 (Lead re-review ea24db6).** The first recognition rested on a closed list of tokens before the keyword and refused named declarations after a label, a `case` or an alternative-syntax colon. RED with the real tool 3.95.32 on PHP 8.5.13 (compliant formatting, each file `php -l` clean): `if (true):` / `class A {}` / `endif;`, `switch (1) { case 1: class A {} ... }` and `start:` / `class A {}` were each rejected by the `class_definition` lane alone (`STRATEGY_B_UNCLASSIFIED_EDIT`), while the unmodified `@PER-CS3x0` found nothing to fix in any of them, so the false-positive conflict was real in those contexts (`class /* note */ A {}` was already accepted). GREEN: identity is proved by the name token after the keyword (comments aside), the pattern, DEC-009 condition (c) and the comments say so, the unit test pins the positions and the anonymous controls, five mutation rows replace the eleven position rows (all five killed), and the real-tool integration accepts the four forms with all eight checks. The `::class` constant, anonymous classes (any comments, attributes, `readonly`, `extends`, `implements`), non-empty bodies and mixed edits stay unclaimed.

## 4. Decisions and limits

- **Source selection (the open ledger obligation):** `.php` only, compared without regard to case; other conventionally PHP suffixes are Unresolved `PHP_SUFFIX_NOT_SELECTED`; a file whose first bytes identify PHP (a PHP `#!` line or an opening tag) is Unresolved `PHP_SOURCE_NOT_SELECTED` (section 5); a PHP file identifiable neither by name nor by start is not detected. The owner decides whether such files are ever verified or excluded; the command has no option that invents either.
- **Compilation failures are Errors**, like parse failures: they are not style findings and never a pass.
- **Roots** are explicit relative directories; the own-source hook fails when a tracked PHP file lies outside `bin src tests scripts` (the Phase 3 specimens excepted).
- **Host:** the host PHP judges syntax; the tool runs on PHP 8.4 and 8.5; on 8.6 the lanes report an Error and the own-source script exits 3 without attempting. No unsupported-version flag exists and native PHP 8.6 remains a release blocker.
- **Not examined, not claimed:** the layout inside an attribute's own arguments, spacing inside `#[` and before `]`, array indentation and the long `array(` form (the preset's), and semantic contradictions that no closed test names. Not a full PER-CS 3.1 compliance claim.
- Two different statements are kept apart. Historically the P4-03 ledger state had six of the eight required checks implemented; since P4-04 all eight exist, and a run of the command reports `required checks executed: 8 of 8` only when every one ran to completion. This unit does not change or describe the repository's branch-protection configuration with any count, #223 and P5-04 remain on hold.

## 5. Lead finding F10-02: PHP that is not selected by name

Finding: a compliant `.php` file beside a malformed extensionless PHP script gave an Accepted verdict, because `SourceInventory` captured only `.php` names and the closed suffix list did not name the script; the own-source guard used `git ls-files -- '*.php'`, which is case-sensitive and name-only.

RED, on the previous head (`dec4735`) with the real tool 3.95.32: `src/a.php` (conforming) and `src/console` (`#!/usr/bin/env php`, `<?php`, `break;`; `php -l` rejects it) gave `required checks executed: 8 of 8`, `RESULT ACCEPTED exit=0`. For a repository with tracked `src/a.php`, `Tool.PHP` and an extensionless `console`, `git ls-files -- '*.php'` listed only `src/a.php`.

GREEN: the same tree gives `UNRESOLVED PHP_SOURCE_NOT_SELECTED src/console` and `RESULT UNRESOLVED exit=3`, with all eight checks still executed over the selected files; the guard lists `UNVERIFIED Tool.PHP` and `UNVERIFIED console` and exits 1.

| Control (real CLI, `scripts/tests/integration-composed-command.sh`) | Result |
|---|---|
| compliant `.php` + malformed extensionless PHP script | exit 3, `PHP_SOURCE_NOT_SELECTED` |
| compliant `.php` + conforming extensionless PHP script | exit 3 (it was not examined, so it is not a success) |
| compliant `.php` + `#!/bin/sh` script, Markdown with a `php` example, JSON | exit 0, 8 of 8, no finding |
| `.phtml` starting with `<?php` | reported once, by its suffix |
| mixed: violation, compile failure and unselected script | exit 2, every finding named |

The guard (`scripts/find-unverified-php.php`, controls in `scripts/tests/test-unverified-php-guard.sh`) uses the command's own predicates, finds `.PHP`, a PHP-associated suffix, a `#!` script, a bare opening tag and a PHP-named tracked symbolic link outside the roots, excepts only `docs/evidence/phase-3`, and exits 2 (never an empty set) for a failing `git`, a tracked file that cannot be read or a submodule. The current checkout has no such file outside the roots (exit 0).

Decision boundary: identification reads only the start of a file; it never treats prose or data that contains an example of PHP as maintained PHP, introduces no parser and no waiver, and does not extend the lanes to the unselected names. A PHP file identifiable neither by its name nor by its start remains a stated limit. `EmptyClassBodyBrace` (F10-01) is untouched and still undecided.

## 6. Lead re-review of F10-02: mixed templates and a swapped index entry

**F10-02a, RED (head `7f870b1`, real tool 3.95.32):** a conforming `src/a.php` beside `src/page.html` (`<html>`, `<?php break; ?>`, `</html>`; `php -l` rejects it) gave `required checks executed: 8 of 8`, `RESULT ACCEPTED exit=0`. **GREEN:** the same tree gives `UNRESOLVED PHP_SOURCE_NOT_SELECTED src/page.html`, `RESULT UNRESOLVED exit=3`, with every check still executed over the selected files.

Rule: a file named `.html`, `.htm` or `.xhtml` (any letter case) that holds a real PHP block, an `T_OPEN_TAG` or `T_OPEN_TAG_WITH_ECHO` token of the engine's own tokenizer, is maintained mixed source that the lanes do not examine, so it is Unresolved. The same bytes under any other name are not judged. No parser was introduced and nothing is exempted.

| Control (real CLI, `scripts/tests/integration-composed-command.sh`; unit and guard controls beside it) | Result |
|---|---|
| compliant `.php` + HTML template with a PHP block that does not compile | exit 3, `PHP_SOURCE_NOT_SELECTED` |
| compliant `.php` + conforming HTML template (loop with echo tags) | exit 3, reported: it was not examined |
| ordinary HTML, an escaped example (`&lt;?php`), Markdown with a fenced PHP example | exit 0, 8 of 8, no finding |
| the outside-root guard, same template under `views/` | `UNVERIFIED views/page.html`, exit 1; ordinary and escaped HTML are not findings |

**Why a template name and not "any file with a tag":** the Markdown control is a documentation example, and a shell script that prints `<?php` (this repository has several) is data. A real opening tag is therefore necessary but not sufficient evidence of maintained source; the name decides. This is a stated limit, not a waiver: mixed PHP kept under a name outside the three markup suffixes (a `.tpl`, an extensionless file that starts with markup) is not detected.

**Alternatives for an Owner decision, only if the limit is not acceptable (none is implemented, none is needed to close the established witness):**
1. *Closed markup list (implemented).* Minimal, deterministic, no input; misses other template names.
2. *Explicit source-scope input* (for example the caller names additional PHP-bearing suffixes or paths, which then use the same Unresolved contract): closes any named template at the cost of a new public option and a policy of who maintains the list.
3. *Lane support for unselected names* (the lanes would examine them, so they could be Accepted): the only option that can turn a template into a passing verdict, but it needs the base tool to treat mixed files, which is an architecture change outside P4-04.

**F10-02b, RED (head `7f870b1`):** a tracked, indexed regular extensionless `tools/console` containing PHP, replaced in the working tree by a symbolic link to an ordinary text file, made `scripts/find-unverified-php.php` exit 0 silently: `is_file` followed the link and the bytes read were the target's. **GREEN:** the guard refuses it, `ERROR: tools/console is tracked as a regular file but the working tree entry is a symbolic link`, exit 2. A tracked symbolic link with a PHP name is still `UNVERIFIED`, and regular ordinary files are unchanged. Nothing is enforced about a dirty tree beyond this entry check.

Current counts (superseding the earlier ones in this document): 90 PHP files examined by both own-source jobs, 256 unit tests, 177 mutants (171, minus the two superseded recognition rows, plus five, plus three). `EmptyClassBodyBrace` (F10-01) has an approved concept and a `PROPOSED` decision record, `DEC-009`.

## 7. Lead finding F10-03: what the report counts as executed

Finding: the report marked checks as executed that had not completed. (1) `ROOT_OVERLAP` returned `source-inventory` as executed before any root was traversed, and an inventory refusal also counted it. (2) A lane whose rewrite could not be parsed (`STRATEGY_B_REWRITE_UNPARSABLE`) was returned with `completed = true`, so the lane and `token-comparison` were counted although no token comparison existed for that file. (3) The summary printed the number of captured files as "examined" even when the run stopped before any examination.

RED (head `bbeb091`, the existing fake-runner framework): five new tests failed, among them an unparsable rewrite in each of the three lanes (the lane and `token-comparison` were not missing), the refused traversal and the overlap (`source-inventory` was executed), and the examined count of a stopped run.

GREEN, with the verdict unchanged where it was already right:

| Case | Verdict | Missing checks |
|---|---|---|
| overlapping roots | Error `ROOT_OVERLAP`, exit 2 | all eight; captured 0, examined 0 |
| a root the inventory refuses as given (empty, NUL byte, stream-wrapper form) | Error `ROOT_PATH_REFUSED`, exit 2 | all eight; captured 0, examined 0 |
| a refused entry (`NUL_BYTE_REFUSED`) beside a PHP file | Error, exit 2 | all eight; captured 1, examined 0 |
| a root without PHP (completed empty traversal) | Unresolved `EMPTY_INVENTORY`, exit 3 | the seven that depend on files; `source-inventory` is executed |
| unparsable rewrite in one lane | Error `STRATEGY_B_REWRITE_UNPARSABLE`, exit 2 | that lane and `token-comparison`; every other completed check retained |
| token difference in a lane | Violation `STRATEGY_B_TOKEN_DIFFERENCE`, exit 8 | none: a valid negative judgement is a completed check |
| unparsable rewrite in one lane and a token difference in another | Error outranks, exit 2 | the first lane and `token-comparison` only; both findings reported |
| a finding about the review records | Error `RECORD_MALFORMED`, exit 2 | none: it is not a refused traversal |

Rule: a lane is complete when the tool ran and every changed file could be judged; any Error for a file (not a Violation) leaves it incomplete. `STRATEGY_B_UNACCOUNTED_CHANGE` and `STRATEGY_B_STRUCTURE_UNREADABLE` follow the same rule, but no source reached either in the probes (a trailing-newline change, a byte order mark, CRLF and an HTML tail all end in an unclassified edit or a token difference), so only the unparsable rewrite has a witness. The summary now has `php files captured` and `php files examined`; the canonical check list and the exit codes are unchanged, and the real-tool integrations pass unchanged. Documentation: the command reference says what "executed" means per check.

## 8. Lead finding F10-04: root input validation at the composed boundary

Finding: `Application::run` refuses a leading `/` and `..`, then `ComposedVerification` normalised every root (dropping empty and `.` segments) before `SourceInventory` could judge it, so an empty argument became `.` and `file://src` became the local path `file:/src`, bypassing the inventory's own root policy. RED (unit, actual `ComposedVerification` and `Application`): `''`, `file://src`, `src` with `''` and the others were accepted, the wrapper-shaped one traversing its local lookalike `file:/src/a.php`. GREEN: `SourceInventory::refusesRoot` exposes the existing predicate (no new rule), `ComposedVerification::run` asks it for every root as given and, on a refusal, returns an Error `ROOT_PATH_REFUSED` per refused root without traversing anything (captured 0, examined 0, no check executed, exit 2); the valid forms `.`, `./src`, `src/`, `src//`, `./src/./` and `.//src` keep their normalisation and are accepted with every check executed. The real-tool integration covers the empty argument, the wrapper-shaped argument beside an existing local lookalike, and `./src/`. Overlap, nonexistent-root and symlink-root semantics are unchanged. No claim is made about ancestors of a root or about sandboxing: only the root entry itself and its form are judged.

## 9. Lead finding F10-05: own-source completeness guard

Finding (registered witnesses, reproduced with the actual guard on scratch Git repositories): `scripts/find-unverified-php.php` skipped every entry under the verified roots before checking that it was present, so an indexed PHP file missing beneath a root left the guard silent while another valid file remained; and for an indexed regular file outside the roots it checked only the leaf, so one reached through a directory replaced by a symbolic link was read from the link's target and judged as data. RED: both exited 0 (the missing `src/b.php` beside `src/a.php`; `tools/legacy/console` with `tools/legacy` replaced by a link to a directory holding ordinary text, also under a root). GREEN: a tracked entry whose working-tree path is reached through a symbolic link directory is refused before it is read (`ERROR: <path> is reached through the symbolic link <directory>...`, exit 2), and an indexed entry under a verified root that is missing from the working tree is an error when it is PHP by name or when its indexed content starts as PHP (`ERROR: <path> is a tracked PHP source under a verified root but is missing from the working tree`, exit 2; a failing read of the indexed content is its own error). Preserved controls: a missing ordinary data file under a root and a genuine staged deletion (no longer tracked) are not findings, the Phase 3 specimens stay excluded whether present or not, entries present under a root remain the command's to read, the direct leaf link, regular files, unreadable and missing paths outside the roots, submodule and git-failure controls are unchanged, and no clean-tree or index-hash requirement is added. The boundary is the tracked own-source universe: no claim about ancestors of a consumer's roots, no filesystem sandbox, no race hardening.
