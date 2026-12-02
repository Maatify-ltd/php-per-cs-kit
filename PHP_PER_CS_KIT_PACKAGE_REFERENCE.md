# php-per-cs-kit Package Reference

Status: development placeholder. The package has no public or runtime API, no release, and no Release Artifact Verification (RAV) or Published Artifact Verification (PAV).

## Planned contract

The kit will expose one composed, non-mutating command that verifies PHP source against PHP-FIG PER Coding Style 3.1 (see the [Roadmap](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1) for the planned scope). Its public command surface, exit codes, and supported PHP range are defined here when they are implemented and not before.

## Release verification

Release verification follows the pinned [CI Workflow Standard §§2.4 to 2.7](docs/php-engineering-standards/standards/packages/CI_WORKFLOW_STANDARD.md) (`10.1.0`), as recorded by [DEC-007](docs/decisions/DEC-007-standards-upgrade-to-14505ab.md): Full Applicable CI and Release Artifact Verification on the exact candidate SHA and target, in which required mechanical facts are established by repository-owned tooling and the Lead reviews contextual meaning and records acceptance for that exact candidate; then Owner Release Authorization, publication and Published Artifact Verification. The package is not release-qualified, and no release verification tooling exists yet.
