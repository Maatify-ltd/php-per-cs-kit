# DEC-010 — Consumer-declared PHP source scope for the composed command

- **Decision ID:** `DEC-010`
- **Title:** Consumer-declared PHP source scope for the composed command
- **Status:** `ACTIVE`
- **Date:** `2026-12-08`
- **Decision Authority:** The Project Owner chose the second option of the [F10-02 evidence](../evidence/phase-4/p4-04/README.md#6-lead-re-review-of-f10-02-mixed-templates-and-a-swapped-index-entry) («اعتمد الحل الثاني») on the [final Lead recommendation](https://github.com/Maatify-ltd/php-per-cs-kit/pull/10#pullrequestreview-6237396244); the [Lead execution assignment](https://github.com/Maatify-ltd/php-per-cs-kit/pull/10#issuecomment-7513485548) records it and directs this record and the minimal interface. The decision was execution authority inside P4-04 only. The Project Owner then [authorized the activation](https://github.com/Maatify-ltd/php-per-cs-kit/pull/10#issuecomment-7536411285) of this record on 2026-12-09 («اعتمد») for the bounded pre-merge reconciliation in this pull request. That is not an acceptance of the code and not a permission to merge, tag, release, publish or start Phase 5.
- **Scope / Concern:** Who decides which non-conventional files are maintained PHP source, and what the composed command does with a file that is declared PHP but that its lanes do not examine.
- **Supersedes:** —
- **Superseded By:** —
- **Canonical Contract / Current Owner:** The pinned [PHP Coding Style Standard §§3 to 5](../php-engineering-standards/standards/php/PHP_CODING_STYLE_STANDARD.md) (normative and unchanged). Tool constraint and distribution: [`DEC-005`](./DEC-005-distribution-model-base-tool-pin-and-php-host-matrix.md). Pin: [`DEC-007`](./DEC-007-standards-upgrade-to-14505ab.md). Strategies A, B, B: [`DEC-009`](./DEC-009-empty-class-body-brace-in-strategy-b.md), the single current owner, which superseded [`DEC-008`](./DEC-008-mechanical-proof-boundary-for-fall-through-verification.md) (historical) and carries it forward; this record changes neither. No central standard changes.

**Lifecycle.** This record was `PROPOSED` until 2026-12-09, when it became `ACTIVE`, together with its `DECISIONS_INDEX.md` row, on the Owner authorization cited above. The date of the decision (2026-12-08) is unchanged. It supersedes no decision, adds only the consumer-declared source scope that the command already implements (never a waiver and no support for another suffix), and is not retroactive authority for any earlier state of the code.

## Context

The base tool's lanes examine only files whose name ends in `.php`. The command already identifies, mechanically, maintained PHP under other names (PHP-associated suffixes, a `#!` PHP line, a PHP opening tag at the start, a PHP block in an `html`, `htm` or `xhtml` template) and reports them as Unresolved, never as silent omissions. No further rule is mechanically sound: a mixed template under a name such as `.tpl`, or an extensionless file that starts with markup, cannot be told from data or documentation that merely contains a PHP tag, and a growing list of suffixes or content heuristics would be a policy nobody approved. The evidence of F10-02 §6 stated three options; the Owner chose the second.

## Decision

1. **The consumer owns the scope.** The consumer decides which unconventional files are maintained PHP and keeps that decision in the repository-owned, version-controlled command it already runs. The automatic identification stays; a declaration is an **addition** to it, never an allowlist, an exemption or a replacement. A tag inside a file is not proof that the file is maintained code (Markdown, JSON and shell examples are not).
2. **The interface is one repeatable option:** `check --php-source=<relative-file>`, naming an exact file relative to the working directory. No extension list, no glob or wildcard language, no mandatory manifest or configuration file, no new public service API. Without the option the command keeps its present meaning and its stated limits.
3. **What a declaration does.** The path is judged as given (empty, NUL byte, stream-wrapper form: `ROOT_PATH_REFUSED`-style refusal; absolute path or `..`: usage error, as for a root), then lexically normalised like a root, and matched with the identity of a file that a root actually captured. A selected `.php` file stays examined by every applicable lane and keeps its findings; naming it again changes nothing. A valid regular file inside the roots that is not selected by name is reported as Unresolved `PHP_SUFFIX_NOT_SELECTED` or `PHP_SOURCE_NOT_SELECTED` (one finding per file, however often it is named) even when no heuristic could identify it: the declaration establishes the scope. A declaration that names no such file (outside the roots, absent, a directory, a root, an empty root) is an Error `PHP_SOURCE_DECLARATION_UNMATCHED`; it is never dropped. The one exception is an entry that the inventory itself refused with an Error (a symbolic link, an unreadable file): that refusal already is the explicit non-success, so the declaration adds no second finding for the same entry. The requested scope is then unestablished: no check is counted as executed and the findings already collected are kept.
4. **What a declaration does not do.** It does not make the lanes examine a file that is not named `.php`: this record adds no suffix support and no tool override. A declared file the lanes did not examine is Unresolved even when it is flawless, so the run is never Accepted (exit 3 at best). The command never skips it silently, never renames or copies it to reach the lanes, and never claims full support. A declared `.php` file keeps its real style and compile findings.
5. **Accounting.** The eight required checks and the order Error, Violation, Unresolved are unchanged: 8 of 8 over the captured PHP does not turn an Unresolved scope into Accepted, and every distinct finding is kept.

## Alternatives

- **Option 1: automatic identification only, declared as a limit.** Rejected by the Owner: leaves the unconventional files wholly undetected.
- **Option 3: examine declared files under any name (supply the file to the lanes).** Not chosen: it needs support for names the base tool's lanes do not select, or copies under a different name; both widen the tool contract, DEC-005 and DEC-008 and are not authorized here.
- **A suffix list, glob language or manifest.** Rejected: an unapproved policy surface the Owner did not choose.

## Obligations and limits

The kit does not claim automatic complete discovery of PHP source. A `.tpl` or mixed extensionless file that nobody declares remains outside what the command can establish; the responsibility for declaring it is the consumer's. Documentation, the command help and the ledger state this. Whether and when lanes will support other names is a separate decision.

## Consequences

The command reference, the usage text, the ledger and the evidence describe the option, its non-success result and the limits. The kit's own repository declares no additional PHP path, because it has no maintained PHP file under a non-selected name, so its own invocation and its guard are unchanged.
