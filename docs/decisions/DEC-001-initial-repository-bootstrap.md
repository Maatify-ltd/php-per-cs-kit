# DEC-001 — Initial default-branch bootstrap of the empty repository

- **Decision ID:** `DEC-001`
- **Title:** Initial default-branch bootstrap of the empty repository
- **Status:** `ACTIVE`
- **Date:** `2026-12-01`
- **Decision Authority:** The Project Owner [approved Roadmap R1.1 and authorized Phase 0 only](https://github.com/Maatify-ltd/php-per-cs-kit/issues/1#issuecomment-7293428286) on 2026-12-01: one root commit on `main` containing a placeholder `README.md`, followed by a report of the exact tree and a stop before Phase 1.
- **Scope / Concern:** One-time creation of `main` in the empty repository by a direct initial commit, its contents, and the Git operations authorized for it.
- **Supersedes:** —
- **Superseded By:** —
- **Canonical Contract / Current Owner:** This record. The central standards define no empty-repository procedure.

## Context

The repository was created empty, with no branch. A pull request needs a base branch, so the first change to `main` cannot use one.

## Decision

Create `main` with one root commit that contains only `README.md`: `3619b639ab9a8a4583ea32996ea5aea456e7ea14`, tree `ba4b3083c015c758d2da908685ea6708bd88f554`. The README states that the repository is a bootstrap placeholder and makes no claim about conformance, a supported PHP range, an installable package, or adoption of a standard. Every later change goes through a pull request.

## Rationale

A direct root commit is the smallest change that establishes a base. Keeping it to one placeholder file avoids adopting standards or publishing contracts without review.

## Consequences

This is a one-time exception for the initial commit. It does not authorize direct commits to `main` afterwards, adoption, code, or release.
