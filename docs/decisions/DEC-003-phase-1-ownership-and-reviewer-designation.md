# DEC-003 — Phase 1 ownership statement and deferral of reviewer designation

- **Decision ID:** `DEC-003`
- **Title:** Phase 1 ownership statement and deferral of reviewer designation
- **Status:** `ACTIVE`
- **Date:** `2026-12-01`
- **Decision Authority:** The Project Owner [recorded these decisions](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1#issuecomment-7294208347) on 2026-12-01 in response to the independent review of Phase 1. This record becomes effective when its pull request is merged with the Owner's explicit authorization.
- **Scope / Concern:** Who holds the rights to the package, and when the independent reviewers required for release verification are designated.
- **Supersedes:** —
- **Superseded By:** —
- **Canonical Contract / Current Owner:** This record. Release verification itself is owned by the pinned [Package Building Standard](../php-engineering-standards/standards/packages/PACKAGE_BUILDING_STANDARD.md).

## Decision

- Maatify Ltd. is the rights holder of `maatify/php-per-cs-kit`. The Owner confirmed it, and `LICENSE` and the `proprietary` license identifier rely on it.
- The Phase 1 milestone ends without proof of release readiness. Reviewer identities and the designation mechanism that release verification requires are not decided here. They are decided by a later Decision Record that must be `ACTIVE` before any release candidate. Until then no release candidate, Stable release, freeze, tag, or publication is authorized.
- `PHP_PER_CS_KIT_PACKAGE_REFERENCE.md` exists as a minimal placeholder naming the planned verification-profile location. It claims no Release Acceptance Verification.
- Protection of the `main` branch is an open Owner or administrator item and is not claimed by this repository.

## Consequences

Phase 1 can be reviewed and merged on the foundation alone. The first release candidate is blocked until the reviewer-designation decision is recorded.
