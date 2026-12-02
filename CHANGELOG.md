# Changelog

All notable changes to this project are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Phase 4, unit P4-02: the strategy A switch/case checker (`src/CaseFlow/`) that owns the PER-CS 3.1 section 5.2 obligation displaced by disabling `no_break_comment`: real switch and label ownership, structural termination, the closed fall-through wording grammar, exact-occurrence review records and the DEC-006 outcomes; mutation controls (`composer test:mutation`); its evidence under `docs/evidence/phase-4/p4-02/`. It completes one of the eight required checks, adds no command, and claims no full verification.
- Standards Upgrade to central `14505abd4e3790a02c0e0830aa3bd273ebbc0e70` (`std-ci-workflow` `10.1.0`, `std-testing` `5.1.0`, central `DEC-065`): the manifest, the decision `DEC-007` that supersedes `DEC-003` and `DEC-004`, the decision index and the Package Reference follow the outcome-based release verification contract. It takes effect only on an authorized merge and claims no release qualification.
- Phase 4, unit P4-01: the internal verification core (`src/`): deterministic source inventory with explicit refusals, PhpToken parsing with explicit parse-failure behavior, exact non-whitespace token comparison, and the result model with documented exit statuses and an incompleteness rule; dependency-free unit tests and PHPStan level max run in the lowest and highest dependency lanes on the PHP 8.4, 8.5 and 8.6 compatibility jobs; a raw base-tool check of the repository's own PHP in an isolated tool root with a token-based construct report (CI on PHP 8.4 and 8.5, not full conformance); and the Phase 4 obligation ledger. No command and no public API yet.
- Repository foundation: the Composer manifest with the PHP constraint and dependency policy, the license, the README, this changelog, the security policy, and the repository agent instructions.
- Continuous integration for the foundation: workflow lint, a deterministic check of the technical PHP constraint boundary, a PHP security qualification gate that reads the floors from the pinned standard, a dependency-policy audit, and whitespace verification.
- Selective adoption of the Maatify engineering standards at a pinned upstream commit, recorded in `docs/php-engineering-standards/STANDARDS_MANIFEST.md`, with decision records `DEC-001` to `DEC-004`, the Package Reference placeholder, the contribution guide, and `llms.txt`.
- Phase 2 study of dependency compatibility and distribution to consumers (resolution screen and real installs on qualified interpreters), with its evidence under `docs/evidence/phase-2/` and the proposed decision record `DEC-005`.
- Phase 3 study of the workaround strategy for the three false positives of the base preset, with its evidence under `docs/evidence/phase-3/` and the decision record `DEC-006` (Owner-approved design: strategy A for `no_break_comment`, B for `class_definition` and `method_argument_space`, and the corrected fall-through contract; it takes effect only on an authorized merge and approves no prototype or production proof).
