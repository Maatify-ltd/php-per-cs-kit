# Contributing

## Package identity and boundaries

`maatify/php-per-cs-kit` is a development-only Composer package that will verify PHP code against PHP-FIG PER Coding Style 3.1 (see the [Roadmap](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1), which records the planned scope and the central decision it implements, and [DEC-001](docs/decisions/DEC-001-initial-repository-bootstrap.md)). It is in development: it contains an internal verification core (source inventory, token parsing, exact token comparison, the result model and the strategy A switch/case checker), its tests and static analysis, the composed command `per-cs-kit check` that wires them (Phase 4) and its P5-01 qualification against the shared conformance suite, but no public API and no release, and it makes no blanket PER-CS conformance claim. It never modifies code it checks, and it is not a general Shell or Markdown parser.

## Ways to contribute

Propose a change with a pull request from a branch. Opening an issue first is welcome for anything that needs discussion, but it is not required. Pull requests are reviewed independently before any merge, and nothing is merged, tagged, released or published without the owner's explicit approval. Architecture-level changes (new gates, support matrix, adoption of further standards) need a decision record in `docs/decisions/` first.

All participants are expected to follow the [Code of Conduct](CODE_OF_CONDUCT.md).

## Local verification

Prerequisites for the full gate: a stable PHP 8.4, 8.5 or 8.6 CLI that meets the security patch floor of the pinned PHP Runtime Security Standard (8.6 is qualified through recorded official evidence and is verified at foundation level only), with `mbstring`, `json`, `tokenizer` and `ctype`; Composer 2.10 or later; `jq`; `git`; `bash`; and `actionlint` 1.7.12 ([releases](https://github.com/rhysd/actionlint/releases/tag/v1.7.12), the version CI pins). A missing prerequisite fails the run.

Run every CI gate in CI order on the PHP minor on `PATH`:

```bash
composer verify:local
```

Exit status `0` means every CI gate passed. The script never modifies your checkout: the dependency lane runs in a disposable workspace with its own Composer home, so `composer.json`, `composer.lock` and `vendor/` are only read, and a global Composer platform setting cannot change the resolution. It still refuses to start when `composer.lock` or `vendor/` already exists. `bash scripts/verify-local.sh --lowest` runs the lowest-dependency lane. `bash scripts/verify-local.sh --without-lint` runs every gate except the workflow lint, prints `REDUCED RUN` and exits `3`, so it cannot be mistaken for full parity. Each CI gate has its own command:

| CI gate | Local command |
| --- | --- |
| Workflow lint | `actionlint .github/workflows/*.yml` |
| PHP interpreter security qualification (floors read from the pinned standard) | `composer verify:php-floor -- <8.4\|8.5\|8.6>` |
| Declared `require.php` technical boundary and `config.platform.php` | `composer verify:php-constraint` |
| Tracked disposable files (no `composer.lock`, `vendor/` or caches tracked) | `git ls-files \| grep -E '(^\|/)(composer\.lock\|vendor/)\|\.cache'` must print nothing |
| Whitespace (committed tree, index, working tree and untracked files) | `composer whitespace` |
| Negative and positive controls of the dependency gate | `composer test:gates` |
| Regression controls of the local scripts | `composer test:local-scripts` |
| Dependency lane controls with a disposable specimen | `composer test:lanes` |
| Unit tests of the verification core (dependency-free, no `vendor/` needed; a skipped test fails with `PER_CS_KIT_REQUIRE_NO_SKIPS=1`) | `composer test:unit` |
| PHPStan level max over `bin/`, `src/` and `tests/` and the unit suite, against the resolved dependencies of each lane (disposable workspace) | `composer verify:lane -- highest` and `composer verify:lane -- lowest` |
| Own-source report controls | `composer test:own-source-report` |
| Own-source completeness guard controls | `composer test:unverified-php-guard` |
| The real test runner ignores inherited source and test selection overrides | `composer test:runner-integrity` |
| Mutation controls for the switch checker (each mutant must fail the full suite of a disposable copy by an assertion) | `composer test:mutation` |
| The composed `per-cs-kit check` over this repository's own PHP in an isolated tool root, with its real-tool integration (all eight required checks; PHP 8.4 and 8.5 only, on 8.6 it is unqualified and `verify-local` ends as a reduced run, DEC-005; not a Phase 5 qualification) | `composer verify:lane -- highest tools/php-cs-fixer` |
| The same verification with its host check (exits `0` when accepted, `3` only where the tool is not attempted; see the [obligation ledger](docs/implementation/PHASE4_OBLIGATION_LEDGER.md)) | `composer verify:own-source` (alias `composer verify:own-style`) |
| Route B: the kit installed into an isolated tool root at the lowest and the highest resolution and run on a scratch project (needs network) | `bash scripts/tests/test-distribution-route-b.sh` |
| The composed command against the real tool over scratch trees | `composer test:composed-command -- <php-cs-fixer executable>` |
| Controls of the suite qualification evidence predicates (a wrong rule, a finding about another file, an outcome without its own cause, a lost runner line, a modified tree, an empty corpus and a stale record after a failed run are never proof) | `composer test:qualification-evidence` |
| The shared PER-CS conformance suite 2.0.0 and the displaced and supplemental obligations through the installed `per-cs-kit check` (Route B tool root; run-mode `--strict` FULL 28 of 28 on PHP 8.5, the applicable PARTIAL 20 of 28 on PHP 8.4, which is not a release qualification). The interpreter must pass the PHP floor check first. CI runs PHP 8.5 lowest and highest and PHP 8.4 highest; locally `verify-local` runs the resolution selected by `--lowest` (needs network) | `composer verify:suite -- <lowest\|highest> [--php <php>] [--expect full\|partial] [--evidence <file>]` |
| Manifest validity | `composer validate --strict` |
| Dependency policy before resolution | `composer verify:policy` |
| Dependency lanes: resolve, real platform requirements and audit, in a disposable workspace | `composer verify:lane -- highest` (latest compatible on the actual PHP platform) and `composer verify:lane -- lowest` (lowest bounds on the declared minimum platform 8.4.0) |

The repository has a dependency-free unit suite and static analysis for its own PHP (`composer test:unit`, PHPStan level max in the dependency lanes, the composed own-source verification and the mutation controls `composer test:mutation`). Integration suites run the composed command against the real tool and install it as Route B; the shared suite 2.0.0 runs through the installed command in `composer verify:suite` (unit P5-01), while the host matrix completion and the external consumer harness remain Phase 5. New PHP carries its tests together with the standards that govern them, and every mutation control must keep killing its mutant.

## Pull request expectations

- The description states scope, evidence (the local command output and CI run), and what is deliberately not done.
- All CI jobs and the stable `CI gate` job pass.
- The pinned copy in `docs/php-engineering-standards/` is byte-identical upstream content and changes only through a recorded adoption or upgrade.

## Security reporting

Do not open a public issue for a vulnerability; follow [SECURITY.md](SECURITY.md).

## `composer.lock` policy

This package is a library: `composer.lock` is not committed and is ignored. CI and the local flow resolve dependencies fresh in a disposable workspace, so no lock file is created in the checkout.
