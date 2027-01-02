# ADR-015 — Generate Flows, not Starter Operations

**Status:** Accepted (5.1.0)
**Date:** 2026-12-18

## Context

`make:operation` (5.0.0) writes `action.php`, `http.php`, `console.php` and
`test.php` for the orders-v1 example: a closure that multiplies a quantity by
a fixed price, a route that returns `'/v1/{$name}'` and a test that calls
`exit(1)`. None of the files uses a KaririCode package, so the command shows
nothing of the framework, and the other `make:*` commands write classes that
stand alone (an entity, a service, a repository) without tying them to an
entry point.

kariricode/framework 6.x already holds the shape an application needs: a
`Flow` of a `Preparation` (sanitize, validate, transform, construct), a
`StatePipeline` of stages and a `RetentionPolicy`; `Core\Http\FlowHandler`
serves a flow as a PSR-15 handler and `Integration\Console\FlowCommand` as a
console command, both through the same `FlowEdge`. kariricode/http answers
an invalid input with RFC 9457 Problem Details.

## Decision

`make:flow <Name>` writes, under `<path>/<Name>/`:

- `<Name>Input`, a DPO from `DpoGenerator` with the sanitizer and validator
  attributes that `FieldInferenceEngine` infers, and no `#[MapInput]`;
- `<Name>Flow`, whose preparation first checks the wire type of each field
  (a JSON number is not a string), then applies the input's attributes, and
  whose single stage `handle()` is where the business rule goes;
- with `--http=METHOD:/path`, `<Name>Http`, the PSR-15 edge: JSON in, 200
  JSON or 422 Problem Details out; the method is POST, PUT or PATCH because
  the edge decodes the body;
- with `--console=name`, `<Name>Console`, the console edge: one argument per
  field, exit 65 (`DataError`) on invalid input;
- `<tests>/<Name>FlowTest.php`, which runs the flow with a valid payload,
  with each field of the wrong type, and through each edge.

The generator rejects a flow without fields and a `datetime` field, since
JSON and console arguments carry no dates. `make:operation` is deprecated
and stays until 6.0.

## Consequences

- One command gives a new application a working endpoint, command and test
  on the real packages; the rule is written once and both edges call it.
- The generated application depends on kariricode/framework 6.3,
  kariricode/http 6.1, kariricode/console 6.1, kariricode/validator 4.2 and
  kariricode/sanitizer 3.2; the CLI itself does not.
- The generated files pass PHPStan at level max and the devkit's
  php-cs-fixer rules; `make:dpo` output was brought to the same rules.
- Route parameters (`/orders/{id}`) and query strings are not decoded yet;
  `--http` rejects them instead of generating a handler that ignores them.

## Alternatives Considered

- **Keep `make:operation` and add KaririCode calls to its files.** The
  files are global functions loaded with `require_once`; they cannot carry
  the framework's typed edges without becoming classes.
- **One command per edge (`make:endpoint`, `make:flow-command`).** Splitting
  them lets the rule drift between edges, which is what a flow prevents.
- **Generate only the flow and leave the edges to the reader.** The edges
  are where the framework's types meet HTTP and the console; leaving them
  out repeats the gap of the current examples.

## References

- kariricode/framework 6.3: `Flow`, `Preparation`, `FlowEdge`,
  `Core\Http\FlowHandler`, `Integration\Console\FlowCommand`.
- RFC 9457, Problem Details for HTTP APIs.
- ADR-008 (ScaffoldRunner), ADR-012 (generated code), ADR-014 (one class per
  failure).

## Amendment — 2027-01-02: `make:operation` is gone

6.0.0 removes the command, as the decision said. Its files stay where a
project has them: they use no package of kcli.
