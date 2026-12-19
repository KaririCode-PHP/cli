# ADR-024 — Build the API Preset From Package Recipes

**Status:** Proposed; strict release gate depends on the OpenAPI recipe fix
**Date:** 2026-12-19

## Context

The default 5.x scaffold already provides an HTTP kernel, console and quality
tools. The API preset needs two installed package recipes and a demonstrable
resource, not a second copy of the full application template.

## Decision

Keep `minimal` as the default. The explicit `api` preset replaces the
Subscribe demonstration with a read-only book catalog. Declare the existing
RestApi, HATEOAS and OpenAPI packages. In staging, apply the RestApi and
OpenAPI file recipes from Composer's installed manifests, then record exact
versions and hashes in `kariricode.lock`. Refuse undeclared or unexpected
recipe outputs. Use the generated application's route registry for both
HTTP dispatch and OpenAPI export.

Selecting `api` is explicit authorization to install dependencies with
Composer. Refuse `--no-install` for this preset until the CLI can apply its
deferred recipes safely. Dry-run remains offline and write-free. Refuse
unimplemented preset names instead of creating placeholder applications.

## Consequences

- No duplicate package templates. The API uses the official export command
  through `php bin/console`; it does not depend on an unmerged CLI delegate.
- The route and media type are testable without a database. Authentication,
  deployment and additional profiles remain separate work.
- The generation matrix checks scaffold hashes, installed recipe hashes,
  OpenAPI responses, a real request and all four tools. The published OpenAPI
  3.1.1 recipe currently fails Psalm level 1 at the console option boundary.
  Do not promote this preset until a fixed official OpenAPI version is
  published and the matrix is green without a local override.

## Alternatives Considered

- **Copy the OpenAPI and RestApi templates into the CLI:** splits ownership
  and lets the generated app drift from `kcli add`.
- **Generate the legacy writable JSON-store sample:** puts concurrency and
  persistence questions ahead of the first working API request.

## References

- [ADR-017 — Package-owned recipes](ADR-017-recipes-add-and-remove.md).
- [ADR-019 — Composed project generation](ADR-019-composable-project-generation.md).
- [RestApi](https://github.com/KaririCode-PHP/rest-api) and
  [OpenAPI](https://github.com/KaririCode-PHP/openapi).
