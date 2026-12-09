# P5-01 evidence: the composed command against the shared conformance suite 2.0.0

Unit P5-01 of Phase 5 (Lead assignment on the roadmap issue, after P4-04 COMPLETE at main `81d04cd1d69fef37498ddce77e04ba6d9be29dc6`, tree `aa6c87b2a530be2ae2d00cd9451dd1e8ba4e3427`, central pin `14505abd4e3790a02c0e0830aa3bd273ebbc0e70`). It changes no behavior of the command, no check, no decision and no expected outcome. It records what the actual `per-cs-kit check` does with the shared suite and with the obligations that disabling or overriding three preset rules displaces. It is evidence for the cases it exercises. It is not a claim of full PER-CS 3.1 coverage, not a release qualification of the package, and not a completion of Phase 5 (P5-02 and P5-03, and native PHP 8.6, remain open).

## 1. The suite is the original, unmodified

`suite-2.0.0.tar` holds the three original files of `scripts/conformance/php-per-cs/2.0.0` at central commit `14505abd4e3790a02c0e0830aa3bd273ebbc0e70` (an archive, so that no PHP file outside the verified roots exists in this repository). The run script extracts them and refuses to continue unless each file has the Git blob id of that commit:

| File | Git blob id at the central pin |
|---|---|
| `README.md` | `3b1849f4c41fd746e6121b4e34b4c4fa8049f6c8` |
| `check.php` | `2c57168daaca5c907be396d85a85a36e8ef89e60` |
| `fixtures.php` | `648a66b8066b57d466dee60dd2e967daebd8662e` |

Nothing in the fixtures or the runner is edited. The review records come from the `review` metadata of `fixtures.php` (four marked cases, the two negative controls included: `fall-through-reviewed`, `fall-through-quoted-question`, `fall-through-arabic`, `fall-through-arabic-question`).

## 2. How the actual command is run (`scripts/qualify-composed-suite.sh`)

1. The kit is installed as Route B into an isolated tool root (`docs/examples/route-b-tool-root`, normal dependencies, clean `COMPOSER*` environment, the dependency policy and audit gates of `scripts/verify-dependency-policy.sh`, a fresh lock, `composer check-platform-reqs`, no ignored platform requirement or weakening override), at the lowest (`--prefer-lowest`) or the highest resolution. The kit checkout is removed after the install, so only the installed package runs.
2. A disposable checkout holds a conforming baseline (`src/Baseline.php`). The unmodified runner is started as `php check.php [--strict] <checkout> src 8 -- bash suite-command.sh`. Rejection means exit `8` (a proven violation) only; an Error (`2`) or an Unresolved result (`3`) is never read as the rejection of a fixture.
3. The verification command of the runner is `suite-command.sh`, which executes the real `vendor/bin/per-cs-kit check --records=<records of the fixture present> src`, keeps its output and exit status per fixture, and returns that status unchanged. It is not `--validate`, not an internal lane and not a stand-in checker.
4. `scripts/qualify-composed-suite-analyze.php` then judges the complete result of every exercised fixture, not the exit status alone: `required checks executed: 8 of 8`, two PHP files captured and examined, an accepted fixture is exactly `RESULT ACCEPTED exit=0 diagnostics=0`, a rejected fixture is exit `8` with a Violation about the fixture and no Error or Unresolved finding. The checkout is byte-identical before and after (the runner also proves that no fixture was rewritten).

## 3. Results

| Host PHP | Resolution | `friendsofphp/php-cs-fixer` | Runner mode | Runner result | Obligation cases (section 5) | Record |
|---|---|---|---|---|---|---|
| 8.5.13 | lowest | 3.95.32 | `--strict` | **FULL: 28 of 28** | 39 of 39 | [run-php85-lowest.txt](run-php85-lowest.txt) |
| 8.5.13 | highest | 3.95.33 | `--strict` | **FULL: 28 of 28** | 39 of 39 | [run-php85-highest.txt](run-php85-highest.txt) |
| 8.4.26 | lowest | 3.95.32 | applicable run | PARTIAL: 20 of 28, 8 skipped by the runner | 36 applicable (3 not applicable) | [run-php84-lowest.txt](run-php84-lowest.txt) |
| 8.4.26 | highest | 3.95.33 | applicable run | PARTIAL: 20 of 28, 8 skipped by the runner | 36 applicable (3 not applicable) | [run-php84-highest.txt](run-php84-highest.txt) |

