# PHP PER-CS 3.1 conformance fixtures 2.0.0

This neutral suite provides evidence of composite verification coverage for §5
of the PHP Coding Style Standard against
[PHP-FIG PER Coding Style 3.1](https://github.com/php-fig/per-coding-style/blob/3.1.0/spec.md).
It is evidence for the rules it exercises. Your tool and configuration still
determine coverage for the rest of PER-CS 3.1. A suite pass alone does not
establish full PER-CS 3.1 coverage.

The runner supports PHP 8.0 or newer. Every fixture parses on PHP 8.0 unless it
declares `requires`. This repository's CI validates the suite on PHP 8.0, so
the claim is tested.

Version 2.0.0 contains all 1.0.0 fixtures byte-for-byte and adds two groups of
cases. The first group covers places where a PER-CS 3.0 tool preset rejects
valid 3.1 code or accepts a 3.1 violation, together with baseline controls
that the preset already handles correctly. The second group contains the four
pipe regression cases documented in §5 of the PHP Coding Style Standard. The
1.0.0 directory stays unchanged for existing pins.

Use all three files from this directory at the same exact source commit. Keep
that commit pinned when reusing the suite. Subsequent suite changes belong in a
new versioned directory.

## Run the suite

Use PHP 8.0 or newer for the runner. Create a disposable checkout and install
its normal CI dependencies. Pass an existing directory that the style check
scans and the exact command and arguments used in CI. For example:

```sh
php /path/to/suite/check.php --strict /path/to/disposable-checkout src 1,8 -- composer check:style
```

Use the rejection exit codes documented by your tools. The runner first verifies
the checkout passes without a fixture. It then injects one syntactically valid
fixture at a time, checks the command result and confirms the fixture was not
rewritten. Each file is named `per-cs-fixture-<id>.php`. The runner removes its
fixture after each invocation. A successful run requires both the accepted and
rejected cases to behave as specified.

If the checker accepts a reviewer-confirmed exception for unusual wording,
prepare its review records in the disposable checkout before running the suite.
The `review` entries in `fixtures.php` give the exact line, case label and comment.
Combine those with the fixture's destination path, for example
`src/per-cs-fixture-fall-through-reviewed.php`. Prepare records for all marked
cases, including negative controls, so they test the limits of the review
mechanism. A tool that directly evaluates the same assertion can use the
fixtures without review records. Review records provide context for the test
and the expected results stay the same.

`php check.php --validate` checks the fixture sources without a checkout.

## Partial runs and release qualification

Some fixtures declare `requires`, the lowest PHP version that can parse them.
All pipe fixtures need PHP 8.5. This is a requirement on the PHP that runs
`check.php`. It is not a statement about which PHP versions your code or your
tool supports.

On an older runner the suite prints `SKIP` for each such fixture and ends with
`PARTIAL`. A partial run is useful as local evidence but is not release
qualification. With `--strict`, any skipped fixture fails the run. In run mode,
a strict run that would skip a fixture fails before running any command.
`--strict` may appear anywhere before the `--` command separator.

The final line says which mode ran. `--validate` reports fixtures as validated
and states that no verification command was run. Run mode reports fixtures as
exercised through the verification command. Validation output is not release
evidence.

A verification kit release requires a run-mode `--strict` result that reports
`FULL` with every fixture exercised through the verification command, using the
kit's composed command. This repository's CI validates every fixture in a
dedicated PHP 8.5 job with `--validate --strict`. That job checks the suite
itself and does not qualify any tool.

## Coverage added in 2.0.0

Each fixture names the PER-CS 3.1 section it exercises in `rule`. The last
column shows the result from `friendsofphp/php-cs-fixer` 3.95.32 with
`@PER-CS3x0`, the newest preset in the latest release at the time of writing.

| Gap | PER-CS 3.1 obligation | Fixtures (accepted / rejected) | `@PER-CS3x0` result |
|---|---|---|---|
| False positive | §5.2 a clear fall-through comment, as in the 3.1 examples | `fall-through-no-break-example`, `fall-through-deliberate-example` / (1.0.0 cases) | Rejects both. `no_break_comment` accepts only the exact comment `no break`, so it also rejects the accepted 1.0.0 fall-through fixtures |
| Partial coverage | §5.2 the final non-empty case terminates | — / `final-case-missing-break`, `final-case-fall-through-comment` | Accepts the missing termination. Rejects a fall-through comment on the final case (`no_break_comment`) |
| Missing coverage | §5.2 a multi-line case condition is parenthesized | `case-condition-multiline-parenthesized` / `case-condition-multiline-bare` | Accepts the violation |
| Missing coverage | §6.2 spaces around `\|>` | `pipe-single-line-spacing` / `pipe-missing-spaces` | Accepts the violation |
| Baseline | §6.4 a pipe starts its continuation line | `pipe-leading-placement` / `pipe-trailing-placement` | Correct |
| Missing coverage (§5 regression) | §6.4 placement after a multi-line block comment | `pipe-comment-line-break-leading` / `pipe-comment-line-break-trailing` | Accepts the violation |
| Missing coverage (§5 regression) | §6.4 continuation indent after a multi-line operand | `pipe-multiline-operand-indent` / `pipe-multiline-operand-overindent` | Accepts the violation |
| False positive | §8 multi-line attribute on an anonymous class | `anonymous-class-attribute`, `anonymous-class-multiline-attribute` / — | Rejects the multi-line case (`class_definition`) |
| Missing coverage | §8 anonymous-class attributes start on the line after `new` | — / `anonymous-class-attribute-same-line` | Accepts the violation |
| False positive | §12.2 optional blank line before a parameter's attributes | `parameter-attribute-blank-line` / — | Rejects (`method_argument_space`) |
| Baseline | §12.2 parameter attributes on their own line in a multi-line list | — / `parameter-attribute-inline-multiline` | Correct |

The four §5 regression fixtures reproduce the Standard's snippets byte-for-byte.

## Coverage the kit must prove

The suite exercises the cases above. It does not enumerate every obligation
that a preset rule covers. A verification kit that overrides or disables a
preset rule displaces every obligation that rule represents, not only the
false positive that motivated the override. Under §5 of the Standard, the kit
must show that each displaced obligation is still verified through its composed
command. Fixtures for the false positive alone are not enough.

| Preset rule changed by the kit | Obligations the kit must keep verified |
|---|---|
| `no_break_comment` | §5.2 a clear comment for every deliberate fall-through from a non-empty case, in every case shape, and no fall-through comment on the final non-empty case |
| `class_definition` | §4.1 and §8 class and anonymous-class declaration layout: `extends` and `implements` lists, brace placement, and constructor arguments |
| `method_argument_space` | §4.5 and §4.7 argument and parameter spacing and line splitting, and §12.2 parameter attribute placement |

The kit owns this proof. It provides its own fixtures beyond this suite, plus
evidence that the shared suite passes with `--strict`. Obligations that no
preset rule enforces are gaps rather than displaced obligations. Examples are
final-case termination beyond the comment check above, and anonymous-class
attribute placement. The kit's supplemental checker must cover them; see
*Coverage added in 2.0.0*.

The preset rejects the inherited 1.0.0 fixture `fall-through-final-case` only
because `no_break_comment` does not accept the `No break` comment in its first
case. Its intended violation, a final case that claims to fall through, is
covered separately by `final-case-fall-through-comment`.

## Retiring a kit workaround

A kit override or supplemental check is retired only when all of these hold
for an exact upstream tool version and configuration:

- the composed command without the workaround passes this suite with `--strict`, including the §5 regression fixtures;
- every obligation displaced by the workaround, as listed above, is shown to be verified through that composed command; and
- the result is recorded with the exact tool version and configuration.

A suite pass is necessary evidence for retirement, but not sufficient on its own.
