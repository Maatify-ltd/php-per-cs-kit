# DEC-005 — Distribution model, base-tool constraint, and PHP host path

- **Decision ID:** `DEC-005`
- **Title:** Distribution model, base-tool constraint, and PHP host path
- **Status:** `PROPOSED`
- **Date:** `2026-12-01`
- **Decision Authority:** Phase 2 of [Roadmap #1](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1), started by the Project Owner's instruction [recorded here](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1#issuecomment-7309204756) on 2026-12-01. The Roadmap reserves the distribution model, the constraint on the base tool, and the PHP matrix for a decision after evidence. This record stays `PROPOSED` and is not implementation authority until the Owner approves specific choices and it is marked `ACTIVE`.
- **Scope / Concern:** How consumers install and run the kit, how its base tool `friendsofphp/php-cs-fixer` is constrained, and how the kit can be qualified on the newest PHP minor that its constraint admits.
- **Supersedes:** —
- **Superseded By:** —
- **Canonical Contract / Current Owner:** The pinned [Composer Package Standard §15 and §17](../php-engineering-standards/standards/packages/COMPOSER_PACKAGE_STANDARD.md) and [CI Workflow Standard §6 and §7](../php-engineering-standards/standards/packages/CI_WORKFLOW_STANDARD.md). This record owns only the kit-specific choices below.

## Context

The evidence is in [docs/evidence/phase-2](../evidence/phase-2/README.md): a resolution screen over 21 manifests, and real installs and real tool execution on exact qualified interpreters for a representative set. Findings that decide the questions:

1. **Direct installation cannot serve every consumer.** All 12 studied consumers whose declared minimum is PHP 8.2 fail to resolve the kit at their declared minimum (36 of 36 cases), because the kit requires `php ^8.4`. A real install confirmed the same conflict as a control. A consumer's own minimum cannot change to fit a development tool.
2. **Where it can be installed, direct installation is clean.** On consumers whose minimum is 8.4 or later, `composer require --dev` added only the kit (0 changed and 0 unrelated packages) and the tool ran. Adding the tool to a graph that did not have it adds the tool's own closure only. A consumer's lowest lane starts using the kit's tool version instead of an older one.
3. **An isolated tool root works for every profile tested**, including the legacy ones, with its own audit, without touching the consumer, and with the consumer's existing lint config still runnable beside it.
4. **Baseline defects exist and are not the kit's:** a stale existing lock and a known advisory in a consumer's own lock failed independently of the kit.
5. **`php-cs-fixer 3.95.32`, the latest release, supports PHP syntax only up to 8.5.** It refuses to run on 8.6 although Composer resolves it there. The same installed tool, executed by a separate 8.5.13 interpreter, checked the source of a consumer whose runtime was 8.6.0.
6. The exact and the range constraint on the tool produced the same resolution today for all 11 consumers that already require it.

## Proposed decision

- **Distribution.** Route B, an isolated tool root (for example `tools/per-cs-kit/`), is the supported route for every consumer. Route A (`require-dev`) is optional for a consumer whose declared minimum PHP is 8.4 or later and whose graph resolves with it. Neither route allows a shared mutable executable, `--ignore-platform-reqs`, forced upgrades of unrelated dependencies, or a change of the consumer's public minimum.
- **Kit constraint.** `require.php` stays `^8.4` (technical compatibility, as `DEC-004` set it) **until the Owner decides the 8.6 question below**. The constraint is a requirement of the tool, not a statement about what consumers support.
- **Base tool constraint.** The exact pin `3.95.32` is **not** adopted as the published constraint. The study did not show patch-specific behavior that would justify it under Composer Package Standard §17. Proposed: `friendsofphp/php-cs-fixer` as a compatible range whose lower bound is the qualified baseline `3.95.32`, so the kit's CI lowest lane qualifies exactly that version and its highest lane the latest. `3.95.32` remains the qualification baseline for Phase 3. An exact pin is reconsidered only if Phase 3 shows that a workaround depends on a patch-specific behavior, and then with its removal condition recorded, not a rerun of this study for every patch.

## PHP 8.6 and the release contract (open for the Owner)

A release with `require.php` `^8.4` is qualified under CI Workflow Standard §7 on every admitted Stable minor, 8.6 included. A foundation-level 8.6 job and a refusal to run on 8.6 do not qualify it, and the standards are not modified. Options with their evidence:

1. **Separate tool host (recommended to prototype).** The tool runs under a qualified 8.5-or-later interpreter that is separate from the consumer's runtime, over source up to PHP 8.5 syntax. Demonstrated end to end for an 8.6 consumer (consumer runtime 8.6.0, tool executed by 8.5.13, exit 0). It needs route B, a kit-owned way to select the tool interpreter (Phase 4), and the Lead's and Owner's acceptance that this satisfies §7 and `DEC-062`, with the stated limit that source using newer-than-8.5 syntax cannot be checked.
2. **Wait for a tool release that supports 8.6.** No release does today. No unsupported mode is used as a routine workaround: it warns that code may be modified wrongly, and two clean files prove nothing.
3. **Narrow the kit-only constraint** to `>=8.4 <8.6` while the kit is unpublished. Composer then refuses the kit on 8.6.0 at install time (exit 2). This changes the kit's own manifest, never a consumer's, and needs an explicit Owner decision with its impact: route A on an 8.6 lane cannot install the kit, route B is unaffected.

No release candidate or Stable release can be qualified while 8.6 is admitted and unverified under §7. Phase 2 and 3 progress is experimental and is not release readiness.

## Open for the Owner

- Approve route B as primary and route A as optional, or route B only.
- Approve the compatible-range constraint with `3.95.32` as the lower bound, or require an exact pin with a documented reason.
- Choose how to resolve 8.6 before release: option 1, 2 or 3.

## Consequences

Phase 3 compares workaround strategies on top of `3.95.32` and designs the tool-interpreter selection if option 1 is chosen. Phase 5 repeats this study as an external Consumer Harness against the implemented kit. No code, tag, release, or consumer adoption follows from this record.