- The lowest and the highest resolutions differ (3.95.32 and 3.95.33), so both were run. Every record keeps the exact runner PHP, the tool and lock identity (the lock hash, the complete installed dependency graph), the Composer version, the command and the result of every fixture. The lock hash differs per run because the lock of a path-installed package records the local source; the graph is what is compared.
- On PHP 8.4 the eight skipped fixtures are the pipe fixtures, skipped by the runner itself (`requires` 8.5.0). That is applicable-fixture evidence, **not** a release qualification and not an Accepted result for PHP 8.5 source that 8.4 cannot parse. No strict run is forced on 8.4 and there is no bypass. The three pipe cases of section 5 (PHP 8.5 syntax) are recorded on 8.4 as an Error with `PARSE_FAILURE` and `INCOMPLETE_VERIFICATION`, never Accepted.
- Host basis: a local macOS development host, PHP builds from the Homebrew `php@8.4` and `php@8.5` formulae (NTS, `short_open_tag` Off). The CI job of the same name (below) runs the same script on `ubuntu-24.04` with the pinned PHP setup action and its security floor gate; its record is the log of that job.
- Native PHP 8.6 is not part of this unit and stays OPEN: the base tool is not attempted on 8.6 (DEC-005) and nothing here claims it.

Every fixture row of the records shows its actual diagnostics. For instance, the rejected pipe fixtures are Violations of the supplemental pipe checks (`PIPE_SPACING`, `PIPE_TRAILING_PLACEMENT`, `PIPE_LEADING_PLACEMENT`, `PIPE_CONTINUATION_INDENT`) beside strategy B findings from the retained base rules, and the rejected anonymous-class and parameter-attribute fixtures are Violations from the supplemental and strategy B checks, each with 8 of 8 checks executed.

## 4. Finding: records must be matched per fixture (reported, no change made)

The suite README says to prepare the records of all marked cases in the disposable checkout before running. With this command that cannot be one shared `--records` file: a record that matches no occurrence is Unresolved (`RECORD_UNUSED`, exit 3, by design, so that a stale record authorizes nothing and cannot linger), and the unmodified runner first runs the command on the checkout without any fixture and requires exit 0. A records file that names the four marked fixtures makes that baseline run Unresolved and the runner stops before running a fixture (observed in the first attempt of this unit). The run therefore hands the command only the record of the fixture that is present, through the repository-owned verification command; the runner, the fixtures and the expectations are untouched. The records themselves are exactly the ones the suite metadata states, the negative controls included, and each marked fixture was judged by the real command with its record (accepted cases consume it, rejected cases are Violations although their record exists: no record overrides a mechanical finding, DEC-009). This is a property of the documented contract of `--records` (a stale record is Unresolved) and it is reported here for the Lead. No decision is needed to run the suite; if a consumer wants one static records file, that would be a change to the command's contract, which this unit does not make.

## 5. The displaced obligations through the actual command

The suite README lists what a kit that overrides a preset rule must still show verified through its composed command. `scripts/qualify-composed-obligations.php` runs 39 cases through the installed command (one disposable tree each, exit status and the full finding list judged, 8 of 8 checks, an Error or Unresolved result never counted as a rejection, the case file unmodified): the 25 paired and mixed specimens of Phase 3 (`docs/evidence/phase-3/probes`, `mixed`, which the P4-02, P4-03 and P4-04 evidence already uses with components and which here run through the command itself) and 14 cases written for this unit for the supplemental gaps (`scripts/qualify-obligations-cases.php`).

