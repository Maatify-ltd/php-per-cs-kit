# P5-02 record: native PHP 8.6 and the base tool (execution limitation, not a PASS)

Bounded record of the existing unit P5-02, per the Owner direction and the Lead's execution clarification on the roadmap issue: the existing native-8.6 exclusion is reused, **no new native 8.6 experiment, workaround, unsupported-mode flag, gate or narrower constraint was added**, and nothing in this record claims native PHP 8.6 support.

## What is retained

- The public constraint stays `require.php: "^8.4"` and the base tool constraint stays `^3.95.32`: no numeric PHP patch, no narrower host range (Composer Package Standard §15.1 separates forward eligibility from verified support).
- The PHP 8.6 compatibility lane of CI is retained (`Compat PHP 8.6 (highest)`: unit tests, dependency and platform checks, static analysis and the applicable checks of the foundation).
- The composed checks that execute the base tool (the own-source verification and the suite qualification) run on the qualified PHP 8.4 and 8.5 hosts only; PHP 8.6 is excluded from them in `.github/workflows/ci.yml` (matrix `php: ["8.4", "8.5"]`), as before.

## What is known, with its source

| Fact | Source | Kind |
|---|---|---|
| The pinned base tool, installed and executed natively on PHP 8.6.0 by the Route B tool root, refuses with exit 1: "PHP CS Fixer currently supports PHP syntax only up to PHP 8.5". | [Phase 2 results](../phase-2/results-real-install.tsv) (`B-highest-tool-kit-rules`, `B-lowest-tool-kit-rules`) and [README §4](../phase-2/README.md) | executed earlier (Phase 2), not re-run here |
| Upstream release v3.95.33 (the latest stable observed by the Lead) still documents PHP 7.4 to 8.5. | upstream README, as observed by the Lead | upstream observation, not a test executed in this repository |

## Result of this unit

**Native PHP 8.6 is an execution limitation of a core dependency of this kit, not a PASS.** The composed command is not qualified on native 8.6, and the existing native-8.6 release obligation of DEC-005 and CI Workflow Standard §7 stays **OPEN** (the minimum and the latest supported minor cannot be exempted; the base tool is a core dependency of this kit, not an optional development formatter). This record infers no change to a central standard and no release authorization; the release boundary is resolved separately. It does not hold the consumer proof of P5-03, which runs on the qualified 8.4 and 8.5 hosts.
