# Phase 2 evidence: dependency compatibility and distribution to consumers

Evidence for [`DEC-005`](../../decisions/DEC-005-distribution-model-base-tool-pin-and-php-host-matrix.md). It contains no production code. The scripts in this directory are study harnesses, not part of the package, and nothing here is a security qualification. Toolchain identities are in [toolchain.md](toolchain.md).

The study has two parts that must not be confused:

- **Screen (R0, historical, retained).** Composer resolution only, with a stock image, on 21 read-only manifest copies. It shows where adding the kit can and cannot resolve.
- **Real installs (R1 and R2).** Clean installs and real tool execution on exact qualified interpreters (8.4.28, 8.5.13, 8.6.0) with no ignore-platform switch, on a small representative set, with the dependency-policy and platform gates, plus the PHP 8.6 observations, the tool-pin comparison, and corrections to the screen.

## 1. Screen: resolution only

**Method.** Read-only copies of the `composer.json` of 21 existing Maatify library manifests (`C01` to `C21`, [consumer-manifests.tsv](consumer-manifests.tsv)): 12 declare a minimum of PHP 8.2 (9 with `config.platform.php` 8.2.0 and 3 without) and 9 declare 8.4 or later; 11 already require `friendsofphp/php-cs-fixer` (constraints `^3.75` to `^3.95`). Baseline is the manifest unchanged, model A adds the kit to `require-dev`, and the specimen kit requires `php ^8.4` and exactly `friendsofphp/php-cs-fixer 3.95.32`. Lowest uses `--prefer-lowest`. In the screen only `ext-*` requirements were ignored and the lock, autoload and scripts were not used. Raw rows: [baseline and A](results-model-baseline-and-A.tsv) (unchanged), [annotated with lane basis, failure reason and input hash](results-resolution-annotated.tsv), [model B](results-model-B.tsv).

**Correction of the lowest lane (review finding F4-01).** For `C02`, `C04` and `C10` (`^8.2`, no `config.platform.php`) the original lowest lane kept no override, so it resolved on the container interpreter (8.4, 8.5 or 8.6) and not at the declared minimum. Their 9 apparent successes with the kit are host-specific solver observations and are marked as such in the annotated file. The lane was rerun with the platform set to the lowest version that `require.php` admits (8.2.0): [results-corrected-minimum-lane.tsv](results-corrected-minimum-lane.tsv). **All 12 consumers whose declared minimum is PHP 8.2 fail with the kit as a direct dependency at their declared minimum on every host (36 of 36 cases)**, always because `maatify/php-per-cs-kit 1.0.0 requires php ^8.4`; the baselines resolve.

| Lane | Baseline resolves | With the kit resolves (corrected) | Failures caused by adding the kit |
|---|---:|---:|---|
| highest (qualified host PHP emulated) | 59 of 63 | 59 of 63 | none. The 4 failures also fail in the baseline: their own constraint excludes PHP 8.6 |
| lowest, at the declared minimum | 63 of 63 | 27 of 63 | 36 = the 12 consumers with a minimum of PHP 8.2, on 3 hosts |

Everywhere it resolved, the tool resolved to `3.95.32`. No conflict with an existing `php-cs-fixer`, Symfony or other constraint occurred.

## 2. Real installs on qualified interpreters (R1 and R2)

**Method.** Image [`kit-study`](study-image/Dockerfile) on exact PHP 8.4.28, 8.5.13 and 8.6.0 (identities in [toolchain.md](toolchain.md)), no `--ignore-platform-*` switch. Nine consumer and host combinations from six consumers, chosen to cover each profile. The consumer directory is mounted read-only, and the full SHA-256 of its `composer.json`, its existing `composer.lock` and its whole tree are recorded before and after (identical in every case). Each case runs:

- **Baseline:** the consumer as it is (its own lock when it has one).
- **Route A:** the documented transition `composer require --dev`, once with the consumer's declared platform kept and once with it unset as the CI highest lane does, with the exact name-and-version lock comparison ([lock-diff.sh](lock-diff.sh), jq only) separating the tool's dependency closure from other changes. "Inside the closure" is a label, not a proof that every version change was necessary.
- **Route B:** an isolated tool root that carries the kit's exact fail-closed policy. *highest* resolves on the actual qualified platform. *lowest* resolves against the kit's technical minimum PHP 8.4.0 with `--prefer-lowest` and records the resolved graph hash and fixer version.
- **Gates, in every installed root:** the pinned [dependency-policy gate](../../../scripts/verify-dependency-policy.sh) (exact policy before resolution; after installation the lock, the installed set, and the audit of both), and `composer check-platform-reqs --lock` against the **actual** interpreter, with any platform override removed in a disposable copy.
- **Tool execution** over the consumer's source: the kit rule set with a neutral working directory and an explicit path (the log records that no config file was loaded), and, as a separate migration observation, the consumer's own config selected explicitly, compared with the baseline's own tool run.

