# PHP 8.6 security evidence (foundation stage)

The declared `require.php` admits PHP 8.6 and later through forward eligibility (Composer Package Standard §15.1). PHP 8.6 has no canonical security patch floor in the pinned standard, so CI Workflow Standard §7.1 requires evidence from official PHP security information before any release admits or claims support for it. This record is that evidence for the foundation stage. It supports no support claim: no support for 8.6 is claimed by this package.

- **Official source:** `https://www.php.net/releases/index.php?json&version=8.6` and `https://www.php.net/supported-versions.php`, read on 2026-12-01.
- **Facts observed:** PHP 8.6.0 was released on 2026-11-19 and is listed among the supported versions (8.2 to 8.6). Only 8.6.0 existed in the 8.6 series at that date, and no security release for 8.6 had been published.
- **Interpretation:** there is no published 8.6 security fix to be below, so a stable 8.6 patch is the strongest available floor. `scripts/check-php-floor.sh 8.6` therefore requires a stable `8.6.N` interpreter and records its version in every CI run.
- **Compatibility results:** the foundation-level CI job `Compat PHP 8.6` validates the manifest, the policy, the resolution, the platform requirements and the audit. It records the actual interpreter version in its log.

This record is re-evaluated before any release admits 8.6: the actual interpreter version and the then-current official evidence are recorded again, and a canonical floor in the standards takes precedence once one exists.
