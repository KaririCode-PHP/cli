# ADR-018 — `make:resource`: REST resources on kariricode/rest-api

**Status:** Accepted (5.1.0)
**Date:** 2026-12-18

## Context

kariricode/rest-api gives the parts of a REST handler (negotiation, ETags
and preconditions, patches, pages, problem details) and leaves routes,
persistence and authorization to the application (its ADR-001). Writing the
first resource of an application by hand means wiring those parts, a flow
for the body and a store, and repeating it for each resource.

## Decision

`kcli make:resource <Name> --fields=...` writes application code, which the
developer owns and changes:

- the input and flow of `make:flow`, so POST and PATCH validate as every
  other edge does and answer 422 with one entry per field;
- `<Name>Store`, the records in one JSON file, small enough to read and
  replace with kariricode/orm;
- `<Name>Resource`, five methods on `Responder`, `JsonBody`, `PatchBody`,
  `Preconditions` and `RequestPageLinks`; the ETag that PATCH and DELETE
  check is the one GET gives for the format the request asks for;
- two tests that run without a server.

It prints the five routes instead of editing `config/routes.php`, as
`make:flow` does (ADR-016). Routes point to `[<Name>Resource::class,
'method']`, which `config/http.php` resolves through `create()`.
`kcli add rest-api` adds `RestProblemMiddleware` through a new
`middleware` key of `config/packages/*.php`.

## Consequences

- The generator lives in the CLI, beside `make:flow`, so both share the
  field parser, the writer and the sample payloads; the package keeps no
  generator.
- The JSON-file store loses a change when two processes write at once; its
  docblock says so and points to kariricode/orm.
- Generated apps from 5.0 need `config/http.php` and
  `config/container.php` of 5.1 for the middleware key and method routes.

## Alternatives Considered

- **Endpoints generated at runtime from entities.** Refused by rest-api
  ADR-001 and by REST itself: the application decides its resources.
- **A command in kariricode/rest-api.** It would need its own field parser
  and writer, and the package does not depend on a console.

## References

- kariricode/rest-api SPEC-001 and ADR-001 (the parts and what the package leaves to the application).
- RFC 9110 §13 (conditional requests), RFC 7396 (JSON merge patch), RFC 6902 (JSON Patch), RFC 9457 (problem details).
- ADR-015 (flows) and ADR-016 (`kcli new`) of this repository.
