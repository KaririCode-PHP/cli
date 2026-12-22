# ADR-025 — Version the Generated Application's Quality Toolchain

**Status:** Accepted (5.4.0)
**Date:** 2026-12-19

## Context

The minimal and API presets passed four quality tools in the generation
matrix, but the presets did not carry root Psalm and style configurations.
An installation could also resolve a different toolchain each time.

## Decision

Both presets ship the same DevKit lock and root configurations. Generate
the bundled lock with DevKit 1.9.1: generate a minimal app, remove only its
copied `devkit.lock`, then run `kcode --no-docker init --lock` there and
review the resulting lock before replacing `resources/scaffold/devkit.lock`.
The generation matrix verifies that bootstrapping installs that exact lock.
It validates the manifest, audits both locks, runs the credential scanner
and exercises all four quality tools on the installed scaffold.

## Consequences

- Reproducible quality tools are available without requiring a network
  request from `kcli new --dry-run`.
- PHPUnit reports notices and deprecations as failed checks. PHPStan and
  Psalm check source and tests; style uses the numbered PER rule set.
- The template does not declare ARFA or ASVS levels. An application's
  owner must choose the applicable controls and record the evidence.
- The generation matrix's credential and dependency checks do not
  replace the full security-provider gate defined by the application
  owner's policy.

## Alternatives Considered

- Rely on ephemeral fallback configurations: this obscures differences
  between the generated project and the settings used to test it.
- Resolve the toolchain during generation: this introduces network and
  registry timing into a scaffold that can otherwise be generated offline.

## References

- ADR-016, New Application.
- KaririCode Specification 4.8.1, §§19.6, 24, 29.1 and 32.1.
