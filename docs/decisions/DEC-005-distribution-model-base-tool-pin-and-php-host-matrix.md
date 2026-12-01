# DEC-005 — Distribution model, base-tool pin, and PHP host matrix

- **Decision ID:** `DEC-005`
- **Title:** Distribution model, base-tool pin, and PHP host matrix
- **Status:** `PROPOSED`
- **Date:** `2026-12-01`
- **Decision Authority:** Phase 2 of [Roadmap #1](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1) assigned by the Project Owner on 2026-12-01. The Roadmap reserves the distribution model, the constraint on the base tool, and the PHP matrix for a decision after evidence. The record stays `PROPOSED` and is not implementation authority until the Owner approves it and it is marked `ACTIVE`.
- **Scope / Concern:** How consumers install the kit, how its base tool `friendsofphp/php-cs-fixer` is constrained, and which PHP hosts the kit may claim.
- **Supersedes:** —
- **Superseded By:** —
- **Canonical Contract / Current Owner:** The pinned [Composer Package Standard §15 and §17](../php-engineering-standards/standards/packages/COMPOSER_PACKAGE_STANDARD.md) and [CI Workflow Standard §6 and §7](../php-engineering-standards/standards/packages/CI_WORKFLOW_STANDARD.md). This record owns only the kit-specific choices below.

## Context

The evidence is in [docs/evidence/phase-2](../evidence/phase-2/README.md): 21 real library manifests, 3 PHP hosts, 2 resolution lanes, and the pinned tool run on the real interpreters. Three facts decide the questions:

1. Adding the kit to a consumer's `require-dev` caused no resolution failure in the highest lane and no conflict with any existing `php-cs-fixer` or Symfony constraint. In the lowest lane it fails for every consumer that declares platform PHP 8.2, because the kit's own `require.php` is `^8.4`.
2. An isolated tool environment resolved for every consumer and host and leaves the consumer manifest untouched.
3. `php-cs-fixer 3.95.32`, the latest release, supports PHP syntax only up to 8.5. It refuses to run on 8.6, and on an 8.4 host it fails explicitly on 8.5-only syntax.

## Decision (proposed)

- **Distribution.** Two supported routes, both without a shared mutable executable, without `--ignore-platform-reqs`, and without forced upgrades of unrelated dependencies:
  - **Direct:** `require-dev` in a consumer whose declared minimum PHP is 8.4 or later (9 of the 21 studied).
  - **Isolated tool environment:** a separate Composer root (for example `tools/per-cs-kit/`) for a consumer that declares a lower minimum PHP (12 of the 21). The kit's `^8.4` is a requirement of the tool, not a statement about what the consumer supports.
- **Kit constraint.** `require.php` stays `^8.4`: technical compatibility, not a support claim, as `DEC-004` set it.
- **Base tool pin.** The kit requires `friendsofphp/php-cs-fixer` at the exact version `3.95.32`. Composer Package Standard §17 allows an exact pin for a documented compatibility reason. The reason is that each workaround's removal condition is bound to an exact upstream version and configuration, and that with this version all 21 manifests resolved in every case where the kit's own PHP requirement is satisfied and the manifest resolves without the kit (the 11 that already require `php-cs-fixer` included). Every pin change requires repeating this study.
- **PHP host matrix.**
  - **8.4:** the tool runs. Source that uses newer syntax must fail explicitly (observed `exit 4`) and never pass silently. `--strict FULL` qualification is not obtainable on 8.4, as the Roadmap already states.
  - **8.5:** the tool runs and is the qualification host.
  - **8.6:** the kit must fail closed. It must not enable `setUnsupportedPhpVersionAllowed`, whose own warning says code may be modified in a wrong way.

## Open for the Owner

- **PHP 8.6.** No tool release supports it today. Recommended: claim no 8.6 runtime support until the tool supports it, and keep the foundation-level 8.6 CI lane. The alternative, an evidence-based exception allowing the unsupported mode, needs its own decision and proof.
- **Pin approval.** Approve exact `3.95.32`, or choose a different constraint with the evidence it would need.
- **Routes.** Approve both routes, or only the isolated environment for all consumers.

## Consequences

Phase 3 compares workaround strategies on top of the pinned tool, and Phase 5 repeats this study as an external Consumer Harness, including package-by-package drift and consumer migration, which this study did not measure. No code, tag, release, or consumer adoption follows from this record.
