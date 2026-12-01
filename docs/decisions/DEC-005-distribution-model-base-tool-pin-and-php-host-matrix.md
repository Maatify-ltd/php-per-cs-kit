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

The evidence is in [docs/evidence/phase-2](../evidence/phase-2/README.md): a resolution screen over 21 manifests, and real installs and real tool execution on exact qualified interpreters for nine consumer and host combinations (six consumers). Findings that decide the questions:

1. **Direct installation cannot serve every consumer.** All 12 studied consumers whose declared minimum is PHP 8.2 fail to resolve the kit at their declared minimum (36 of 36 cases), because the kit requires `php ^8.4`. A real install confirmed the same conflict as a control. A consumer's own minimum cannot change to fit a development tool.
2. **Where direct installation works, it adds only the tool** for the consumers that resolved (4 of the 6 representatives, on supported 8.4 and 8.5 hosts). It is not proven for every consumer: one consumer's locked `php-cs-fixer/shim` older than the kit's tool floor blocks the minimal transition, and none of the studied consumers declares the kit's exact dependency policy, so route A does not establish that policy contract. `composer install` also does not establish platform compatibility (a consumer installed on 8.6.0 under an overridden platform, while its own constraint excludes 8.6).
3. **An isolated tool root installed on 9 of 9 combinations in both lanes**, with the kit's exact policy verified before resolution, the policy gate and audit passing after installation, and `check-platform-reqs` passing on the actual interpreter. The installed tool ran in 8 of 9 combinations in each lane; native PHP 8.6.0 refuses (1 of 9). The consumer's source, manifest and lock were unchanged, and its existing lint config, selected explicitly, gave the same result as the baseline's own tool.
4. **Baseline defects exist and are not the kit's:** a stale existing lock and a known advisory in a consumer's own lock failed independently of the kit and are reported as such.
5. **`php-cs-fixer 3.95.32`, the latest release, supports PHP syntax only up to 8.5.** It refuses to run on 8.6 although Composer resolves it there. A separately installed copy of the same tool version, executed by an 8.5.13 interpreter, checked the source of a consumer whose constraint admits 8.6. That is a consumer integration observation, not native 8.6 execution and not support for 8.6-only syntax.
6. The exact and the range constraint on the tool produced the same resolution today for all 11 consumers that already require it. That is not proof of equivalence for future releases.

## Proposed decision

- **Distribution.** Route B, an isolated tool root with the kit's exact dependency policy (for example `tools/per-cs-kit/`), is the primary route for every consumer. Route A (`require-dev`) is optional, and only where the consumer's declared minimum PHP, its resolved graph, its policy and config, and the tool host permit it. Neither route allows a shared mutable executable, `--ignore-platform-reqs`, forced upgrades of unrelated dependencies, or a change of the consumer's public minimum.
- **Kit constraint.** `require.php` stays `^8.4` (technical compatibility, as `DEC-004` set it) **until the Owner decides the release boundary below**. The constraint is a requirement of the tool, not a statement about what consumers support.
- **Base tool constraint.** The exact pin `3.95.32` is **not** adopted as the published constraint. The study did not show patch-specific behavior that would justify it under Composer Package Standard §17. Proposed, provisionally: `friendsofphp/php-cs-fixer` as a compatible range whose lower bound is the qualified baseline `3.95.32` (`^3.95.32`), so the kit's CI lowest lane qualifies exactly that version and its highest lane the latest, with requalification of the composed behavior. `3.95.32` is the experiment and qualification baseline. A narrower constraint is justified only if Phase 3 documents a patch-specific requirement, with its removal condition.

## PHP 8.6 and the release boundary (open for the Owner)

A release with `require.php` `^8.4` is qualified under CI Workflow Standard §7 on every admitted Stable minor, 8.6 included, and the latest admitted minor cannot be exempted. A foundation-level 8.6 job and a refusal to run on 8.6 do not qualify it, and the standards are not modified. A tool executed on an 8.5 interpreter over a project that runs on 8.6 is a useful consumer integration route; it is not a native 8.6 qualification and is not presented to the Owner as an exemption.

1. **Hold the release (recommended).** Continue experimental Phase 3 work on qualified 8.5, and do not release while 8.6 is admitted and unverified. The hold ends when native 8.6 compatibility is actually qualified, for example by a tool release that supports it.
2. **Narrower unpublished kit-only constraint** `>=8.4 <8.6`, only if a timely first release requires it, with qualified 8.4 and 8.5 tool execution. Composer then refuses the kit on 8.6.0 at install time (exit 2). Consumers whose runtime is 8.6 use route B when their source syntax is supported. This changes the kit's own manifest, never a consumer's contract, uses no unsupported-version mode, and is **not** an 8.6 qualification. It needs an explicit Owner decision, and a later widening is a new reviewed change.

Neither option uses the unsupported-version mode as a routine workaround: it warns that code may be modified wrongly, and clean results on two files prove nothing.

## Open for the Owner

- Approve route B as primary and route A as optional on the conditions above, or route B only.
- Approve the provisional compatible range `^3.95.32`, or require an exact pin with a documented reason.
- Choose the release boundary: option 1 or option 2.

## Consequences

Phase 3 compares workaround strategies on top of `3.95.32` and continues on qualified 8.5. Phase 5 repeats this study as an external Consumer Harness against the implemented kit. No code, tag, release, or consumer adoption follows from this record.
