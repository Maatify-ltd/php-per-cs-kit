# Maatify Engineering Standards Adoption Manifest

## Adoption Record

- **Overall Resolution Status:** `VALID`
- **Adoption Model:** Selective pinned adoption
- **Upstream Repository:** `https://github.com/Maatify-ltd/php-engineering-standards.git`
- **Adoption Commit:** `028ae948ee1750d7ecb212991dd70049cd42d079`
- **Adoption Date:** `2026-12-01`
- **Additional Standards:** None
- **Explicit Exceptions/Overrides:** None
- **Mixed-Commit Adoption:** No
- **Operational Assets:** None adopted. The `Pinned Operational Assets Set` is absent.

## Pinned Adoption Control Set

All files below match the exact Adoption Commit byte for byte.

- [Standards Adoption Standard](standards/STANDARDS_ADOPTION_STANDARD_AR.md) — `std-standards-adoption` `5.0.2`
- [Composer Package Profile](standards/profiles/COMPOSER_PACKAGE_PROFILE.md) — `composer-package` `6.0.0`
- [Repository Governance Profile](standards/profiles/REPOSITORY_GOVERNANCE_PROFILE.md) — `repository-governance` `4.0.0`

## Active Profiles

### Activation 1: `composer-package`

- **Profile Version:** `6.0.0`
- **Scope:** `/`
- **Resolution Status:** `VALID`
- **Exception State:** `NONE`
- **Activation:** [Composer Package Profile](standards/profiles/COMPOSER_PACKAGE_PROFILE.md)

### Activation 2: `repository-governance`

- **Profile Version:** `4.0.0`
- **Scope:** `/`
- **Resolution Status:** `VALID`
- **Exception State:** `NONE`
- **Activation:** [Repository Governance Profile](standards/profiles/REPOSITORY_GOVERNANCE_PROFILE.md)

## Resolved Applicable Standards Set

| Standard ID | Version | Local path | Resolution provenance |
| --- | ---: | --- | --- |
| `std-package-building` | `7.1.1` | [PACKAGE_BUILDING_STANDARD.md](standards/packages/PACKAGE_BUILDING_STANDARD.md) | `composer-package @ /`. Standalone reusable Composer library. Persistence and database rules are conditional and do not apply to this package. |
| `std-composer-package` | `10.0.0` | [COMPOSER_PACKAGE_STANDARD.md](standards/packages/COMPOSER_PACKAGE_STANDARD.md) | `composer-package @ /`. Standalone Composer library and root package manifest. |
| `std-ci-workflow` | `10.0.0` | [CI_WORKFLOW_STANDARD.md](standards/packages/CI_WORKFLOW_STANDARD.md) | `composer-package @ /`. Artifact CI verifies the reusable package. |
| `std-library-presentation` | `7.0.1` | [LIBRARY_PRESENTATION_STANDARD.md](standards/packages/LIBRARY_PRESENTATION_STANDARD.md) | `composer-package @ /`. Standalone library presentation and distribution. |
| `std-testing` | `5.0.0` | [TESTING_STANDARD.md](standards/testing/TESTING_STANDARD.md) | `composer-package @ /`. Package-owned verification. |
| `std-php-source-documentation` | `1.0.0` | [PHP_SOURCE_DOCUMENTATION_STANDARD.md](standards/php/PHP_SOURCE_DOCUMENTATION_STANDARD.md) | `composer-package @ /`. Repository-owned PHP source; see the resolution summary. |
| `std-php-runtime-security` | `1.0.0` | [PHP_RUNTIME_SECURITY_STANDARD.md](standards/php/PHP_RUNTIME_SECURITY_STANDARD.md) | `composer-package @ /`. Canonical PHP security patch floors and security-policy freshness for the package's CI and release qualification. |
| `std-php-coding-style` | `1.0.3` | [PHP_CODING_STYLE_STANDARD.md](standards/php/PHP_CODING_STYLE_STANDARD.md) | `composer-package @ /`. Repository-owned handwritten PHP; see the resolution summary. |
| `std-documentation-lifecycle` | `3.1.1` | [DOCUMENTATION_LIFECYCLE_STANDARD_AR.md](standards/governance/DOCUMENTATION_LIFECYCLE_STANDARD_AR.md) | both activations. Durable repository documentation and decision records. |
| `std-decision-governance` | `1.0.0` | [DECISION_GOVERNANCE_STANDARD_AR.md](standards/governance/DECISION_GOVERNANCE_STANDARD_AR.md) | `repository-governance @ /`. Repository decision governance. |
| `std-ai-collaboration-workflow` | `13.0.0` | [AI_COLLABORATION_WORKFLOW_AR.md](standards/ai/AI_COLLABORATION_WORKFLOW_AR.md) | `repository-governance @ /`. Repository engineering collaboration. |
| `std-github-phase-stack-workflow` | `5.0.0` | [GITHUB_PHASE_STACK_WORKFLOW_AR.md](standards/GITHUB_PHASE_STACK_WORKFLOW_AR.md) | `repository-governance @ /`. Repository GitHub phase and integration governance. |