Raw results: [results-real-install.tsv](results-real-install.tsv) and [raw/](raw/). Every row records the exit status and the first informative line.

**Fail-closed route B.** The route is [b-route.sh](b-route.sh), with its gate in [study-lib.sh](study-lib.sh): a failed pre-resolution policy gate stops the case before resolution, and a failed post-installation policy gate, locked-and-installed audit, actual-platform check, or a missing lock stops it before any tool run is recorded as a positive result. A later passing step never hides an earlier failure. [b-route-control.sh](b-route-control.sh) runs the real `gate()`, `run()` and `b_route()` and stubs only the external commands (Composer, the pinned policy script, the tool run), with no Docker: 6 controls, each failing step alone included. It fails against a mutant `gate()` that ignores the policy and audit results and accepts a missing lock. The nine recorded positive B cases passed every gate (exit 0) at head `b8539d9`, and only the failure path changed, so that evidence remains valid under `DEC-033`. Baseline and route A cases remain diagnostic and report failures without being treated as qualification.

**Route B (9 of 9 combinations per lane).**

| | highest | lowest |
|---|---:|---:|
| exact policy verified before resolution | 9/9 | 9/9 |
| installed | 9/9 | 9/9 |
| policy gate after installation (lock, installed set, audit) | 9/9 | 9/9 |
| `check-platform-reqs` on the actual interpreter | 9/9 | 9/9 |
| installed tool executed over the consumer source | 8/9 | 8/9 |

The one combination in which the tool did not run is native PHP 8.6.0 (exit 1: the tool refuses). B is not shown to run on every host. One audit step of the first B run on C12 timed out on the network (`curl error 28`, exit 100); it is preserved as [results-real-install-network-transient.tsv](results-real-install-network-transient.tsv) with its log and the combination was rerun cleanly.

**Route A.**

- Where it installs, only the kit is added: for C07, C08, C12 and C14 the lock comparison shows 1 package added and 0 changed, removed or unrelated; for C04, which had no tool, 36 packages were added, all inside the tool's dependency closure.
- C07 and C08 (declared platform 8.2.0): A with the declared platform fails (exit 2), the unsupported-route control. B installs.
- **The kit's exact policy is not established through A for any studied consumer.** None of the 9 baselines declares exactly the required fail-closed policy, so the pinned policy gate fails for the baseline and for A (9 of 9 and 6 of 6). That is a baseline limitation. This study did not change a consumer's policy, so A qualifies installation and execution but not the policy contract. A final qualified proof of direct consumption (exact policy, graph, config and tool host) is an explicit prerequisite of Phase 5; route A is optional and is not a currently qualified route.
- **`composer install` is not a platform check.** C14 on 8.6.0 installs under its declared platform override of 8.4.27, yet `check-platform-reqs` against the actual 8.6.0 fails, for the baseline too, because its own published constraint excludes 8.6.
- C08's `composer audit` reports 7 advisories on `twig/twig`, already locked in the consumer's own lock: an existing locked-dependency issue, retained as a failing audit and not corrected here.

**C18 (existing lock, requires `php-cs-fixer/shim`).** The existing lock does not install for its own manifest (baseline exit 4: stale lock), and the direct transition fails (exit 2) with "friendsofphp/php-cs-fixer 3.95.32 … not loaded, likely because it conflicts with another require". The cause was isolated ([shim-conflict-repro.sh](shim-conflict-repro.sh), [results-shim-conflict.tsv](results-shim-conflict.tsv)): `php-cs-fixer/shim` replaces `friendsofphp/php-cs-fixer`, so a locked shim older than the kit's tool floor (here `3.95.27` against `3.95.32`) blocks a minimal `composer require --dev`. With a fresh resolution (shim `3.95.32`) the kit installs with 1 package added, so the failure is not caused by the stale lock alone. The transition would need the consumer's own tool package updated (a deliberate, tool-related step); the study did not force it (no `-W`). Direct route is therefore **not proven** for C18; B installed and ran for C18 on 8.4.28 and 8.5.13.

