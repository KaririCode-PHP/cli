# ADR-027 — A New Application Reads Its Settings Once

**Status:** Accepted (5.6.0); amended 2026-12-23 (what a request pays)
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
- The settings are read on every boot, and no file keeps their values. In a
  process that boots many times, one boot costs about 118,000 more instructions:
  5.61 to 5.73 million scanned, 5.42 to 5.54 million compiled (2%).

### Amendment — 2026-12-23: what a request pays

Under PHP-FPM every request boots, and also loads the classes that read the
settings. Instructions for one request, counted as in ADR-016, with
kariricode/configurator 7.0.0:

| | `GET /health` | `POST /subscriptions` |
|---|---:|---:|
| No settings | 1,192,218 | 2,229,692 |
| One, as in a new application | 1,375,223 | 2,413,774 |
| 31 settings in six files | 2,492,655 | 3,535,368 |

- The first setting costs 183,000 instructions, 13% of `GET /health`. The other
  30 cost about 37,000 each, their files included. Two thirds of what the 31
  cost is the search for `${NAME:default}`, letter by letter.
- Versions of the Configurator after 7.0.0 search from marker to marker (its
  ADR-013). `GET /health` then takes 1,316,814 instructions with one setting and
  1,823,617 with 31.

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
