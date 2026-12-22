# ADR-021 — Check the Workstation Without Running Its Tools

**Status:** Accepted (5.3.0)
**Date:** 2026-12-19

## Context

A first project needs a compatible PHP binary, extensions and Composer. Git
and Docker are useful but not required to start or test the default project.
A diagnostic should be usable before a directory or dependency lock exists.

## Decision

`kcli doctor` inspects the running CLI PHP, extension flags and launcher files
on PATH. It does not start tools, read project config, install anything or
make network requests. Missing required checks fail; missing optional tools
do not. The JSON report includes versioned field names and the same findings
as the text report.

## Consequences

- The CLI bootstrap still prints its upgrade message on unsupported PHP; the
  Doctor command itself needs a compatible runtime to launch.
- Launcher presence does not prove the installed version, engine availability,
  or a working Composer or Docker installation. Do not present it as proof.
- Future database and worker checks must describe the selected profile rather
  than fail every workstation for optional components.

## Alternatives Considered

- **Run every executable with a version argument:** better diagnostics, but
  invokes user-local launchers before the caller has chosen to use them.
- **Fail on missing optional tools:** impedes users who only need the base app.

## References

- [ADR-019 — Composed project generation](ADR-019-composable-project-generation.md).
- [Composer platform packages](https://getcomposer.org/doc/articles/composer-platform-dependencies.md).
