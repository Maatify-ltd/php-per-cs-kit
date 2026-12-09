# php-per-cs-kit Package Reference

Status: development. The package exposes one command and no runtime API. It has no release, no tag, and no Release Artifact Verification (RAV) or Published Artifact Verification (PAV).

## Contract

The package exposes the Composer binary `per-cs-kit` (`vendor/bin/per-cs-kit`) with one command, `check`, which verifies PHP source against PHP-FIG PER Coding Style 3.1 without modifying it. The invocation, the exit statuses (0 verified, 8 violation, 3 incomplete or unresolved, 2 error or usage), the report format, the source selection, the host and syntax semantics and the limits are defined in the [command reference](docs/reference/per-cs-kit-check.md). The command is a development tool: it has no supported PHP range yet, native PHP 8.6 is not qualified, and a successful run is not a claim of full PER-CS 3.1 compliance until Phase 5 qualifies it (see the [Roadmap](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1)).

Distribution: an isolated tool root (Route B, [DEC-005](docs/decisions/DEC-005-distribution-model-base-tool-pin-and-php-host-matrix.md)) is the primary route; the example manifest is [docs/examples/route-b-tool-root/composer.json](docs/examples/route-b-tool-root/composer.json). The package requires PHP `^8.4`, `ext-tokenizer` and `friendsofphp/php-cs-fixer` `^3.95.32`, a provisional range whose lower bound is the qualified baseline.

## Release verification

Release verification follows the pinned [CI Workflow Standard §§2.4 to 2.7](docs/php-engineering-standards/standards/packages/CI_WORKFLOW_STANDARD.md) (`10.1.0`), as recorded by [DEC-007](docs/decisions/DEC-007-standards-upgrade-to-14505ab.md): Full Applicable CI and Release Artifact Verification on the exact candidate SHA and target, in which required mechanical facts are established by repository-owned tooling and the Lead reviews contextual meaning and records acceptance for that exact candidate; then Owner Release Authorization, publication and Published Artifact Verification. The package is not release-qualified, and no release verification tooling exists yet.
