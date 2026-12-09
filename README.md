<div align="center">

# PHP PER-CS Kit

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://www.maatify.dev/company-profile/maatify_logo_white.svg">
  <source media="(prefers-color-scheme: light)" srcset="https://www.maatify.dev/company-profile/maatify_logo_dark.svg">
  <img alt="Maatify.dev" src="https://www.maatify.dev/company-profile/maatify_logo_dark.svg">
</picture>

[![Status](https://img.shields.io/badge/Status-Development-blue)](README.md)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-8892BF)](composer.json)
[![License](https://img.shields.io/badge/License-Proprietary-green)](LICENSE)
[![Maatify Ecosystem](https://img.shields.io/badge/Maatify-Ecosystem-blueviolet)](https://github.com/Maatify-ltd)

[![Package Reference](https://img.shields.io/badge/Docs-Package_Reference-blue)](PHP_PER_CS_KIT_PACKAGE_REFERENCE.md)
[![Changelog](https://img.shields.io/badge/Docs-Changelog-blue)](CHANGELOG.md)
[![Security Policy](https://img.shields.io/badge/Docs-Security_Policy-blue)](SECURITY.md)
[![Contributing Guide](https://img.shields.io/badge/Docs-Contributing_Guide-blue)](CONTRIBUTING.md)

A development-only verification command for PHP-FIG PER Coding Style 3.1, under construction. Not released and not qualified yet: no release is published, and the only access is this source repository.

</div>

---

## Status

This repository is in development. It contains the composed command `per-cs-kit check` and the components it wires (source inventory, token parsing and exact token comparison, the strategy A switch/case checker, the strategy B lanes, the supplemental checks, real PHP syntax validation and the result model), with tests, static analysis and the repository's own verification. It is not released, has no tag and is not published, and Phase 5 is in progress: the shared conformance suite 2.0.0 and the displaced obligations have been run through the composed command ([P5-01 evidence](docs/evidence/phase-5/p5-01/README.md)), while the host matrix completion (native PHP 8.6) and the external consumer harness have not run.

The command checks PHP source against [PER Coding Style 3.1](https://www.php-fig.org/per/coding-style/) with one composed, non-mutating command for local and CI use. The scope, phases, and open decisions are tracked in [Roadmap #1](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1).

This repository makes no claim of full PER Coding Style conformance or of a supported PHP range. The `require.php` constraint in [composer.json](composer.json) states the technical PHP compatibility Composer would admit, and it is not a support claim; the base tool `friendsofphp/php-cs-fixer` runs natively on PHP 8.4 and 8.5 only, and native 8.6 is a release blocker ([DEC-005](docs/decisions/DEC-005-distribution-model-base-tool-pin-and-php-host-matrix.md)). Security qualification of PHP versions is separate and unchanged.

## Usage

Route B of [DEC-005](docs/decisions/DEC-005-distribution-model-base-tool-pin-and-php-host-matrix.md), an isolated tool root, is the primary way to run the command: the tool and its dependencies live in a directory of their own, and the isolated Composer resolves only the tool's dependencies: the command reads the files under the roots you choose, and it never modifies the verified tree or resolves the consuming project's dependencies (the install test proves the project's `composer.lock` unchanged). The example manifest [docs/examples/route-b-tool-root/composer.json](docs/examples/route-b-tool-root/composer.json) carries the exact dependency policy; `scripts/tests/test-distribution-route-b.sh` installs the kit that way, at the lowest and the highest resolution, and runs it on a scratch project.

```bash
composer install --working-dir=tools/per-cs-kit
tools/per-cs-kit/vendor/bin/per-cs-kit check src tests
```

The exit status is 0 (verified), 8 (violation), 3 (incomplete or unresolved) or 2 (error or usage); the worst outcome wins and a partial run, an empty inventory or a lane that did not run is never a success. The invocation, the output, source selection, the host and syntax semantics and the limits are in the [command reference](docs/reference/per-cs-kit-check.md). Installing the kit as a `require-dev` dependency (route A) is optional and is not a qualified route.

## Public Runtime API

None. The only public surface is the command `per-cs-kit check` described in the [command reference](docs/reference/per-cs-kit-check.md) and the [Package Reference](PHP_PER_CS_KIT_PACKAGE_REFERENCE.md); the classes under `src/` are internal building blocks and are not a supported public API. The command changes no runtime code and no manifest of the project it verifies.

## Engineering standards

The repository adopts the Maatify engineering standards at a pinned upstream commit. The adoption record is [STANDARDS_MANIFEST.md](docs/php-engineering-standards/STANDARDS_MANIFEST.md), and durable decisions are indexed in [DECISIONS_INDEX.md](docs/decisions/DECISIONS_INDEX.md). Agent instructions are in [AGENTS.md](AGENTS.md). Local verification and contribution rules are in [CONTRIBUTING.md](CONTRIBUTING.md).

## License

This package is proprietary. Obtain written authorization before use by
requesting a free license from [support@maatify.dev](mailto:support@maatify.dev).
Include your organization name, if applicable, and an email address for the person who should
receive security advisories and critical update notices. Maatify Ltd. uses those
details to administer licenses and send those notices. See [LICENSE](LICENSE)
for the terms.

## 👤 Author

Engineered by **Mohamed Abdulalim** ([@megyptm](https://github.com/megyptm))<br>
Backend Lead & Technical Architect<br>
[https://www.maatify.dev](https://www.maatify.dev)

---

<div align="center">

[Built with ❤️ by Maatify.dev — Unified Ecosystem for Modern PHP Libraries](https://www.maatify.dev)

</div>
