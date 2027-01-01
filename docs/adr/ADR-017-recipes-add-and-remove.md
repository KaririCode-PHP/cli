# ADR-017 — Recipes: `kcli add` and `kcli remove`

**Status:** Accepted (5.1.0); amended 2026-12-22 (`add` and `remove` whole or not at all; a package in use)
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

### Amendment — 2026-12-22: `add` whole or not at all

`kcli add` ran `composer require` and only then looked at the files of the
recipe. When one existed, the command stopped with composer.json,
composer.lock and vendor/ changed and no entry in kariricode.lock. A script
of the application that failed after the installation left the same state.

- **Before anything changes**, Composer resolves the command in a copy of
  composer.json and composer.lock (`COMPOSER`, `--no-install`,
  `--no-scripts`). The entry of the package in the resulting lock holds its
  recipe, so a target that exists, a recipe kcli does not apply and a
  requirement Composer cannot resolve stop the command with the application
  untouched. The copy stands beside composer.json for the time Composer
  runs, because Composer looks for auth.json and path repositories there.
- **After that**, `PackageChange` holds what each file had. When Composer,
  the recipe or kariricode.lock fails, or a signal arrives, the files go
  back, what was not there is removed, and `composer install` brings vendor/
  back to composer.lock.
- The cost is one more resolution: 0.4 s with the metadata of Composer in
  its cache (`kcli add orm`, PHP 8.4.28, Composer 2.8.12).

Reading the recipe from Packagist was not chosen: it knows neither private
nor path repositories. Neither was `composer require --no-install` in the
application: a process killed in between would leave the manifest changed.

### Amendment — 2026-12-22: `remove` refuses a package in use

`kcli remove` kept a file that had changed and removed the package all the
same. config/container.php reads every file of config/packages/ at every
boot, so an edited config/packages/orm.php stopped the application with a
class that no longer existed. When `composer remove` failed, the recipe was
already reverted.

- Composer works the removal out in a copy of the manifest, as for `add`.
  A package that another one requires stops the command there.
- The namespaces of autoload.psr-4 that nothing would provide any more are
  looked for in the code of bin/, config/, public/ and src/, without the
  files that go with the recipe. A file that names one stops the command
  with `PackageInUseException` (8946), which lists the files. `--force`
  removes the package anyway and prints the files that still use it.
- A file that changed and does not name the package, such as the messages of
  kariricode/i18n in lang/, is kept, as before.
- The recipe is reverted first and the package removed after it, so a script
  that Composer runs finds no settings of a package that is gone. When
  something fails, `PackageChange` puts everything back.

Refusing any file that had changed was not chosen: the messages of
kariricode/i18n are there to be edited, and `--force` would delete them. A
class that reaches the application in another way (`classmap`, `files`, a
name in a string) is not seen.

### Amendment — 2027-01-01: everything back, and the reason of the system

- `undo()` also brings back what is no file: the directories with their mode, owner
  and group, empty ones too, and a symbolic link as a link. It runs `composer install
  --no-dev` when vendor/composer/installed.json says that the development packages were
  left out, and removes a composer.lock that Composer writes where there was none.
- A file that the system does not let go is a step that failed (8941), not a file that
  the person changed. `kcli remove` then puts the application back.
- `SystemCall` runs the calls to the file system of `FileWriter`, `RecipeInstaller`,
  `RecipeLock` and `PackageChange`. It keeps PHP's warning from the error handler of the
  process and gives its last part, the reason of the system, to
  `WriteFailedException::$reason`. The text before it names paths and is dropped.

## Consequences

- `kcli add orm` and `php bin/console migrate` work with no step by hand.
- Recipes ship in the packages that own them; a new version of a package
  brings its recipe, with no central repository to keep in step.
- A recipe cannot edit PHP code of the application, only add files; what a
  package plugs in goes through `config/packages/`.
- kcli removes only what it can prove it wrote, so an edited file survives
  `kcli remove`, or stops it when it uses the package.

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
