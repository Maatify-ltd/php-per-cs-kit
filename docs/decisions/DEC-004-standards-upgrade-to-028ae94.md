# DEC-004 — Standards Upgrade to central `028ae94`

- **Decision ID:** `DEC-004`
- **Title:** Standards Upgrade to central `028ae94`
- **Status:** `SUPERSEDED`
- **Date:** `2026-12-01`
- **Decision Authority:** The Project Owner [directed this upgrade](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1#issuecomment-7300887946) on 2026-12-01 after the central repository finalized the PHP compatibility and runtime-security separation (central `DEC-064`). The central finalization does not itself authorize a change to this repository. This record becomes `ACTIVE` only when its pull request is merged with the Owner's explicit authorization.
- **Scope / Concern:** The local Selective Pinned Adoption for the standalone `maatify/php-per-cs-kit` package at `/`: move the pin from `18dec6dd08b9dfb46cc51873b70e66a61d6541b5` to `028ae948ee1750d7ecb212991dd70049cd42d079` and conform the repository to the changed contracts.
- **Supersedes:** `DEC-002` (its pin inventory only; see Decision)
- **Superseded By:** [`DEC-007`](./DEC-007-standards-upgrade-to-14505ab.md)
- **Canonical Contract / Current Owner:** [STANDARDS_MANIFEST.md](../php-engineering-standards/STANDARDS_MANIFEST.md) owns the pin inventory. The pinned [Standards Adoption Standard](../php-engineering-standards/standards/STANDARDS_ADOPTION_STANDARD_AR.md) owns the upgrade mechanism.

## Context

Central `DEC-064` separated three contracts: technical PHP compatibility (`require.php`, `config.platform.php`), CI and release qualification, and Host runtime security. It issued new versions of artifacts that this package had adopted and created `std-php-runtime-security`. The package adopted the standards at a pinned snapshot, and normal development uses that pin. The pinned `std-php-runtime-security` requires reconciliation against an exact current Owner-approved snapshot only at release and publication boundaries, so this record creates no rolling-upgrade obligation. The Owner chose to upgrade now, and the kit's own CI, `composer.json`, and scripts encoded the earlier model, in which `require.php` had to reject patches below the security floors.

## Decision

- Upgrade the pin to `028ae948ee1750d7ecb212991dd70049cd42d079`: `composer-package` Profile `6.0.0`, `std-composer-package` `10.0.0`, `std-ci-workflow` `10.0.0`, `std-package-building` `7.1.1`, and add `std-php-runtime-security` `1.0.0`. Every other pinned file is byte-identical to the earlier pin. The Control Set files other than the `composer-package` Profile are unchanged.
- `std-php-runtime-security` is applicable because the package owns automated CI and release qualification of a standalone reusable package. Its Host runtime contract does not apply.
- `require.php` becomes `^8.4` and `config.platform.php` becomes `8.4.0`: technical compatibility with PHP 8.4 as the default minimum for a new library and forward eligibility inside PHP 8, and the lowest concrete version the constraint admits. The previous floor-coupled constraint is retired. The package makes no support claim by this constraint.
- The constraint-boundary check proves the technical boundary (below `8.4.0` and from `9.0.0` rejected, the range between accepted) and that `config.platform.php` is the lowest admitted version.
- The security floors are no longer restated in the repository. `scripts/check-php-floor.sh` reads them from the pinned `std-php-runtime-security`, fails closed before any package check on an interpreter below its minor's floor, a non-stable interpreter, or a floorless minor without a recorded official evidence entry for the exact interpreter, and records the interpreter and the security-policy snapshot.
- Highest-dependency CI lanes resolve against the effective actual PHP platform by unsetting `platform.php` in the ephemeral workspace. The lowest lane resolves against the declared technical minimum platform.
- **Security-policy freshness is a release gate.** Before any release qualification, Owner release authorization, or publication, the pinned `std-php-runtime-security` must be reconciled against the exact current Owner-approved canonical snapshot, with a reviewed upgrade when behind. Qualification records bind the exact candidate, the actual interpreter, and that snapshot. This is a release requirement and is not performed here.
- `DEC-002` and the completed adoption it records, merged at `01d18971d5c6342b20344848fee182ebbf18864a`, remain valid historical evidence of the earlier pinned snapshot `18dec6dd08b9dfb46cc51873b70e66a61d6541b5`. Supersession replaces only the current pin inventory and does not make the earlier snapshot invalid.
- This record does not perform a freeze and does not claim one before an authorized merge.

## Freeze reconciliation (Adoption Standard §5.1)

When this upgrade is a completed VALID Adoption, merged with the Owner's explicit authorization, the freeze status of each newly pinned identity is verified from the authoritative records at that time and then reconciled. The identities are: `composer-package` Profile `6.0.0` (blob `a27f022377be1af43bd531bd69fca588546744b7`, replacing the earlier `5.0.0` blob `9c7930b8cc7cf60af348db93920ecea207a6644a`), `std-composer-package` `10.0.0`, `std-ci-workflow` `10.0.0`, `std-package-building` `7.1.1`, and `std-php-runtime-security` `1.0.0`. No separate release, central version bump, or additional approval cycle is created by this reconciliation. The earlier adoption's central freeze reconciliation was reported as not yet performed in the Phase 1 handoff; it stays an open evidence item and is not claimed here.

## Consequences

The repository follows the current contracts for PHP compatibility and security qualification. A later central change to a floor reaches this package through a reviewed Standards Upgrade, never through workflow configuration.
