# Phase 2 evidence: dependency compatibility and distribution to consumers

Evidence for [`DEC-005`](../../decisions/DEC-005-distribution-model-base-tool-pin-and-php-host-matrix.md). It contains no production code. The scripts in this directory are study harnesses, not part of the package.

## Method

- **Inputs.** Read-only copies of the `composer.json` of 21 existing Maatify library manifests (identified here as `C01` to `C21`; see [consumer-manifests.tsv](consumer-manifests.tsv)). 12 declare a minimum of PHP 8.2 and 9 declare 8.4 or later. 11 of the 21 already require `friendsofphp/php-cs-fixer` themselves, with constraints from `^3.75` to `^3.95`. No `composer.lock`, no consumer directory and no consumer file was modified. Each case ran in a fresh temporary root outside the repositories, with an empty `COMPOSER_HOME`, inside a stock `php:<minor>-cli` container.
- **Kit specimen.** The unpublished kit is simulated by a path repository that requires `php ^8.4` and exactly `friendsofphp/php-cs-fixer 3.95.32` (the latest release at study time, 2026-12-01).
- **Model A (direct).** The manifest plus the specimen in `require-dev`. **Model B (isolated tool environment).** A separate Composer root, `tools/per-cs-kit/`, holding only the specimen. **Baseline.** The manifest unchanged.
- **Lanes.** `highest` emulates the qualified host PHP of the minor under test (8.4.28, 8.5.13, 8.6.0). `lowest` keeps the consumer's own declared platform and uses `--prefer-lowest`, as CI Workflow Standard §6 does.
- **Hosts.** PHP 8.4, 8.5 and 8.6 (252 resolution cases for baseline and A, 63 for B).

Reproduce with [consumer-resolution.sh](consumer-resolution.sh), [isolated-tool-env.sh](isolated-tool-env.sh) and [host-behavior.sh](host-behavior.sh). Raw results: [A and baseline](results-model-baseline-and-A.tsv), [B](results-model-B.tsv), [host behavior](host-behavior.tsv).

## Results

### Resolution (Composer, no install)

| Lane | Baseline resolves | Model A resolves | Failures caused by adding the kit |
|---|---:|---:|---|
| highest | 59 of 63 | 59 of 63 | none. The 4 failures are identical in the baseline: 4 consumers whose own constraint excludes PHP 8.6 |
| lowest | 63 of 63 | 36 of 63 | 27 = the 9 consumers that declare platform `8.2.0`, on all 3 hosts. The reason is always `maatify/php-per-cs-kit 1.0.0 requires php ^8.4 -> your php version (8.2.0; overridden via config.platform …) does not satisfy that requirement` |

- Everywhere it resolved, `friendsofphp/php-cs-fixer` resolved to `3.95.32`, including for consumers whose own constraint is `^3.75`, `^3.94` or `^3.95`. No conflict with an existing `php-cs-fixer`, Symfony or other package constraint occurred in any case.
- **Model B** resolved in 63 of 63 cases on every host, and the consumer manifest was byte-identical before and after (nothing is added to it), so the consumer's own resolution is unchanged by construction.

### Host behavior of the pinned tool (real interpreters)

| Host | Source | Result |
|---|---|---|
| 8.4 | plain | `exit 0` |
| 8.4 | uses PHP 8.5 `\|>` syntax | **`exit 4`**: explicit lint failure, not a silent pass |
| 8.5 | both | `exit 0` |
| 8.6 | both | **`exit 1`**: `php-cs-fixer 3.95.32` refuses: "supports PHP syntax only up to PHP 8.5" |
| 8.6 with `setUnsupportedPhpVersionAllowed(true)` | both | `exit 0` with the warning "Execution may be unstable. You may experience code modified in a wrong way" |

Composer itself resolves the tool on 8.6 (A and B) even though the tool will not run there.

## Limitations

- Resolution only (`composer update --no-install`). Package-by-package drift of overlapping dependencies between baseline and A was not compared, and the migration of a consumer's existing lint setup was not exercised. These belong to the Phase 5 external Consumer Harness.
- Only extension requirements were ignored (`--ignore-platform-req='ext-*'`), because the stock images lack extensions unrelated to the kit. PHP-version requirements were never ignored.
- The stock 8.4 and 8.5 images (8.4.25, 8.5.11) are older than the security floors, so the qualified patch is emulated for resolution. Behavior tests ran on the real interpreters. No security qualification is claimed.
- Package versions are a snapshot of 2026-12-01.
