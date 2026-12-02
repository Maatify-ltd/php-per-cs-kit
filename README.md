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

A development-only verification kit for PHP-FIG PER Coding Style 3.1, under construction. Not installable yet: no release is published, and the only access is this source repository.

</div>

---

## Status

This repository is in development. It contains the internal verification core (source inventory, token parsing and exact token comparison, the result model and the strategy A switch/case checker), its tests and static analysis, but no command, no installable package, and no release. Nothing here is published to a package registry. The remaining obligations are tracked in the [Phase 4 obligation ledger](docs/implementation/PHASE4_OBLIGATION_LEDGER.md).

The planned kit is a development-only Composer package that checks PHP source against [PER Coding Style 3.1](https://www.php-fig.org/per/coding-style/) with one composed, non-mutating command for local and CI use. The scope, phases, and open decisions are tracked in [Roadmap #1](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1).

This repository makes no claim of PER Coding Style conformance or of a supported PHP range. The `require.php` constraint in [composer.json](composer.json) states the technical PHP compatibility Composer would admit, and it is not a support claim. Security qualification of the PHP interpreter is a separate CI gate.

## Public Runtime API

None yet. The classes under `src/` are internal building blocks of the future command and are not a supported public API; no command exists, and none will report success before every required check exists. The canonical contract will be the [Package Reference](PHP_PER_CS_KIT_PACKAGE_REFERENCE.md), which currently records only that state.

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