## Resolution Summary

Stage 1 resolved eleven direct candidates for `composer-package @ /` and five for `repository-governance @ /`. Neither Profile extends another. Documentation Lifecycle and Public Contract Evolution are shared, yielding fourteen distinct candidates. All candidate references and their metadata resolve at the exact Adoption Commit.

The root is the standalone `maatify/php-per-cs-kit` package, a development-only verification kit for PHP-FIG PER Coding Style 3.1. At this snapshot it contains the Composer manifest, release-facing documentation, CI, verification scripts, and this adoption. It contains no repository-owned PHP.

Stage 2 applies each candidate's own canonical applicability to that scope:

- `std-public-contract-evolution` is not applicable. Its applicability section states that it does not apply while a scope has no Published Public/Consumer Contract, and the package is unpublished and unavailable. It becomes applicable on first publication, which requires an applicability re-evaluation and an update of this manifest before that publication is qualified.
- `std-external-provider-verification` is not applicable. The package owns no provider-specific contract.
- `std-php-runtime-security` is applicable. Its applicability section covers a scope that owns automated CI or release qualification for a standalone reusable Composer package. The package owns both, so the canonical security patch floors, the absent-minor and prerelease rules, and the security-policy freshness obligation before release qualification apply to it. Its Deployable Project Host runtime contract does not apply because the package is not a Host.
- `std-php-coding-style` and `std-php-source-documentation` remain applicable. Their canonical exclusions are `vendor/`, third-party source, and generated code, and none covers the absence of PHP at a point in time. `std-package-building` is applicable and links to both, so local reference closure requires them. Their obligations attach to repository-owned PHP as it is introduced. No waiver applies, and PHP style compliance is not claimed from this adoption.

The applicable set contains twelve Standards. All relative file references from those Standards close within the final Pinned Sets. No additional Standards, Operational Assets, or mixed pins are used.

The pinned Adoption Standard, Profiles, and the twelve Standards are the exact blobs at the Adoption Commit. This is a Standards Upgrade of the earlier adoption at `18dec6dd08b9dfb46cc51873b70e66a61d6541b5` (`DEC-002`). The first completed VALID Adoption of this snapshot, which happens when its pull request is merged with the Owner's authorization, establishes the Frozen Version Baseline for the versions that were not already frozen by the earlier adoption: `std-composer-package` `10.0.0`, `std-ci-workflow` `10.0.0`, `std-package-building` `7.1.1`, `std-php-runtime-security` `1.0.0`, and the `composer-package` Profile `6.0.0`. This record does not perform that freeze.

The decision that records this upgrade is `DEC-004` in `docs/decisions/`, which supersedes `DEC-002`.
