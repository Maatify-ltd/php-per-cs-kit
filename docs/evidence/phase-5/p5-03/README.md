# P5-03 evidence: the external Consumer Harness

Unit P5-03 of Phase 5 (Owner direction and Lead assignment on the roadmap issue, after P5-01 merged at main `09b33af0f187724d939848a196949afdfec4cc49`, tree `1309d2b2f3b070c92bb2ca84af53487fd020d727`). It changes no behavior of the command, no check, no decision and no expected outcome of any earlier unit. It shows the **real consumption path**: the installed `per-cs-kit check` consuming a real consumer project, not another test-tool project.

## 1. What is run (`scripts/qualify-consumer-harness.sh`)

```bash
bash scripts/qualify-consumer-harness.sh <lowest|highest> [--php <php>] [--evidence <file>] <consumer directory>...
```

For each consumer (a read-only copy of an existing Maatify library, with its own `composer.json`, `composer.lock` and sources; `vendor`, `.git` and `tools` are not copied), following DEC-005 **Route B**:

1. an isolated tool root `tools/per-cs-kit` is placed next to the consumer's manifest (the kit's example manifest with only its repository entry replaced by a copy of the checkout and the unbound constraint bound to it), under the normal dependency policy: the exact fail-closed policy is verified before resolution, a fresh lock is resolved at the lowest (`--prefer-lowest`, exactly `friendsofphp/php-cs-fixer` 3.95.32) or the highest resolution (3.95.33 today), `composer check-platform-reqs` passes on the actual interpreter (no `--ignore-platform-*` anywhere), and the lock, the installed set and the audit are checked (`scripts/verify-dependency-policy.sh`). The interpreter first passes `scripts/check-php-floor.sh`;
2. the consumer's manifest, lock and sources (names and bytes) are compared with the baseline taken before the installation: the consumer's own dependencies are never resolved and nothing of it changes;
3. the installed `vendor/bin/per-cs-kit check` runs over the consumer's own `src` and the actual result is **recorded as observed** (a coherent report: the RESULT line agrees with the exit status and the finding lines, every PHP file captured and examined, all eight checks executed, empty standard error). This is an observation of the real consumer, not a claim that it conforms;
4. a conforming source placed in the consumer's tree is **ACCEPTED** (exit 0, 1 file captured and examined, 8 of 8 checks, `RESULT ACCEPTED exit=0 diagnostics=0`), and a nonconforming source placed there (a non-empty `case` that falls through without a comment) is **rejected for the expected cause** (exit 8, 8 of 8 checks, `VIOLATION SWITCH_FALLTHROUGH_UNDOCUMENTED` about that file, `RESULT VIOLATION exit=8 diagnostics=1`);
5. after the probe files are removed the consumer copy equals its baseline again, and the original consumer directory is byte-identical to its state before the run (nothing of a real consumer is written).

The evidence path is validated as an output before anything is removed, with the lifecycle of `scripts/evidence-output.php` (the consumers are inputs), and the record is written only by a run in which every step held.

**Route A** (adding the kit to the consumer's own `require-dev`) is **not exercised**: DEC-005 allows it only where its conditions hold, and the Phase 2 study found no studied consumer whose manifest establishes the exact fail-closed policy (and a declared platform below 8.4 refuses it). No dependency was upgraded and no consumer was modified.

## 2. The consumers (Phase 2 representatives)

| Consumer | Phase 2 id | `require.php` | `config.platform.php` | `.php` files in `src` | Profile |
|---|---|---|---|---:|---|
| `php-eligibility` | C12 | `>=8.4.27 <8.5.0 \|\| >=8.5.12 <8.6.0` | 8.4.27 | 57 | admits 8.4 and 8.5, own fixer `^3.75` |
| `php-i18n` | C14 | `>=8.4.27 <8.5.0 \|\| >=8.5.12 <8.6.0` | 8.4.27 | 113 | admits 8.4 and 8.5, own fixer `^3.95` |
| `athar-channel-delivery` | declared-platform 8.2 profile (as C07 and C08; the id mapping of this one is not recorded in Phase 2) | `^8.2` | 8.2.0 | 10 | declared platform below the kit's minimum: Route A refused, Route B installs |

## 3. Results

Local records (not CI): [consumers-php85-lowest.txt](consumers-php85-lowest.txt), [consumers-php85-highest.txt](consumers-php85-highest.txt), [consumers-php84-lowest.txt](consumers-php84-lowest.txt), [consumers-php84-highest.txt](consumers-php84-highest.txt). Hosts: macOS arm64 with Homebrew PHP 8.5.13, and the official `php:8.4.28-cli` image on Linux (the 8.4 canonical floor); Composer 2.10.2.

| Host PHP | Resolution | Fixer | Route B install, policy, audit, platform | Conforming probe | Nonconforming probe | Consumer unchanged |
|---|---|---|---|---|---|---|
| 8.5.13 | lowest | 3.95.32 | 3 of 3 | 3 of 3 ACCEPTED | 3 of 3 rejected for `SWITCH_FALLTHROUGH_UNDOCUMENTED` | 3 of 3, and the originals |
| 8.5.13 | highest | 3.95.33 | 3 of 3 | 3 of 3 ACCEPTED | 3 of 3 rejected for `SWITCH_FALLTHROUGH_UNDOCUMENTED` | 3 of 3, and the originals |
| 8.4.28 | lowest | 3.95.32 | 3 of 3 | 3 of 3 ACCEPTED | 3 of 3 rejected for `SWITCH_FALLTHROUGH_UNDOCUMENTED` | 3 of 3, and the originals |
| 8.4.28 | highest | 3.95.33 | 3 of 3 | 3 of 3 ACCEPTED | 3 of 3 rejected for `SWITCH_FALLTHROUGH_UNDOCUMENTED` | 3 of 3, and the originals |

The consumers' **own source**, as observed through the installed command (identical on both hosts and both resolutions; every file captured and examined, 8 of 8 checks):

| Consumer | Result | Findings |
|---|---|---|
| `php-eligibility` | ACCEPTED, exit 0 | none (57 of 57 files) |
| `php-i18n` | VIOLATION, exit 8 | one: `STRATEGY_B_UNCLASSIFIED_EDIT` (113 of 113 files) |
| `athar-channel-delivery` | VIOLATION, exit 8 | eight: `STRATEGY_B_TOKEN_DIFFERENCE` x5, `STRATEGY_B_BASE_RULE_DIFFERENCE` x3 (10 of 10 files) |

These two violations are real findings in real consumers' own source, reported by the command as designed; they are recorded and **not corrected here** (no consumer is modified, and whether they are true differences from PER-CS or something the base tool would also change is a consumer adoption question, not part of this proof).

## 4. What this does and does not establish

- It establishes that a consumer can install the kit through Route B under the normal dependency policy and audit on the qualified PHP 8.4.28 and 8.5.13 hosts at the lowest and the highest resolution, run the installed command on its own source, and obtain a coherent complete result: ACCEPTED for conforming source and a rejection for the expected cause for nonconforming source, with the consumer's manifest, lock and sources unchanged.
- It does not run the harness in CI (the consumers are local libraries, not part of this repository), does not claim anything on native PHP 8.6 (see [P5-02](../p5-02/README.md): an execution limitation, the native release obligation stays OPEN under DEC-005), does not adopt the kit in any consumer, and is not a release qualification or a full PER-CS claim.
