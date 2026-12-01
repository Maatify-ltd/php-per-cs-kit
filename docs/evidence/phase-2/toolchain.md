# Toolchain identity (Phase 2 R1 evidence)

Recorded 2026-12-01. Raw outputs: [raw/](raw/).

| Item | Value |
|---|---|
| Composer | Composer version 2.10.2 2026-07-01 11:24:45 — phar SHA-256 `5ee7125f8a30a34d246cefdc0bc85b8a783b28f2aec968994118512350d28027` |
| `php:8.4.28-cli` base image | local image ID sha256:d9375942df6f191e43650a7ea7274e775f9a4526f9995ce90676f5330b5f51e6 — study image `kit-study:8.4.28` sha256:8bb817ecbfdb893e308f8dd01abf8bc9ee9b455d604a5b6ec137557ca05a5d1e |
| `php:8.5.13-cli` base image | local image ID sha256:dbf32b33595283b79fd1a37ebc1614bdf1b83d3750daad9a57d67dbb9b96ec16 — study image `kit-study:8.5.13` sha256:fa09a47749befbd0ad68ad698562e466815dfba32f9a0d51fde761cf64c6257d |
| `php:8.6.0-cli` base image | manifest-list digest sha256:9bc69093cdff73d2dcf12bc34f4c308b8496a27dc3e6a4d0c332877289c6bf13 — study image `kit-study:8.6.0` sha256:2d3b3aec7be99ca930c82fc353eb32b9097e8ac489a295fbdd122d36ee9d5e86 |
| `friendsofphp/php-cs-fixer` | `v3.95.32` (latest at study time); source commit `c12acc751f4039935429057f1fadf0e5f62601c1` |
| Consumer inputs | read-only copies; neutral IDs; each input's `composer.json` SHA-256 is in the `input_manifest_sha256` column of [results-resolution-annotated.tsv](results-resolution-annotated.tsv) |

The R2 evidence was produced with these study images (built from [study-image/Dockerfile](study-image/Dockerfile); the stock 8.6.0 image lacks mbstring, which the Dockerfile adds). Docker tags are mutable, so the image IDs above identify the exact filesystems used. Package repository state is a snapshot of 2026-12-01 and was served from a shared Composer cache, which only caches downloads.
