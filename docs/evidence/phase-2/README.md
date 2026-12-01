# Phase 2 evidence: dependency compatibility and distribution to consumers

Evidence for [`DEC-005`](../../decisions/DEC-005-distribution-model-base-tool-pin-and-php-host-matrix.md). It contains no production code. The scripts in this directory are study harnesses, not part of the package, and nothing here is a security qualification. Toolchain identities are in [toolchain.md](toolchain.md).

The study has two parts that must not be confused:

- **Screen (R0, historical, retained).** Composer resolution only, with a stock image, on 21 read-only manifest copies. It shows where adding the kit can and cannot resolve.
- **Real installs (R1, new).** Clean installs and real tool execution on exact qualified interpreters (8.4.28, 8.5.13, 8.6.0) with no ignore-platform switch, on a small representative set, plus the PHP 8.6 path, the tool-pin comparison, and corrections to the screen.

## 1. Screen: resolution only

**Method.** Read-only copies of the `composer.json` of 21 existing Maatify library manifests (`C01` to `C21`, [consumer-manifests.tsv](consumer-manifests.tsv)): 12 declare a minimum of PHP 8.2 (9 with `config.platform.php` 8.2.0 and 3 without) and 9 declare 8.4 or later; 11 already require `friendsofphp/php-cs-fixer` (constraints `^3.75` to `^3.95`). Baseline is the manifest unchanged, model A adds the kit to `require-dev`, and the specimen kit requires `php ^8.4` and exactly `friendsofphp/php-cs-fixer 3.95.32`. Lowest uses `--prefer-lowest`. In the screen only `ext-*` requirements were ignored and the lock, autoload and scripts were not used. Raw rows: [baseline and A](results-model-baseline-and-A.tsv) (unchanged), [annotated with lane basis, failure reason and input hash](results-resolution-annotated.tsv), [model B](results-model-B.tsv).

**Correction of the lowest lane (review finding F4-01).** For `C02`, `C04` and `C10` (`^8.2`, no `config.platform.php`) the original lowest lane kept no override, so it resolved on the container interpreter (8.4, 8.5 or 8.6) and not at the declared minimum. Their 9 apparent successes with the kit are host-specific solver observations and are marked as such in the annotated file. The lane was rerun with the platform set to the lowest version that `require.php` admits (8.2.0): [results-corrected-minimum-lane.tsv](results-corrected-minimum-lane.tsv). **All 12 consumers whose declared minimum is PHP 8.2 fail with the kit as a direct dependency at their declared minimum on every host (36 of 36 cases)**, always because `maatify/php-per-cs-kit 1.0.0 requires php ^8.4`; the baselines resolve.

| Lane | Baseline resolves | With the kit resolves (corrected) | Failures caused by adding the kit |
|---|---:|---:|---|
| highest (qualified host PHP emulated) | 59 of 63 | 59 of 63 | none. The 4 failures also fail in the baseline: their own constraint excludes PHP 8.6 |
| lowest, at the declared minimum | 63 of 63 | 27 of 63 | 36 = the 12 consumers with a minimum of PHP 8.2, on 3 hosts |

Everywhere it resolved, the tool resolved to `3.95.32`. No conflict with an existing `php-cs-fixer`, Symfony or other constraint occurred.

## 2. Real installs on qualified interpreters (R1)

**Method.** Image [`kit-study`](study-image/Dockerfile) on exact PHP 8.4.28, 8.5.13 and 8.6.0, no `--ignore-platform-*` switch. The consumer directory is mounted read-only and hashed before and after (identical in every case). For each representative: the baseline install (from its own lock when it has one), **route A** by the documented transition `composer require --dev` (with the declared platform kept, and with the platform unset as the CI highest lane does), **route B** as an isolated tool root (highest and lowest, with its own audit), `composer audit --locked`, a lock comparison that separates the tool's dependency closure from unrelated changes ([lock-diff.php](lock-diff.php)), and real execution of the installed tool over the consumer's source, once with the kit rules and once with the consumer's own existing `.php-cs-fixer` config. Raw: [results-real-install.tsv](results-real-install.tsv), [raw/](raw/).

