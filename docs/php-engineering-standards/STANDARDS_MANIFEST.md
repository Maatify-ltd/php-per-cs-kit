# Maatify Engineering Standards Adoption Manifest

## Adoption Record

- **Overall Resolution Status:** `VALID`
- **Adoption Model:** Selective pinned adoption
- **Upstream Repository:** `https://github.com/Maatify-ltd/php-engineering-standards.git`
- **Adoption Commit:** `14505abd4e3790a02c0e0830aa3bd273ebbc0e70`
- **Adoption Date:** `2026-12-02`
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
| `std-ci-workflow` | `10.1.0` | [CI_WORKFLOW_STANDARD.md](standards/packages/CI_WORKFLOW_STANDARD.md) | `composer-package @ /`. Artifact CI verifies the reusable package. |
| `std-library-presentation` | `7.0.1` | [LIBRARY_PRESENTATION_STANDARD.md](standards/packages/LIBRARY_PRESENTATION_STANDARD.md) | `composer-package @ /`. Standalone library presentation and distribution. |
| `std-testing` | `5.1.0` | [TESTING_STANDARD.md](standards/testing/TESTING_STANDARD.md) | `composer-package @ /`. Package-owned verification. |
| `std-php-source-documentation` | `1.0.0` | [PHP_SOURCE_DOCUMENTATION_STANDARD.md](standards/php/PHP_SOURCE_DOCUMENTATION_STANDARD.md) | `composer-package @ /`. Repository-owned PHP source; see the resolution summary. |
| `std-php-runtime-security` | `1.0.0` | [PHP_RUNTIME_SECURITY_STANDARD.md](standards/php/PHP_RUNTIME_SECURITY_STANDARD.md) | `composer-package @ /`. Canonical PHP security patch floors and security-policy freshness for the package's CI and release qualification. |
| `std-php-coding-style` | `1.0.3` | [PHP_CODING_STYLE_STANDARD.md](standards/php/PHP_CODING_STYLE_STANDARD.md) | `composer-package @ /`. Repository-owned handwritten PHP; see the resolution summary. |
| `std-documentation-lifecycle` | `3.1.1` | [DOCUMENTATION_LIFECYCLE_STANDARD_AR.md](standards/governance/DOCUMENTATION_LIFECYCLE_STANDARD_AR.md) | both activations. Durable repository documentation and decision records. |
| `std-decision-governance` | `1.0.0` | [DECISION_GOVERNANCE_STANDARD_AR.md](standards/governance/DECISION_GOVERNANCE_STANDARD_AR.md) | `repository-governance @ /`. Repository decision governance. |
| `std-ai-collaboration-workflow` | `13.0.0` | [AI_COLLABORATION_WORKFLOW_AR.md](standards/ai/AI_COLLABORATION_WORKFLOW_AR.md) | `repository-governance @ /`. Repository engineering collaboration. |
| `std-github-phase-stack-workflow` | `5.0.0` | [GITHUB_PHASE_STACK_WORKFLOW_AR.md](standards/GITHUB_PHASE_STACK_WORKFLOW_AR.md) | `repository-governance @ /`. Repository GitHub phase and integration governance. |

## Resolution Summary

Stage 1 resolved eleven direct candidates for `composer-package @ /` and five for `repository-governance @ /`. Neither Profile extends another. Documentation Lifecycle and Public Contract Evolution are shared, yielding fourteen distinct candidates. All candidate references and their metadata resolve at the exact Adoption Commit.

The root is the standalone `maatify/php-per-cs-kit` package, a development-only verification kit for PHP-FIG PER Coding Style 3.1. At this snapshot it contains the Composer manifest, release-facing documentation, CI, verification scripts, this adoption, and repository-owned PHP: the verification core under `src/`, its tests under `tests/`, and two PHP tooling files under `scripts/`. It has no public command and no release.

Stage 2 applies each candidate's own canonical applicability to that scope:

- `std-public-contract-evolution` is not applicable. Its applicability section states that it does not apply while a scope has no Published Public/Consumer Contract, and the package is unpublished and unavailable. It becomes applicable on first publication, which requires an applicability re-evaluation and an update of this manifest before that publication is qualified.
- `std-external-provider-verification` is not applicable. The package owns no provider-specific contract.
- `std-php-runtime-security` is applicable. Its applicability section covers a scope that owns automated CI or release qualification for a standalone reusable Composer package. The package owns both, so the canonical security patch floors, the absent-minor and prerelease rules, and the security-policy freshness obligation before release qualification apply to it. Its Deployable Project Host runtime contract does not apply because the package is not a Host.
- `std-php-coding-style` and `std-php-source-documentation` remain applicable. Their canonical exclusions are `vendor/`, third-party source, and generated code, and none covers the absence of PHP at a point in time. `std-package-building` is applicable and links to both, so local reference closure requires them. Their obligations now attach to the repository-owned PHP listed above. No waiver applies. PHP style compliance is not claimed from this adoption: the composed verification surface that PHP Coding Style Standard §5 requires does not exist yet, and the open obligations are tracked in `docs/implementation/PHASE4_OBLIGATION_LEDGER.md`. `std-testing` and `std-ci-workflow` apply as before and now have maintained tests and a full CI to govern.

The applicable set contains twelve Standards. All relative file references from those Standards close within the final Pinned Sets. No additional Standards, Operational Assets, or mixed pins are used.

The pinned Adoption Standard, Profiles, and the twelve Standards are the exact blobs at the Adoption Commit. This is a Standards Upgrade of the adoption at `028ae948ee1750d7ecb212991dd70049cd42d079` (`DEC-004`, itself an upgrade of `18dec6dd08b9dfb46cc51873b70e66a61d6541b5`, `DEC-002`). Exactly two of the fifteen pinned files changed against the earlier pin, and the other thirteen are byte and mode identical: `std-ci-workflow` `10.0.0` to `10.1.0` (blob `10b3cecb01346db9de9a584bd4bf0e0e1b7feb37`) and `std-testing` `5.0.0` to `5.1.0` (blob `55f69fa37508d23556b61a046eb6decac6609cd4`), both the outcome-based release verification simplification of central `DEC-065`. No Profile, Control Set file, applicability result or reference closure changed. The unresolved relative links that remain in the pinned copy are the template placeholders of the Library Presentation Standard and the references to the two standards that Stage 2 excludes as not applicable, exactly as before.

The first completed VALID Adoption of this snapshot, which happens when its pull request is merged with the Owner's authorization, is the point at which the freeze status of `std-ci-workflow` `10.1.0` and `std-testing` `5.1.0` is verified from the authoritative central records and reconciled. This record does not perform that freeze and claims no Completed VALID Upgrade before that merge and its verification.

The decision that records this upgrade is `DEC-007` in `docs/decisions/`, which supersedes `DEC-004` and `DEC-003`.
