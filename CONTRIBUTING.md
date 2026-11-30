# Contributing

## Package identity and boundaries

`maatify/php-per-cs-kit` is a development-only Composer package that will verify PHP code against PHP-FIG PER Coding Style 3.1 (see [DEC-001](docs/decisions/DEC-001-initial-repository-bootstrap.md) and the central decision DEC-062 of the pinned standards). It is in the foundation stage: it contains no PHP implementation yet, and it makes no PER-CS conformance claim. It never modifies code it checks, and it is not a general Shell or Markdown parser.

## Ways to contribute

Open an issue to discuss a change, then a pull request from a branch. Pull requests are reviewed independently before any merge, and nothing is merged, tagged, released or published without the owner's explicit approval. Architecture-level changes (new gates, support matrix, adoption of further standards) need a decision record in `docs/decisions/` first.

## Local verification

Prerequisites: PHP 8.4.28 or later 8.4, or 8.5.13 or later, with `mbstring`, `json`, `tokenizer` and `ctype`; Composer 2.10 or later; `jq`; `git`; `bash`. `actionlint` is optional locally (CI always runs it).

Run every CI gate in CI order on the PHP minor on `PATH`:

```bash
composer verify:local
```

Use `bash scripts/verify-local.sh --lowest` for the lowest-dependency run. Each CI gate has its own command:

| CI gate | Local command |
| --- | --- |
| Workflow lint | `actionlint .github/workflows/*.yml` |
| PHP version and security patch floor | `composer verify:php-floor -- <8.4\|8.5\|8.6>` |
| Declared `require.php` boundaries | `composer verify:php-constraint` |
| Whitespace (tracked, staged and untracked files) | `composer whitespace` |
| Negative and positive controls of the gates | `composer test:gates` |
| Manifest validity | `composer validate --strict` |
| Dependency policy before resolution | `composer verify:policy` |
| Resolution without a committed lock file | `composer update --prefer-stable` (add `--prefer-lowest` for the lowest run) |
| Platform requirements | `composer check-platform-reqs` |
| Dependency audit | `composer verify:audit` |

There is no test suite or source code yet, so there are no unit or integration requirements at this stage. The first PHP source introduces its test, static-analysis and style requirements together with the standards that govern them.

## Pull request expectations

- One open pull request at a time; the description states scope, evidence (the local command output and CI run), and what is deliberately not done.
- All CI jobs and the stable `CI gate` job pass.
- The pinned copy in `docs/php-engineering-standards/` is byte-identical upstream content and changes only through a recorded adoption or upgrade.

## Security reporting

Do not open a public issue for a vulnerability; follow [SECURITY.md](SECURITY.md).

## `composer.lock` policy

This package is a library: `composer.lock` is not committed and is ignored. CI resolves dependencies fresh, and verification scripts create and remove the lock file themselves.
