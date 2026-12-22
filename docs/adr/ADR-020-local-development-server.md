# ADR-020 — One Local Development Server Command

**Status:** Accepted (5.3.0)
**Date:** 2026-12-19

## Context

A generated application serves HTTP today, but the next command after
installation is a Composer script. The CLI can own that development entry
point without owning a production runtime or reading a project's PHP config.

## Decision

`kcli serve` runs the current PHP binary in the foreground, on loopback
only, with `public/` as the document root. It validates the directory,
Composer autoload and port before creating the child. It passes a vector
of arguments to the process and preserves the PHP diagnostics. The project
must already be installed; the command never downloads packages.

## Consequences

- A local instance is not a deployment and is not reachable from other hosts.
- Existing `composer serve` scripts continue to work unchanged.
- The generation matrix checks the real command against the generated
  application. Worker runtime selection belongs to the worker preset.

## Alternatives Considered

- **Wrap Composer:** no independent capability and less direct diagnostics.
- **Bind every interface:** unexpected exposure for a local development tool.
- **Detect worker runtimes implicitly:** a binary on PATH does not prove that
  the project is configured for it.

## References

- [ADR-016 — Application skeleton](ADR-016-new-application.md).
- [ADR-019 — Composed project generation](ADR-019-composable-project-generation.md).
- [PHP's built-in web server](https://www.php.net/manual/en/features.commandline.webserver.php).
