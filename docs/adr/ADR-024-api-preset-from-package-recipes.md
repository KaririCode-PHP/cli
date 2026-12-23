# ADR-024 — Build the API Preset From Package Recipes

**Status:** Accepted (5.3.0); amended 2026-12-22 (since 5.4.0 the preset requires OpenAPI 3.1.4) and 2026-12-23 (no other preset)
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

### Amendment — 2026-12-23: no other preset

A preset is a composition of recipes, so it saves the commands that apply them.
Measured on a machine with two processors and a warm Composer cache, with 5.5.0
and the changes of 5.6.0:

| Command | Time |
|---|---:|
| `kcli new shop --install` | 1.4 s |
| `kcli new shop --preset=api --install` | 1.4 s |
| `kcli add`, for each of the six recipes | 1.2 to 1.6 s |

The six recipes pass alone and together in both presets: added, tested,
compiled, tested again and removed (`bin/lab recipes` in the examples
repository). An application of ORM, queue and cache is three commands and four
seconds after `kcli new`, and each preset adds a snapshot and a run of the
generation matrix to every pull request.

`minimal` stays the default and `api` the only other one. What the packages
without a recipe need, authentication, authorization, tenancy and idempotency,
is not a composition: the stock reservation of the same laboratory joins them
in classes of the application, because the tenant comes from the credential and
the key commits with the row. A preset would guess both.

## Consequences

- No duplicate package templates. The API uses the official export command
  through `php bin/console`; it does not depend on an unmerged CLI delegate.
- The route and media type are testable without a database. Authentication,
  deployment and additional profiles remain separate work.
- The generation matrix checks scaffold hashes, installed recipe hashes,
  OpenAPI responses, a real request and all four tools. The preset requires
  OpenAPI 3.1.2 or later in the 3.x line: 3.1.2 fixes the recipe's console
  option type for Psalm level 1. The matrix installs dependencies from
  Packagist without a local override.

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