| Displaced rule | Obligation the kit must keep verified | Retained in the actual command by | Cases through the command |
|---|---|---|---|
| `no_break_comment` | §5.2 a clear comment for every deliberate fall-through from a non-empty case, in every case shape; no claim on the final non-empty case | the strategy A switch checker (`switch-case-verification`) with exact records, DEC-009 | suite: `fall-through-clear`, `-missing`, `-reviewed`, `-quoted-question`, `-arabic`, `-arabic-question`, `-final-case`, `-no-break-example`, `-deliberate-example`, `final-case-missing-break`, `final-case-fall-through-comment`; mixed `M3`, `M7`, `M8`, `M9` |
| `class_definition` | §4.1 and §8 class and anonymous-class declaration layout: `extends` and `implements` lists, brace placement, constructor arguments | strategy B lane over the retained rule (`class-definition-lane`), exact non-whitespace token equality, complete edit accounting | probes `cd-valid-extends-implements`, `cd-valid-multiline-implements`, `cd-valid-anonymous-args` (accepted); `cd-invalid-keyword-spacing`, `-anonymous-keyword-spacing`, `-anonymous-space-before-parenthesis`, `-first-item-same-line`, `-two-per-line` (rejected); suite `anonymous-class-attribute`, `anonymous-class-multiline-attribute`, `anonymous-class-attribute-same-line`; mixed `M1`, `M4` |
| `method_argument_space` | §4.5 and §4.7 argument and parameter spacing and line splitting; §12.2 parameter attribute placement | strategy B lane over the retained rule (`method-argument-space-lane`), parameter-attribute blank-line pattern | probes `mas-valid-call`, `-valid-multiline-call`, `-valid-param-attribute-standalone` (accepted); `mas-invalid-declaration-spacing`, `-multiple-spaces-after-comma`, `-no-space-after-comma`, `-partly-multiline-call`, `-space-before-comma` (rejected); suite `parameter-attribute-blank-line`, `parameter-attribute-inline-multiline`; mixed `M2`, `M6`; gap `attribute-parameter-valid` |
| none (gaps, supplemental checks) | §5.2 final-case termination and the bare multi-line case condition; §6 pipe spacing and placement; yield from arrays; arrays; attributes; enum visibility; anonymous-class attribute placement | `src/CaseFlow/` and `src/Supplemental/` | suite `case-condition-multiline-*`, `pipe-*` (8, PHP 8.5), `array-yield-from-*`; gap cases for arrays, enum, attributes, pipe and yield from, one accepted and one rejected form each (the rejected ones name the exact expected code) |
| base preset rest | every other rule of the unmodified `@PER-CS3x0` preset counts toward the verdict | `base-preset-lane` | the conforming baseline and every accepted case being Accepted with 8 of 8 checks; the rejected ones above carry `STRATEGY_B_BASE_RULE_DIFFERENCE` where the preset itself rejects |

The four prototype witnesses and the other controls of P4-02, P4-03 and P4-04 (paired, mixed and real-tool controls, the 221 mutation rows, the real-tool integration of the command) are unchanged and are not rerun here for repetition: they run in the existing CI jobs on the same content, and the command-level proof added here is the table above. The Phase 4 ledger records each of them.

## 6. Limits that stand

- The suite and these cases are evidence for the rules they exercise. A pass does not establish full PER-CS 3.1 coverage, and the 48 donor disputes (free prose of fall-through comments) stay documented as the human-proof boundary of DEC-009: the command proves a mechanically established violation and the closed wording grammar, and it does not judge the meaning of a comment.
- The workarounds stay in place with their retirement condition (the suite passing with `--strict` is necessary and not sufficient: every displaced obligation must also be shown verified through the composed command without the workaround, for an exact tool version and configuration). None is retired by this unit.
- Source that needs PHP 8.5 is verified only on a PHP 8.5 host; on 8.4 it is an Error and the run is incomplete.
- Native PHP 8.6 release qualification, the host matrix completion (P5-02), the external Consumer Harness (P5-03) and the pre-release acceptance are not part of this unit.

## 7. Automation

`.github/workflows/ci.yml` gets one job, `suite-qualification`, a matrix of PHP 8.5 lowest (`--strict`, FULL), PHP 8.5 highest (`--strict`, FULL) and PHP 8.4 highest (applicable PARTIAL), each running `scripts/qualify-composed-suite.sh` once, printing the run record and part of the required `CI gate`. It reuses the same list and the same script as this record; no other mechanism is replaced or duplicated.
