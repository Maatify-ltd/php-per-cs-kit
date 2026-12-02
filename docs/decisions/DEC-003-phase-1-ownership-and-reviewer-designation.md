# DEC-003 — Phase 1 ownership statement and deferral of reviewer designation

- **Decision ID:** `DEC-003`
- **Title:** Phase 1 ownership statement and deferral of reviewer designation
- **Status:** `SUPERSEDED`
- **Date:** `2026-12-01`
- **Decision Authority:** The Project Owner [recorded these decisions](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1#issuecomment-7294208347) on 2026-12-01 in response to the independent review of Phase 1. This record becomes effective when its pull request is merged with the Owner's explicit authorization.
- **Scope / Concern:** Who holds the rights to the package, the relation between the standards freeze and the kit's release gate, and when the independent reviewers required for release verification are designated.
- **Supersedes:** —
- **Superseded By:** [`DEC-007`](./DEC-007-standards-upgrade-to-14505ab.md)
- **Canonical Contract / Current Owner:** This record. Release verification is owned by the pinned [CI Workflow Standard §2.5 and §2.6](../php-engineering-standards/standards/packages/CI_WORKFLOW_STANDARD.md).

## Context

The independent review of Phase 1 found that the Owner's authorization, the rights-holder statement, and the relation between the standards freeze and the kit's release gate were not recorded durably, and that the reviewer-designation requirement of release verification had no recorded plan.

## Decision

- Maatify Ltd. is the rights holder of `maatify/php-per-cs-kit`. The Owner confirmed it, and `LICENSE` and the `proprietary` license identifier rely on it.
- **Standards adoption is independent of the kit's release readiness.** The Owner [clarified](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1#issuecomment-7294994341) that the kit's reviewer designation is not a condition of the standards freeze. When the Phase 1 pull request is merged with the Owner's explicit authorization and the adoption is completed as VALID, the first completed VALID Adoption establishes the Frozen Version Baseline for the adopted standards under Standard Versioning Policy §§3.3 and 6. This record neither delays, conditions, nor performs that freeze, and no adoption is claimed complete before the merge.
- **Reviewer designation is a separate release requirement.** The Phase 1 milestone ends without proof of release readiness. Reviewer identities and the designation mechanism that Release Artifact Verification requires (CI Workflow Standard §2.5, in particular the reviewer authority rule of §2.5.6) are not decided here. They are decided by a later Decision Record that must be `ACTIVE`, indexed, and authorized in the first parent of the exact candidate release SHA. It blocks only this package's own release candidate, Stable release, tag, and publication. It does not block foundation adoption or implementation phases.
- `PHP_PER_CS_KIT_PACKAGE_REFERENCE.md` exists as a minimal placeholder naming where the package verification profile will be recorded. It claims no Release Artifact Verification (RAV) and no Published Artifact Verification (PAV).
- Protection of the `main` branch is an open Owner or administrator item and is not claimed by this repository.

## Rationale

The standards freeze is a property of a completed VALID Adoption, while reviewer designation is a property of this package's own release candidate. Treating them as one gate would block adoption on a decision that only a release needs, and the Owner directed that they stay separate.

## Consequences

Phase 1 can be reviewed and merged on the foundation alone, and its merge with a completed VALID adoption freezes the adopted central versions independently of the kit. The first release candidate of the kit is blocked until the reviewer-designation decision is `ACTIVE` and indexed in that candidate's first parent.
