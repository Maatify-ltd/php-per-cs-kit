# DEC-002 — Selective pinned adoption of the Maatify engineering standards

- **Decision ID:** `DEC-002`
- **Title:** Selective pinned adoption of the Maatify engineering standards
- **Status:** `SUPERSEDED`
- **Date:** `2026-12-01`
- **Decision Authority:** The Project Owner [approved Roadmap R1.1](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1#issuecomment-7293428286), whose Phase 1 adopts the central standards at `18dec6dd08b9dfb46cc51873b70e66a61d6541b5`. The Owner [directed Phase 1 to start](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1#issuecomment-7294208347) on 2026-12-01 after the adoption and freeze consequences were disclosed. This record becomes effective when its pull request is merged with the Owner's explicit authorization.
- **Scope / Concern:** The local Selective Pinned Adoption for the standalone `maatify/php-per-cs-kit` package at `/`.
- **Supersedes:** —
- **Superseded By:** [`DEC-004`](./DEC-004-standards-upgrade-to-028ae94.md)
- **Canonical Contract / Current Owner:** [STANDARDS_MANIFEST.md](../php-engineering-standards/STANDARDS_MANIFEST.md) owns the pin inventory. The pinned [Standards Adoption Standard](../php-engineering-standards/standards/STANDARDS_ADOPTION_STANDARD_AR.md) owns the adoption mechanism.

## Context

The package is the development-only verification kit that `DEC-062` of the central repository requires. It follows the Maatify standards, so it adopts them from the central repository at an exact commit. The central repository's Owner Version Finalization approved the versions in that snapshot.

## Decision

- Pin `Maatify-ltd/php-engineering-standards` at `18dec6dd08b9dfb46cc51873b70e66a61d6541b5` (tree `c35e0c911e7f959fa1cdc83d7f55bf5ec2a99b90`). Activate `composer-package` `5.0.0` and `repository-governance` `4.0.0`, both at `/`.
- Pin the three Control Set files and eleven applicable Standards from that exact commit, listed below.
- `std-public-contract-evolution` is excluded because the package is unpublished. Its canonical applicability does not apply while a scope has no Published Public/Consumer Contract. It becomes applicable on first publication.
- `std-external-provider-verification` is excluded because the package has no provider-specific contract.
- `std-php-coding-style` and `std-php-source-documentation` are included. No canonical exclusion covers the absence of PHP, and `std-package-building` links to both. The package has no repository-owned PHP at this snapshot. Their obligations attach as PHP is introduced, with no waiver and no conformance claim.
- Adopt with no Additional Standards, Operational Assets, mixed pins, or exceptions.

| Exact upstream path | Version | Git blob |
| --- | ---: | --- |
| `standards/GITHUB_PHASE_STACK_WORKFLOW_AR.md` | `5.0.0` | `c1bbc75d7de3c66bc56f1a42ee7b90dbe9366f45` |
| `standards/STANDARDS_ADOPTION_STANDARD_AR.md` | `5.0.2` | `2d9849361ff3b99561b7cb4cb40e11e70dd2e190` |
| `standards/ai/AI_COLLABORATION_WORKFLOW_AR.md` | `13.0.0` | `18ead6a9b173133eb9c3aee6d11b1e6b117180ca` |
| `standards/governance/DECISION_GOVERNANCE_STANDARD_AR.md` | `1.0.0` | `2c21ee8b3611eb234641bb3c9640ee3ccc756e5f` |
| `standards/governance/DOCUMENTATION_LIFECYCLE_STANDARD_AR.md` | `3.1.1` | `fa7a2758dcee6748fe4ab10a8b69ef177053c885` |
| `standards/packages/CI_WORKFLOW_STANDARD.md` | `9.0.0` | `9544d35b016432594fc6a48301cc27f99c9e4232` |
| `standards/packages/COMPOSER_PACKAGE_STANDARD.md` | `9.0.0` | `ab9879cf51c742a59222f5cf8f64b5bbbf625278` |
| `standards/packages/LIBRARY_PRESENTATION_STANDARD.md` | `7.0.1` | `83a25ab15baab1acc2e52a2f773c0a5ca2faf712` |
| `standards/packages/PACKAGE_BUILDING_STANDARD.md` | `7.1.0` | `be526238d2cb1dce84d9bef0137327c93be94eaf` |
| `standards/php/PHP_CODING_STYLE_STANDARD.md` | `1.0.3` | `1f3581b9e98ee336fac01847a86f71d094db97f9` |
| `standards/php/PHP_SOURCE_DOCUMENTATION_STANDARD.md` | `1.0.0` | `92864c0a696af4b571bb9ba8fdd527be9d076d33` |
| `standards/profiles/COMPOSER_PACKAGE_PROFILE.md` | `5.0.0` | `9c7930b8cc7cf60af348db93920ecea207a6644a` |
| `standards/profiles/REPOSITORY_GOVERNANCE_PROFILE.md` | `4.0.0` | `4ec0c4513b9c49480996bc9e6e0bb48d9639f4ed` |
| `standards/testing/TESTING_STANDARD.md` | `5.0.0` | `f2ab8669841fccbbc2bc05c7eb9a077dee0d2120` |

## Rationale

Pinning one exact commit keeps the adopted standards reproducible and stops floating references. Including the PHP source standards, instead of excluding them for lack of PHP, keeps local reference closure valid and avoids an applicability claim that would have to be reversed with the first source file.

## Consequences

The first completed VALID Adoption of this snapshot establishes the Frozen Version Baseline for `std-composer-package` `9.0.0`, `std-package-building` `7.1.0`, `std-library-presentation` `7.0.1`, `std-ci-workflow` `9.0.0`, and `std-testing` `5.0.0`. The package re-evaluates applicability and updates the manifest when it is first published or when it introduces provider-specific contracts. Upgrades follow the pinned Adoption Standard.
