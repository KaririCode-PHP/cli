# ADR-026 — Services Declared With Attributes in a New Application

**Status:** Proposed; waits for kariricode/dependency-injection 5.2.0
**Date:** 2026-12-22

## Context

kariricode/dependency-injection reads `#[Singleton]`, `#[Scoped]` and
`#[Transient]`, and compiles its container, but `kcli new` used neither. A
service class had to be bound by hand in `config/container.php`, and every
request of a deployed application read constructors by reflection.

The framework keeps discovery out of its kernel (its ADR-004): what boots is
what the entry script lists. `config/container.php` is that script.

## Decision

- `config/container.php` creates the container with `DiscoveredContainer`,
  which scans `src/` or reads the file that `container:compile` wrote.
- `container:compile` is listed with the commands of the application. It
  belongs to kariricode/dependency-injection, as `cache:clear` belongs to
  kariricode/cache.
- The manifest requires kariricode/class-discovery ^3.2 and
  kariricode/dependency-injection ^5.2.

## Consequences

- A class with an attribute is a service as soon as it is written, and
  `composer install && php bin/console container:compile` prepares a
  deployment.
- Without the compiled file, `src/` is scanned on every boot. The generated
  README says when to compile and when to delete the file.
- Applications that exist keep their `config/container.php`; the README of
  kariricode/dependency-injection shows the two lines to change.

## Alternatives Considered

- **A recipe of `kcli add`.** A recipe adds files and cannot change the line
  that creates the container (ADR-017).
- **An option of `kcli new`.** Two shapes of the same file to test and
  document, for one line that the owner can replace with `new Container()`.

## References

- ADR-016, ADR-017, ADR-019.
- kariricode/dependency-injection, "The Container of an Application".
