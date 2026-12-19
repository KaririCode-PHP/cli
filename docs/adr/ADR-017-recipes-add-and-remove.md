# ADR-017 — Recipes: `kcli add` and `kcli remove`

**Status:** Accepted (5.1.0)
**Date:** 2026-12-18

## Context

Installing a KaririCode package in an application takes more than
`composer require`: kariricode/orm needs its providers configured with a
connection, a directory for migrations and its console commands added to
`bin/console`. Each package documents these steps in its README, and each
application repeats them by hand, differently. Removing the package
leaves them behind.

## Decision

- A package declares its recipe in `extra.kariricode.recipe` of its
  composer.json: `files` (package path => application path), `directories`
  and `env` (variable => example value). Every path is relative, without
  "..", so a recipe reads only from its package and writes only inside the
  application (`Recipe::contained()`).
- `kcli add <package>` runs `composer require` through `ComposerRunner`,
  then writes the files (every target checked before any is written, as
  for the generators), creates the directories that do not exist with a
  `.gitkeep`, and appends to `.env.example` the variables it does not hold.
- `kariricode.lock` keeps, per package, the version installed, each file
  with the SHA-256 of what was written, the directories created and the
  variables added. It is committed, as composer.lock is.
- `kcli remove <package>` reverts what the lock records, then runs
  `composer remove`: a file that changed since `kcli add` is kept unless
  `--force`; a directory goes only when nothing but its `.gitkeep` is left.
- `kcli new` (ADR-016) gives the application the place where recipes plug
  in: `config/container.php` loads `.env`, the files of `config/packages/`
  (each a closure of the environment returning providers and commands) and
  the providers that installed packages declare in
  `extra.kariricode.providers`, and boots the framework's `Application`;
  `bin/console` adds the commands of those files from the container.

## Consequences

- `kcli add orm` and `php bin/console migrate` work with no step by hand.
- Recipes ship in the packages that own them; a new version of a package
  brings its recipe, with no central repository to keep in step.
- A recipe cannot edit PHP code of the application, only add files; what a
  package plugs in goes through `config/packages/`.
- kcli removes only what it can prove it wrote, so an edited file survives
  `kcli remove`.

## Alternatives Considered

- **A central recipe repository, as Symfony Flex has.** One more
  repository to keep in step with every package, for an ecosystem whose
  packages are released together.
- **Edits to `config/commands.php` and to the providers list.** Editing PHP
  that the person also edits breaks on the first change of layout; a file
  per package is added and removed whole.
- **Discovery at run time of `extra.kariricode.commands`.** It needs the
  framework to read one more key and keeps the configuration of the
  connection out of the application, where the person cannot see or change
  it.

## References

- Composer, "composer.json schema", `extra`; Composer CLI, `require` and
  `remove`.
- Symfony Flex: recipes and symfony.lock.
- ADR-008 (FileWriter), ADR-016 (`kcli new`); kariricode/orm ADR-023.
