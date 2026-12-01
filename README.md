<div align="center">

# PHP PER-CS Kit

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://www.maatify.dev/company-profile/maatify_logo_white.svg">
  <source media="(prefers-color-scheme: light)" srcset="https://www.maatify.dev/company-profile/maatify_logo_dark.svg">
  <img alt="Maatify.dev" src="https://www.maatify.dev/company-profile/maatify_logo_dark.svg">
</picture>

[![Status: Development](https://img.shields.io/badge/Status-Development-orange)](CHANGELOG.md)
[![PHP](https://img.shields.io/badge/PHP-8.4.28%20minimum-8892BF)](composer.json)
[![License](https://img.shields.io/badge/License-Proprietary-green)](LICENSE)
[![Maatify Ecosystem](https://img.shields.io/badge/Maatify-Ecosystem-blueviolet)](https://github.com/Maatify-ltd)

[![Changelog](https://img.shields.io/badge/Docs-Changelog-blue)](CHANGELOG.md)
[![Security Policy](https://img.shields.io/badge/Docs-Security_Policy-blue)](SECURITY.md)

A development-only verification kit for PHP-FIG PER Coding Style 3.1, under construction.

</div>

---

## Status

This repository is in development. It contains no PHP code, no installable package, and no release. Nothing here is published to a package registry.

The planned kit is a development-only Composer package that checks PHP source against [PER Coding Style 3.1](https://www.php-fig.org/per/coding-style/) with one composed, non-mutating command for local and CI use. The scope, phases, and open decisions are tracked in [Roadmap #1](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1).

This repository makes no claim of PER Coding Style conformance or of a supported PHP range. The `require.php` constraint in [composer.json](composer.json) states which PHP versions Composer would admit. It is not a support claim.

## Engineering standards

The repository adopts the Maatify engineering standards at a pinned upstream commit. The adoption record is [STANDARDS_MANIFEST.md](docs/php-engineering-standards/STANDARDS_MANIFEST.md), and durable decisions are indexed in [DECISIONS_INDEX.md](docs/decisions/DECISIONS_INDEX.md). Agent instructions are in [AGENTS.md](AGENTS.md). Local verification and contribution rules are in [CONTRIBUTING.md](CONTRIBUTING.md).

## License

This package is proprietary. Obtain written authorization before use by
requesting a free license from [support@maatify.dev](mailto:support@maatify.dev).
Include your organization name, if applicable, and an email address for the person who should
receive security advisories and critical update notices. Maatify Ltd. uses those
details to administer licenses and send those notices. See [LICENSE](LICENSE)
for the terms.
