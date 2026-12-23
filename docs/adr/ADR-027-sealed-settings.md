# ADR-027 — A New Application Reads Its Settings Once

**Status:** Accepted (5.6.0)
**Date:** 2026-12-22

## Context

The bootstrap of `kcli new` required kariricode/configurator only for its
environment resolvers. A setting had no place: each file of `config/packages/`
read its variables, gave the default and cast the value by itself, and a class
of `src/` had nothing to ask. A cast in PHP accepts what is not a number:
`REDIS_PORT=many` became the port 0.

The Configurator already merges files, overlays one per environment, replaces
`${NAME:default}`, casts, validates and seals.

## Decision

- `config/settings/` holds the settings: `app.php`, any other file beside it,
  and `<name>.<environment>.php` over them.
- `config/container.php` builds them after the environment and before the
  providers, with `ConfigurationBuilder`, the resolver of the application,
  `TypeCastProcessor` and a schema. The result is sealed.
- The container gives them as `Configuration`, the array of
  `config/container.php` returns them, and the closure of a file of
  `config/packages/` receives them as its second argument.
- The recipes published keep reading the environment. A closure with one
  parameter ignores the second argument, so they work in both applications; one
  that required it would break those created by kcli 5.5 and earlier.
- No package is given a `ConfigProvider` for this. `withProvider()` adds that of
  a package which has one.

## Consequences

- `php bin/console list` stops with the key of a value that is not of its type,
  before any provider and without repeating the value.
- The settings are read on every boot, and no file keeps their values. One boot
  costs about 118,000 more instructions: 5.61 to 5.73 million scanned, 5.42 to
  5.54 million compiled (2%).

## Alternatives Considered

- **Settings in the closures of `config/packages/`.** `kcli remove` deletes
  those files, and a class of `src/` cannot receive what is inside a closure.
- **Bind a class of settings for each package.** One more class for each
  recipe to write, for values that have one reader.

## Verification

`integration/generation/verify-environment.php` boots a generated application
twice in one process for each of nine environments, and tries to change the
settings afterwards. `verify-boot.php` checks the order of the providers, a boot
that fails and the next one, and the compiled container against the scanned one,
also while other processes replace its file.

## References

- ADR-016, ADR-017, ADR-026.
- kariricode/configurator, "Environment interpolation" and "Providers and schema".