| ID | Profile | Baseline | A, declared platform | A, highest (platform unset) | B isolated root |
|---|---|---|---|---|---|
| C07 | min 8.2 with platform, own fixer `^3.94`, no lock | resolves | **exit 2: unsupported-route control** (`php ^8.4` against declared 8.2.0) | installs; lock: 1 added (the kit), 0 changed, 0 unrelated | installs (highest and lowest), audit 0, tool runs |
| C08 | min 8.2 with platform, existing lock, overlapping `symfony/polyfill-mbstring`, own fixer | installs from lock | **exit 2** (same) | installs; 1 added, 0 changed, 0 unrelated. `composer audit` exits 1 because of **7 advisories on `twig/twig` already in the consumer's own lock** (not kit-induced) | installs, audit 0, tool runs |
| C04 | min 8.2, no platform, no lock, no fixer | resolves | installs on the host PHP (not a declared-minimum proof, see section 1); 36 added, all in the tool's closure, 0 unrelated | same | installs, tool runs |
| C12 | min 8.4, own fixer `^3.75`, lock | installs | installs on 8.4.28 and 8.5.13; 1 added, 0 changed | same | installs on both |
| C14 | min 8.4, own fixer `^3.95`, lock, own config | installs | installs on 8.5.13; 1 added, 0 changed | same | installs |
| C18 | min 8.4, no fixer, existing lock | **exit 4: the consumer's own lock is stale for its own manifest** (existing baseline defect) | exit 2, not attributable to the kit | exit 2, same | installs on 8.4.28 and 8.5.13, tool runs |

- **Positive:** C12 and C14 installed through either route with the kit as the only addition (0 changed and 0 unrelated packages; `composer audit` 0); C07, C08, C04 and C18 installed through B.
- **Tool execution.** The installed tool ran over the read-only consumer source in all these cases. With the kit rules it reports violations of the new rules (exit 8) or none (exit 0); that is information about the specimen rules and not a conformance claim. With the consumer's own existing config it ran unchanged (exit 0, or 8 for C08, where its own config flags 3 files with the newer tool), so an existing lint command can continue next to the kit while the consumer migrates.
- **Isolation of causes.** C08's advisory and C18's stale lock are failures of the baseline and are reported as such; no consumer file was changed to hide them.
- **Lowest-lane effect on the consumer's own tool.** In the 12 lowest-lane rows (4 consumers on 3 hosts) with an existing `php-cs-fixer` constraint (C12, C14, C15, C19), the tool selected moves from `v3.75.0`/`v3.94.0`/`v3.95.0` to `v3.95.32` ([results-fixer-constraint-comparison.tsv](results-fixer-constraint-comparison.tsv)). That is a necessary effect of the kit's own tool floor, not an unrelated update, but it means the consumer's lowest lane no longer exercises an older tool.

## 3. Tool pin: exact versus compatible range

The same 11 consumers with an existing fixer constraint, on 8.5, both lanes, with the kit requiring exactly `3.95.32` and with `^3.95.32` ([comparison](results-fixer-constraint-comparison.tsv)): the selected tool and the package counts are **identical today**, because `3.95.32` is the latest release. The only difference is the future: a range lets a consumer take later 3.x releases and keeps the kit's own CI meaningful (its lowest lane tests exactly `3.95.32`, its highest lane the latest), while an exact pin does not. This study found no patch-specific dependence that would require an exact published constraint.

## 4. PHP 8.6

Consumer `C05` (its constraint admits 8.6, so it is a real 8.6 consumer), [results-php86-path.tsv](results-php86-path.tsv):

| Step | Result |
|---|---|
| Consumer runtime on 8.6.0: its own lock | exit 4, stale lock (baseline defect); after a fresh resolution the install succeeds on 8.6.0 |
| Every consumer source file under `php -l` on 8.6.0 | exit 0 |
| Tool root install on 8.6.0 | exit 0 (Composer is satisfied) |
| Tool executed by 8.6.0 | **exit 1: "supports PHP syntax only up to PHP 8.5"** |
| Tool installed and executed by a separate **8.5.13** interpreter over the same read-only 8.6 consumer source | **exit 0**, 132 files checked |
| A kit-only constraint `>=8.4 <8.6` on 8.6.0 | **exit 2**: Composer refuses the kit at install time |

Three PHP roles are separate here: the consumer runtime (8.6.0), the tool execution PHP (8.5.13), and the source syntax level (up to PHP 8.5, the newest the tool supports). The path is feasible with route B only: route A puts the tool in the consumer's own graph, on its runtime.

## Limitations

- The representative set is 6 consumers on up to 3 hosts, chosen to cover each profile, not every one of the 315 screen rows. The screen is a solver screen and nothing more.
- The qualified interpreters are Docker images (see [toolchain.md](toolchain.md)). The earlier screen used older stock images and emulated the qualified patch for resolution.
- The real runs used `docker run` as root with Composer plugins disabled. They did not exercise the kit's own future CI, and the tool run used the specimen rules, not a kit configuration.
- No source using PHP 8.6-only syntax was tested, because the pinned tool cannot parse it. Such source would not be checkable by any path today.
- The remaining Phase 5 work is the external Consumer Harness against the implemented kit.