**Tool behavior and migration.** The consumer's existing `.php-cs-fixer` config, selected explicitly, gave the same exit status and the same count of files as the baseline's own tool in all 6 comparisons (C07, C08, C12 on two hosts, C14 on two hosts: for example 0 of 65, 3 of 73, 0 of 120 and 0 of 178 files), through A and through B. That is a same-result observation for these files, not a general guarantee. On 8.6.0 the baseline's own tool already refuses to run (C14). With the kit rule set the tool reports violations of the specimen rules (exit 8) or none (exit 0); that is not a conformance claim.

**Lowest-lane effect on the consumer's own tool.** In the 12 lowest-lane rows (4 consumers on 3 hosts) with an existing `php-cs-fixer` constraint, the tool selected moves from `v3.75.0`, `v3.94.0` or `v3.95.0` to `v3.95.32` ([results-fixer-constraint-comparison.tsv](results-fixer-constraint-comparison.tsv)). That is a necessary effect of the kit's own tool floor, not an unrelated update, but it means the consumer's lowest lane no longer exercises an older tool.

## 3. Tool pin: exact versus compatible range

The same 11 consumers with an existing fixer constraint, on 8.5, both lanes, with the kit requiring exactly `3.95.32` and with `^3.95.32` ([comparison](results-fixer-constraint-comparison.tsv)): the selected tool and the package counts are **identical today**, because `3.95.32` is the latest release. The only difference is the future: a range lets a consumer take later 3.x releases and keeps the kit's own CI meaningful (its lowest lane tests exactly `3.95.32`, its highest lane the latest), while an exact pin does not. This study found no patch-specific dependence that would require an exact published constraint.

## 4. PHP 8.6

Consumer `C05` (its constraint admits 8.6), [results-php86-path.tsv](results-php86-path.tsv), logs in [raw/](raw/):

| Step | Result |
|---|---|
| Consumer on 8.6.0: install from its own lock | exit 4, stale lock (baseline defect); a fresh resolution then installs |
| Every consumer source file under `php -l` on 8.6.0 | exit 0 |
| Tool root install on 8.6.0 | exit 0 (Composer is satisfied) |
| Tool executed by 8.6.0 | **exit 1: "supports PHP syntax only up to PHP 8.5"** |
| The same tool **version**, installed separately under 8.5.13, over the same read-only source | exit 0, 132 files checked |
| A kit-only constraint `>=8.4 <8.6` on 8.6.0 | **exit 2**: Composer refuses the kit at install time |

This establishes two separately installed copies of the same tool version: one refuses on 8.6, the other checks the source of a consumer that admits 8.6. It does **not** establish native execution of the tool or the kit on 8.6, support for 8.6-only syntax, or a test run of the consumer's application on 8.6 (only its installation and `php -l` were run). Three PHP roles are separate: consumer runtime, tool execution PHP and source syntax level. Consumers with an 8.6 lane already face the same limit with their own copy of the tool (C14's baseline tool refuses on 8.6.0). The separate-host route is a consumer integration route and is not an exemption from CI Workflow Standard §7.

## Limitations

- The representative set is 6 consumers on up to 3 hosts, chosen to cover each profile, not every one of the 315 screen rows. The screen is a solver screen and nothing more.
- The qualified interpreters are Docker images (see [toolchain.md](toolchain.md)). The earlier screen used older stock images and emulated the qualified patch for resolution.
- The real runs used `docker run` as root with Composer plugins disabled. They did not exercise the kit's own future CI, and the tool run used the specimen rule set, not a kit configuration or command. The study fixtures `plain.php` and `pipe.php` in `host-behavior.sh` are study specimens, verified by the pinned tool itself under `@PER-CS3x0` on a supporting host (exit 0) and by `php -l`; the study keeps no maintained PHP otherwise.
- The nine real-install combinations are 6 consumers, so they support bounded statements per profile and not universal ones.
- No source using PHP 8.6-only syntax was tested, because the pinned tool cannot parse it. Such source would not be checkable by any path today.
- The remaining Phase 5 work is the external Consumer Harness against the implemented kit.
