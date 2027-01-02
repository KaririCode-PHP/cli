# Changelog

All notable changes to this package are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- `WriteFailedException::$reason` holds why the system refused, such as `Permission denied`, and the commands print it
  below the path. `WriteFailedException::fileNotRemoved()`.

### Changed

- **Breaking:** `--fields` refuses a field called `this` and two names that give one property in camel case, such as `first_name`
  and `firstName`, with `CLI_8902`. `make:dpo`, `make:entity`, `make:value-object`, `make:flow` and `make:resource`
  wrote a class that PHP refused when it was loaded.
- **Breaking:** `check:ecosystem --profile=orders-v1` accepts the two lock files of the orders example on kariricode/exception 3. An
  application with one of the three earlier lock files, which hold 2.x, now gets exit code 1.
- **Breaking:** `check:ecosystem` asks for the lowest releases that work with kariricode/exception 3: exception 3.0.0, contract
  2.14.1, console 7.1.0 and router 6.0.3, and for the packages of the orders profile its new minimums. It fails in
  applications where it passed, because exception 2.x has no support.

### Removed

- **Breaking:** `make:operation`, deprecated since 5.1.0 ([ADR-015](docs/adr/ADR-015-flows-instead-of-operations.md)).
  `make:flow` writes an input, a rule and its HTTP and console edges. The files that the old command wrote keep working.

### Fixed

- `kcli add` and `kcli remove` raise no PHP warning when the file system refuses a step: only the typed failure
  leaves, also with an error handler that throws on warnings.
- `kcli remove` puts the application back when the system does not let it delete a file of the recipe. It said that
  the file had changed, and removed the package.
- When `kcli add` or `kcli remove` fails, directories come back with their mode, owner and group, also empty ones, and
  symbolic links as links. `composer install` then runs with `--no-dev` when vendor/ was installed like that, and no
  composer.lock stays where there was none.
- `.env.example` is not written over when it cannot be read.

## [5.7.0] — 2026-12-29

### Changed

- **kcli requires `kariricode/exception` ^3.0 and `kariricode/console` ^7.1**, because the support of
  Exception 2.x ends. Where kcli is a package of the application, the other KaririCode packages move with
  it. An application that `kcli new` 5.1 to 5.6 created asks for version 4 of the validator, which does not
  accept Exception 3, so allow version 5 first:

  ```bash
  composer require "kariricode/validator:^5.1" "kariricode/console:^7.1" --no-update
  composer update "kariricode/*"
  ```

  Without the first command, or when you update kcli alone, Composer keeps 5.6.0 and reports no error;
  `composer why-not kariricode/exception 3.0` names the packages that hold it back. The code that `kcli new`
  wrote runs with the new versions as it is. If your own code uses the validator, or console 6, read what
  their new major versions change ([validator](https://github.com/KaririCode-PHP/validator/blob/main/CHANGELOG.md),
  [console](https://github.com/KaririCode-PHP/console/blob/main/CHANGELOG.md)). An application that has to
  stay on Exception 2.x keeps kcli 5.6, or installs kcli globally. No class, family, code or message of the
  exceptions of kcli changes.
- **A new application requires the first versions that need Exception 3**: framework 6.6, http 6.3,
  console 7.1, configurator 7.1, dependency-injection 5.4, dotenv 5.2, router 6.1, sanitizer 3.3 and
  validator 5.1; with `--preset=api` also hateoas 3.2, openapi 3.2 and rest-api 2.4. The PHP
  code that `kcli new` writes changes only in its comments, and an application that exists does not change.
- For the development of this package only: it declares KaririCode Specification 4.11.0, its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md), CI runs the gates with KaririCode
  DevKit 1.15.0, whose signature, commit and SHA-256 it checks first, and the tests that inject a refused
  input or a fault form the PHPUnit group `fail-closed`, which `composer security` runs.

### Fixed

- `make:value-object` writes the blank check only for text fields. The class generated for `amount:float`, `quantity:int` or `birth_date:date` stopped with a `TypeError` in `of()`; generate it again, or remove that check.
- `FileWriter` raises only `WriteFailedException` (8941) when the file system refuses a write. PHP's warning came first, and an error handler that throws on warnings hid the typed failure. That warning, which also gave the reason of the system, such as `Permission denied`, is no longer raised.
- `add` and `remove` no longer say that the application is as it was when a file could not be written back, as on a full disk. They name each such file, leave what it holds instead of cutting it short, and do not run `composer install`. A file that they had deleted comes back with its mode, owner and group, where the system allows it; one that others may not read is named too when its group cannot be given back.
- A second `kcli add` of a package keeps what the first one recorded in `kariricode.lock`, so `kcli remove` also takes out the files, directories and variables of the first run.
- `add` and `remove` report a file that a recipe writes in the application under a name of digits only. They ended with a `TypeError` after the change was made.
- A recipe that gives a list in the place of a map, or a source or a variable with a name of digits only, is refused as malformed (8921) before anything is written. It ended with a `TypeError`.
- The settings example in the README that `kcli new` writes runs as it stands, and `kcode docs:examples:run` passes in a new project.
- `make:flow` writes the contract docblock of ADR-012 (preconditions, thread-safety, side effects, example, references) on the flow, its provider and its HTTP and console edges.

### Documentation

- The README opens with what the library is for, its use cases and its feature families (Specification 4.11.0 §17.2, E-101).
- The README names limits it left out: the adapters that `inspect:*` needs, the commands that run project code, the field names from which five `make:` commands write a class that PHP refuses, and what `add` and `remove` do not put back.
- `SECURITY.md` states within how many days a confirmed vulnerability is corrected.

## [5.6.0] — 2026-12-23

### Added

- **`config/settings/app.php`, the settings of a new application.** Each one
  has its variable, its default and its type in one place. The Configurator
  reads them when the application boots, before any provider, and seals them:
  a value that is missing or is not of its type stops the boot. A service takes
  `Configuration` in its constructor, and a file of `config/packages/` receives
  it after the environment. Applications that exist, and the recipes published,
  do not change (ADR-027).

### Changed

- **A new application answers with 46% to 60% fewer instructions than one
  created by kcli 5.5.0.** It read Composer's `installed.json` on every request
  to find the providers of the packages. It now keeps what it found in
  `var/packages.json`, with `PackageManifest::cached()` of kariricode/framework,
  until Composer installs again; where `var/` is read only it reads Composer's
  file as before. The classes of kariricode/dotenv load only when there is a
  `.env`. `GET /health` went from 3.45 to 1.38 million instructions under
  PHP-FPM, and `POST /subscriptions` from 4.49 to 2.41 (ADR-016). This entry
  first said 33% to 44%, counted with the coverage extension pcov enabled.

### Fixed

- **An application of `kcli new` reads the environment of the process**, and
  then `.env`. It read `.env` alone: in a container without that file,
  `APP_ENV` and `DATABASE_URL` were ignored and the application ran in
  production on `var/app.sqlite`. With the file, a variable that both defined
  stopped the boot, and so did a second boot in the same process (ADR-016).
  It requires kariricode/configurator ^7.0.

  An application created before needs three lines in `config/container.php`,
  after `composer require kariricode/configurator:^7.0`:

  ```php
  $dotenv = new Dotenv($root, new DotenvConfiguration(loadMode: LoadMode::SkipExisting, populateEnv: false, populateServer: false));
  $dotenv->safeLoad();
  $environment = new CompositeEnvironmentResolver(new SystemEnvironmentResolver(), new DotenvEnvironmentResolver($dotenv));
  ```

  Code that reads `$_ENV` or `$_SERVER` for a value of `.env` must ask the
  `EnvironmentResolver` instead.
- **`config/container.php` and `config/http.php` keep their variables to
  themselves.** They ran in the scope of who required them, and wrote over its
  `$file`, `$services` or `$container`: a test that required one inside a method
  went on with the values of the bootstrap. Each runs in a function now
  (ADR-016).
- **A clone of a new application has `var/`.** Git ignores what is in it, and
  only the recipe of kariricode/orm left a `.gitkeep` there, when `var/` did not
  exist: after `kcli add cache` and `kcli add orm`, a clone had no `var/`, and
  SQLite could not open `var/app.sqlite`. In an application created before,
  commit an empty `var/.gitkeep`.
- `kcli new --preset=api` writes `php` as the first requirement of
  composer.json, where Composer puts it, so the first `kcli add` changes only
  its own line.
- **A command of a new application is built when it runs.** `bin/console` built
  them all, and those of kariricode/orm open the connection when they are built:
  with the database away, neither `list` nor `container:compile` worked. A
  command that declares its name in `#[AsCommand]` now fails alone (ADR-016).
- **`kcli add` changes the application whole or not at all.** With a file of
  the recipe already there, it stopped after `composer require`:
  composer.json, composer.lock and vendor/ had changed and kariricode.lock
  had no entry. It now resolves the package in a copy of the manifest and
  checks the recipe before anything changes; when a later step fails, or a
  signal arrives, it puts the files back and runs `composer install`
  (ADR-017).
- **`kcli remove` refuses a package that the application still uses.** It
  kept edited settings of `config/packages/` and removed the package they
  name, and the application no longer started. Files of `bin/`, `config/`,
  `public/` and `src/` that name a class of the package now stop the command
  before anything changes (`PackageInUseException`, 8946); `--force` removes
  the package anyway and lists them. A package that another one requires
  also stops it there, and a failure of Composer puts the recipe back
  (ADR-017).

## [5.5.0] — 2026-12-22

### Changed

- kcli installs next to kariricode/console 7.0 as well as 6.1
  (`^6.1 || ^7.0`). An application on console 7 could not require it. The
  commands use contracts that 7.0 does not change, and CI runs the suites on
  both.
- `kcli new` requires kariricode/console ^7.0 and kariricode/framework ^6.4,
  the first release that accepts it. An application created before keeps its
  versions; `composer require kariricode/console:^7.0 kariricode/framework:^6.4 -W`
  moves it. Console 7 refuses a `console` setting of the wrong type instead
  of ignoring it.

### Fixed

- `kcli serve` stops the PHP server when a signal ends it. After a `kill`, or
  when the terminal closed, kcli ended and its server stayed on the port; the
  next `kcli serve` could not start, or the old server answered in its place.
  It needs ext-pcntl; on Windows nothing changes.

## [5.4.0] — 2026-12-22

### Added

- `kcli new` writes an application whose services are the classes of `src/`
  with `#[Singleton]`, `#[Scoped]` or `#[Transient]`, compiled on deployment by
  `php bin/console container:compile` (ADR-026). It requires
  kariricode/dependency-injection 5.2 and kariricode/class-discovery 3.2.
- `kcli openapi:export` runs the application's OpenAPI recipe command, preserving
  its options, stdin, stdout, stderr and exit status, without introducing an
  OpenAPI runtime dependency into the CLI.
- `check:arfa --engine=ast` runs the 15 built-in checks on the syntax tree of
  KaririCode Parser 5.0.1 or later. It reads attached docblocks and declared
  parameter types, so fenced examples, return types and comments are not
  findings. Without the parser the result is incomplete; the default engine is
  unchanged.
- `check:arfa --engine=ast --domain-namespace=...` limits the E-001 checks to an
  explicitly declared domain namespace. Invalid or unmatched scopes cannot
  produce a clean verdict; other checks still scan all sources.
- New minimal and API projects can run mutation testing with the pinned DevKit
  toolchain. The generated Infection configuration includes all application
  source and sets both mutation score floors to 80%; generation alone does not
  attest that either floor has been reached.

### Changed

- `check:arfa` reports a clean scan as `NO STATIC VIOLATIONS DETECTED`; it said
  `COMPLIANT`. JSON identifies static evidence separately from behavioral
  conformance (`assessment_scope`, `behavioral_conformance`). A script that
  compares the old status must change; the exit code of a clean scan is still 0.
- Generate the business stage separately from preparation and transport
  composition. New starters resolve the generated HTTP and console adapters
  from the same registered flow; existing generated files stay untouched.
- Require OpenAPI 3.1.4 or newer for the API preset.

### Security

- `kcli new` refuses a destination that is a symbolic link, or that has one where
  a file would go (`LinkedDestinationException`, 8945), also with `--force` and in
  `--dry-run`. It used to follow the link and write outside the project, and with
  `--force` it replaced the file a link pointed to. Links above the destination
  are still followed, and the `make:*` commands are unchanged (ADR-016).
- Generated applications include a mandatory ASVS security entry point
  (`composer security`), a fail-closed test and a security guide. Missing
  owner policy or provider evidence blocks the check; no level is claimed
  by generation alone.
- Resolve generated ASVS gate inputs from a trusted runner directory by default,
  with digest-only overrides for default paths and complete pairs for custom paths.
  Review-only examples cover the providers, the policy and the environment of
  the trusted runner.
- New HTTP scaffolds log the exception type, never the raw message or stack.
  Reuse a configured PSR-3 logger when available and preserve a generic
  Problem Details response if the log sink fails. Existing apps are unchanged.

### Fixed

- `check:arfa` rejects incomplete or inconsistent static results before filtering
  displayed findings. A tree without PHP files, which used to pass, and a tree
  with a file that does not parse are `INCOMPLETE` and exit 1.
- `check:ecosystem` no longer treats malformed or empty KaririCode locks as
  successful. Lock errors requested with `--json` are emitted as one JSON
  object. Established graph output and the `orders-v1` profile are unchanged.
- Validate an existing recipe lock before `kcli add` can install a package or
  apply its recipe.
- Generate REST resources that pass strict static analysis without weakening the
  runtime checks on decoded data or HTTP query parameters.
- Keep generated resource data inside the project for absolute output paths
  that point into it, even when the directory depth differs from the default.
- Generate root Psalm and PER Coding Style configuration and fail PHPUnit on
  notices and deprecations in both project presets. Bundle a reproducible
  DevKit lock.
- Generate a password example that satisfies the inferred minimum length in
  Flow smoke tests, including the HTTP and console examples.
- Reconcile the generated subscription console with the HTTP contract.

### Tests

- The generation matrix verifies full mutation for both unmodified generated
  applications, audits their application and toolchain dependencies, and
  verifies the catalog response and its exported OpenAPI operation.
- Lock the documented field types, scaffold options, security template outputs,
  container inspection summaries, generator labels and default paths with
  behavioral tests, and cover inspection through a selected project adapter.
- Verify that the API preset copies both package recipes and records their installed
  versions and file digests, and that an empty scaffold cannot publish a project.
- Align the main CI workflow with the generation matrix's pinned DevKit,
  so `spec:check` uses Specification 4.8.1.

## [5.3.1] — 2026-12-19

### Fixed

- Report the current package release in `kcli --version` (and `kcli -V`).
  The 5.3.0 binary still displayed 5.2.0.

### Changed

- Put the first working application and the generated quality checks at the
  top of the README; use `kcli` for ORM migrations in the package example.

## [5.3.0] — 2026-12-19

### Fixed

- Generate strict PHPStan and Psalm configuration for new applications and
  handle the HTTP JSON boundary without a static-analysis suppression.
  The generation matrix checks the configured levels and runs all four tools.

### Added

- `kcli new --preset=api` builds a read-only book catalog on the application skeleton,
  with official RestApi and OpenAPI recipes and a strict generation-matrix lane.
  The API preset requires OpenAPI 3.1.2 or later in the 3.x line.
- `kcli new --git` initializes a local repository and records only generated files
  when Git has a configured identity. Git and Composer remain independent opt-ins.
- `kcli new --install` installs dependencies in a staging directory before
  publishing a new project. Generation-only remains the 5.x default.
- `kcli doctor [--format=json]` reports missing PHP and Composer prerequisites
  without running installed tools; Git and Docker are optional.
- `kcli serve [--port=8000]` starts an installed application on loopback
  and explains how to recover from missing dependencies or process failure.
- Record the project-generation baseline and run the generated application in
  a fresh CI workspace with an explicit scaffold snapshot.

## [5.2.0] — 2026-12-19

### Added

- `kcli make:migration`, `migrate`, `migrate:status` and `migrate:rollback`
  run the project's ORM migrations through its `bin/console`, from the
  project root or with `--project=PATH`, without adding an ORM dependency to
  the CLI (#23).
- `kcli new`: a route may point to a class without `create()`, which
  `config/http.php` takes from the container, so a handler receives the
  services that providers bind (a database session, for example) through
  its constructor. A class with `create()` is still built by it (#22).

### Fixed

- `kcli new` keeps `var/.gitkeep` in Git (`/var/*` and `!/var/.gitkeep` in
  `.gitignore`), so a clone of an application that `kcli add orm` or
  `kcli add cache` set up has `var/`, where SQLite and the file cache
  write (#22).

## [5.1.0] — 2026-12-18

### Added

- `make:resource <Name> --fields=...` writes a REST resource on
  kariricode/rest-api 2.2: the input and flow of `make:flow`, a JSON-file
  store, a 404 exception, the resource (list with pages, add with 201 and
  Location, show with ETag and 304, update with a merge patch or a JSON
  Patch and If-Match, remove) and two tests; it prints the five routes
  (ADR-018). New: `ResourceGenerator`, `GeneratorTarget::Resource`,
  `InvalidFlowEdgeException::notCollectionPath()`.
- `kcli new`: a file of `config/packages/` can return `middleware`, which
  `config/http.php` resolves from the container and runs inside Problem
  Details; a route can point to `[Class::class, 'method']` of a class with
  `create()`.
- `kcli add <package>` installs a package with Composer and applies the
  recipe of its `extra.kariricode.recipe`: files, directories and variables
  for `.env.example`; `kariricode.lock` records what was written.
  `kcli remove <package>` reverts it and runs `composer remove`. A file
  changed since `kcli add` stays unless `--force` (ADR-017). New:
  `ComposerRunner`, `Recipe`, `InstalledRecipe`, `PackageReference`,
  `CLI_8904` `InvalidPackageNameException` and `CLI_8921`
  `InvalidRecipeException`.
- `kcli new` writes `config/container.php` (kariricode/dependency-injection,
  `.env` through kariricode/dotenv, the framework's `Application` and
  `PackageManifest`), `config/packages/` for the files of the recipes,
  whose commands `bin/console` adds, and `.env.example`.
- `kcli new <directory>` creates a KaririCode application that runs as soon
  as Composer installs it and passes `kcode quality`: `composer.json`, an
  HTTP entry and pipeline on the framework's `HttpKernel` with
  `ProblemDetailsMiddleware` and `RouterRequestHandler`, `GET /health`, a
  console entry, `config/routes.php`, `config/commands.php`, a first flow
  (`Subscribe`, from `make:flow`) with its test, a test of the HTTP
  pipeline, `phpunit.xml.dist`, `.gitignore` and a README (ADR-016). `ProjectGenerator` writes the files.
- `ScaffoldRunner::write()` writes and reports a batch of files from more
  than one generator.
- `make:flow` writes a framework flow: its input DPO, the flow (preparation
  with wire-type checks, the input's attributes and one `handle` stage), an
  optional PSR-15 HTTP edge (`--http=POST:/orders`), an optional console edge
  (`--console=orders:place`) and a PHPUnit test that runs the flow and both
  edges against the real packages (ADR-015). `FlowGenerator` is registered
  for `GeneratorTarget::Flow`.
- `CLI_8903` `InvalidFlowEdgeException` for an `--http` or `--console` value
  the edges cannot serve; `InvalidFieldDefinitionException::noFlowInput()`
  and `::notDecodableByFlow()` under `CLI_8902`.
- `GeneratorContext::$options`, generator-specific settings.

### Changed

- `make:dpo` output passes the devkit's php-cs-fixer rules: it imports only
  the attributes it writes, puts no blank line between parameters, types an
  `array` parameter with `@var array<array-key, mixed>`, writes the empty
  constructor body on two lines and ends the file with a newline.

### Deprecated

- `make:operation`, whose files belong to the orders-v1 example and use no
  KaririCode package; use `make:flow`.

## [5.0.0] — 2026-12-18

The 5.0 line, released; with 5.0.0-rc.1 and 5.0.0-rc.2 below, the change
from 4.1.0. Since 5.0.0-rc.2 the package conforms to KaririCode
Specification 4.8.1: each failure has its own final class (ADR-014), its
family says who must act (ADR-009, amendment), and a path is typed data,
which the commands print on the line after the message. The commands, their
options and their output otherwise behave as in 5.0.0-rc.2. The README's
"Upgrading from 5.0.0-rc.2 and 4.x" maps every factory.

### Changed

- **Breaking:** one final class per code (§8.4, E-073, E-074; ADR-014):
  `InvalidClassNameException` (8900), `InvalidNamespaceException` (8901),
  `InvalidFieldDefinitionException` (8902), `GeneratorNotFoundException`
  (8920), `TargetFileExistsException` (8940), `WriteFailedException` (8941)
  and `RegistrySealedException` (8942), on the bases of kariricode/exception
  and built by nine named constructors, one per rule.
  `InvalidScaffoldRequestException` and `ScaffoldFailureException` become
  interfaces of their codes, so a `catch` of them keeps working;
  `CliException` takes every failure, and `CliCode` lists the codes.
- **Breaking:** the family follows who must act (E-075, E-076): 8920 and
  8942, a generator registry the application set up wrong, are
  `Configuration` (were `NotFound` and `Runtime`); 8940, a target file that
  already exists, is `Conflict`, a subfamily of `Runtime` in
  kariricode/contract.
- **Breaking:** `ScaffoldFailureException::writeFailed($path, $reason)`, which
  took the reason as text, gives way to
  `WriteFailedException::directoryNotCreated($path, $directory)` and
  `WriteFailedException::fileNotWritten($path)`; `forTarget()` and the
  sealed registry's failure take the `GeneratorTarget`, not its label.
- **Breaking:** messages no longer carry a path (E-047):
  `TargetFileExistsException` and `WriteFailedException` carry it as `$path`
  (and `$directory`), and the make: commands print it on the next line
  (`ScaffoldRunner::report()`).
- A class name that is a word PHP reserves has its own message, apart from
  one that is not PascalCase; both stay 8900.
- The paths and messages the scaffold pipeline prints are escaped for the
  console's markup (`AnsiFormatter::escape()`), so a `<` in `--path` cannot
  open a style.
- **Breaking:** requires kariricode/console ^6.1 and kariricode/exception
  ^2.2.1.
- Tests carry `#[Test]` and no `test` prefix (§19.8).
- Declares KaririCode Specification 4.8.1; the toolchain is kcode 1.9.0.
- The lock moves to kariricode/console 6.1.0, kariricode/contract 2.17.1,
  kariricode/exception 2.2.1 and kariricode/router 6.0.1.

### Added

- `CliServiceProvider` is declared under `extra.kariricode.providers` of
  composer.json, so kariricode/framework 6.1 boots it when the package is
  installed.
- `ScaffoldRunner::report()`: the message of a failure, then the path a
  failure of the file system carries.
- `tests/Conformance/ExceptionShapeTest.php` and `TestNamesTest.php` keep the
  exceptions to §8.4 and the test names to §19.8 on every run;
  `tests/Unit/Exception/NamedConstructorsTest.php` checks the code, the
  family, the message and the data of every named constructor.

## [5.0.0-rc.2] — 2026-12-17

Second release candidate of the 5.0 line. The folders of `src/` follow
the project structure of the KaririCode Specification (§31). No behaviour
changes: the moved classes keep their names and their code, and only
their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x and 5.0.0-rc.1 | 5.0.0-rc.2 |
  |---|---|
  | `KaririCode\Cli\Application\` | `KaririCode\Cli\Core\Application\` |
  | `KaririCode\Cli\Command\` | `KaririCode\Cli\Core\Command\` |
  | `KaririCode\Cli\Generator\` | `KaririCode\Cli\Core\Generator\` |
  | `KaririCode\Cli\Inference\` | `KaririCode\Cli\Core\Inference\` |
  | `KaririCode\Cli\Inspector\` | `KaririCode\Cli\Core\Inspector\` |
  | `KaririCode\Cli\Template\` | `KaririCode\Cli\Core\Template\` |

- The tests mirror the new folders.
- Every method call, static call and `new` with three or more arguments
  in `src/` names them (§30): 50 calls.
- Requires kariricode/console ^5.0, which moved its folders the same
  way.
- **Breaking for implementations:** a container given to
  `CliServiceProvider` keeps the parameter names
  `KaririCode\Contract\DI\BindableContainer::bind()` declares: the
  provider calls it with named arguments (§30), and PHP binds a named
  argument by the name the implementation gives.
- The lock moves to kariricode/console 5.0.0, kariricode/contract
  2.16.1, kariricode/exception 2.1.12 and kariricode/router 5.0.0.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [5.0.0-rc.1] — 2026-12-16

First release candidate of the 5.0 line. The major version comes from `check:ecosystem`, which now fails on KaririCode packages it does not know; since 4.1.0, the PHP API of the 55 `@api` types only gained additions. Gates on the CI run of `48b8c30` (2026-12-16): 156 tests, PHPStan max and Psalm level 1 without errors, covered-code MSI 86% (docs/quality/QD-V460-COMPLIANCE.md).

### Added

- `cache:build` (KC-28B): from a trusted application root, with `APP_BUILD` unset, runs `php app.php build` in a separate process and prints the SHA-256 release ID the build reports. Exit 2 outside an application root or with `APP_BUILD` set; 1 when the build fails or prints no release ID.
- `make:operation` (KC-08) scaffolds an operation of the local orders starter, with optional `--http`, `--console` and `--test` entry points. It never replaces an existing directory.
- `check:ecosystem --profile=orders-v1` (KC-05) compares the SHA-256 of the whole `composer.lock` with the graphs of the orders example that CI exercises. Exit 0 on an exact match, 1 when the graph is not verified, 2 for an unknown profile.
- `make:dpo --standalone` (KC-02) omits Console's `#[MapInput]` attribute and its import.
- Explicit project inspection, experimental: `kcli --project=<path> inspect:container` or `inspect:router` loads the project's `kariri.inspect.php` adapter into the CLI process, and `--declared` only checks that the adapter exists. Exit 2 for an unavailable capability, 1 for a boot failure. It runs the project's PHP: use it only on trusted code.
- API tiers (Specification 4.6 §32.3): the 55 public types are tagged `@api`, and the README's Compatibility section states the promise. The four types behind the commands above are `@internal`.
- A conformance test fails when `kcli --version` differs from the latest release in this file.

### Changed

- **Breaking.** `check:ecosystem` reports KaririCode packages it does not know as `UNKNOWN` and exits 1; 4.1.0 ignored them. The default check also covers the installed packages of the orders profile, with the minimums of the Spec V4.3.3 line taking precedence (KC-05).
- `composer.json` declares KaririCode Specification 4.6.0, with its quality record QD-V460-COMPLIANCE.
- Toolchain: KaririCode Devkit 1.8.0, pinned by version and SHA-256, with `devkit.lock`. Complexity, SBOM and secret scan run through kcode instead of the scripts in `tools/`; CI adds `spec:check`, `perf:audit` and the README examples; `composer security` also runs `composer validate --strict`.
- `SECURITY.md` moved to the repository root. The README follows the KaririCode README standard, with Limits and Compatibility sections.
- `composer.lock` pins kariricode/contract 2.12.2.

### Fixed

- `make:dpo` generated attributes with rule names that kariricode/validator 3.2 and kariricode/sanitizer 2.2 do not register. It now emits their registered names as attribute arguments, and checks phone, currency, hex color, locale and timezone fields with a `pattern` rule (KC-02).
- Generated DPOs trimmed passwords, changing the value the user typed. Password fields no longer get a sanitizer (KC-02).

## [4.1.0] — 2026-11-27

First published release of the V4.1 line. It was reviewed against ARFA 1.3 / Spec V4.0, migrated to Spec V4.3.3, and before publication adapted to kariricode/console 4.6 and to the kcode toolchain. Gates on 2026-11-27: 149 tests, PHPStan max and Psalm level 1 without errors, MSI 85% (docs/quality/QD-V433-COMPLIANCE.md).

### Added

- Spec V4.3.3 conformance suite `tests/Conformance/SpecConformanceTest.php`: documentation elements of each type's own docblock, markers, final classes, typed constants, `\z` anchors, no getters or `object` parameters, one contract family per exception, unique codes in 8900–8999, E-047, reviewed catches, G4 metadata, §32 files and the documentation layout.
- CLI-owned ports (ADR-011): `BindingSource`, `RouteSource`, `SyntaxTreeDumper`, `DiagnosticsSource`, `ComplianceEngine`; Value Objects `BindingEntry` and `RouteEntry`.
- `RegexComplianceEngine` with rules V10–V18: §17 documentation, typed constants, `\z`, getters, hooks in readonly classes (E-040), generic exceptions, 72-column markers, `object` parameters.
- Quality gates in the repository (ADR-010), run through kcode (ADR-013): the §29.1 Composer scripts, PHPStan max, Psalm level 1, PER-CS 3.0, Infection >= 80, `tools/complexity.php` with a justified baseline, `tools/secret-scan.php`, `tools/sbom.php` (CycloneDX 1.5) and CI pinned by commit SHA.
- `Application\InputValue`: reads console 4.6's `mixed` arguments and options as the scalar a command needs, and falls back to the default for a value of another shape.
- `make:service` command (`ServiceGenerator` was registered but unreachable).
- `ScaffoldRunner`, the shared generate → write → report pipeline for all `make:*` commands (ADR-008).
- Pure enums `WriteStatus` and `ViolationSeverity`.
- `invalidNamespace` (8901) and `registrySealed` (8942) errors.
- Tests: every command against the console 4.6 contract and through a real `Application`, including the exit codes and `check:ecosystem` against sample locks; golden outputs of `OutputRenderer`, `RegexComplianceEngine` and `DpoGenerator`; `GeneratorContext`, `FileWriter`, `ScaffoldRunner`, `ViolationSeverity`, every generator, and `tests/Conformance/SelfComplianceTest`.
- ADR-006, ADR-008 and ADR-009 to ADR-013; ADR-007, superseded by ADR-010 before release; amendments to ADR-001 (console 4.6) and ADR-009 (block 8900–8999); Alternatives Considered and References sections in ADR-001 to ADR-005. `docs/quality/QD-V433-COMPLIANCE.md`, `docs/security/SECURITY.md` and CONTRIBUTING.md.

### Changed

- **Breaking.** Requires `kariricode/console` ^4.6 and `kariricode/contract` ^2.12. Commands declare `$name` and `$description` and return `ExitCode`; `check:arfa --fail-on-p1` keeps status 2 through `ExitCode::Invalid` (ADR-001, amendment).
- **Breaking.** `CliException` (9200–9300) is replaced by `InvalidScaffoldRequestException` (Validation, 8900–8902), `GeneratorNotFoundException` (NotFound, 8920) and `ScaffoldFailureException` (Runtime, 8940–8942); messages start with `[CLI_89xx]` (ADR-009). Commands catch `KaririCode\Contract\Exception\ExceptionInterface`. The reviewed code used 8600–8699, which kariricode/cache 4.1.0 released first (ADR-009, amendment).
- **Breaking.** `Generator::getType()` and `Inspector::getComponentName()` are now the interface properties `$type` and `$componentName`.
- **Breaking.** `ContainerInspector` and `RouterInspector` take ports instead of `object`; `inspect:ast` and `inspect:diagnostics` use adapters instead of `kariricode/parser` classes; `CliServiceProvider` implements `DI\ServiceProvider` from `kariricode/contract` and builds the application through Console's `Provider\ConsoleServiceProvider`.
- `make:command` generates a console 4.6 command: `$name` and `$description` properties, `#[\Override]`, `ExitCode`.
- `check:ecosystem` compares the lock with the releases of the Spec V4.3.3 line on Packagist: contract 2.12.0, exception 2.0.0, class-discovery 2.0.0, property-inspector 3.0.0, processor-pipeline 3.0.0, cache 4.1.0, console 4.6.0, router 4.1.0, database 4.4.0. A package joins the list when its release for the line is published.
- Every type documents its role, ARFA principle and Spec classification, `Preconditions:`, `Thread-safety:`, `Side effects:`, `Example:` and `References:` with `@see`; generated code does the same (ADR-012).
- `composer.json`: `php` `>=8.4`, `ext-json`, `ext-mbstring`, `suggest` for kariricode/parser, kariricode/dependency-injection and kariricode/router, and `extra.kariricode` {arfa 1.3/1, asvs 5.0/1, spec 4.3.3} replaces `extra.arfa`.
- Toolchain from KaririCode Devkit (ADR-013): no `require-dev`; `devkit.php` pins PHPUnit 11.5.56, PHPStan 2.3.7, Psalm 6.19.1, PHP-CS-Fixer 3.95.27 and Infection 0.35.5; `composer.lock` is committed with the runtime only; `composer security` also audits the toolchain; CI installs kcode 1.2.1 by version and SHA-256.
- Typed class constants; regexes end with `\z`; `CheckEcosystemCommand::execute()` split to meet the complexity budget.
- Binary renamed from `kcode` to `kcli`, avoiding the collision with kcode, the KaririCode Devkit binary (ADR-006).
- `make:entity` output follows the Spec type taxonomy: `public readonly` id, `public private(set)` state, no getters.
- `check:arfa`: P1-only results exit 0 unless `--fail-on-p1` is set (then 2); JSON and plain formats print no banner; `--path` must be a directory.
- Class names are normalised (`user` → `User`) before validation, and absolute `--path` values are honoured.
- Tests use PHPUnit attributes (`#[CoversClass]`, `#[DataProvider]`) instead of doc-comment annotations.
- README describes what the package does; the comparison with Laravel Artisan, which had inaccurate claims, is gone.

### Fixed

- Under console 4.6, `bin/kcli` stopped with a fatal error on the first command it loaded: the commands had no `$name`/`$description` and returned `int`.
- `make:command` generated a command that console 4.6 rejects.
- `make:grammar` and `make:visitor` generated classes that did not implement the kariricode/parser interfaces (other methods, and `GrammarRegistry` from a namespace that does not exist), so loading them was a fatal error. They now implement `Grammar::id()`/`phpVersionRange()` and `NodeVisitor::enterNode()`/`leaveNode()` returning `?Node`, as kariricode/parser 4.1 declares them.
- `check:ecosystem` reported every up-to-date project as OUTDATED: its minimums were versions that were never released (contract 4.0.0, processor-pipeline 4.0.0, class-discovery 3.2.0). Its table also padded multibyte cells by bytes, which shifted the MINIMUM column.
- Option and argument values were cast from `mixed`, so an array value became `"Array"`.
- The eight generator classes had no §17 elements of their own; the conformance test searched the whole file and found them in the templates. It now reads the type's docblock.
- `tools/secret-scan.php` tried to read a symlinked directory and scanned `.kcode/`.
- On Windows, `check:arfa` reported nested files with backslashes; reports use forward slashes on every platform.
- V01 flagged every compliant file: `\s*(?!declare…)` backtracked. The rule now uses possessive quantifiers and skips shebangs and comments.
- The `check:arfa --severity` filter was inverted, and the default hid all P0 rows.
- JSON output of `inspect:*` and `check:arfa` was wrapped in header, footer and banner text.
- `check:ecosystem`: wrong `processor-pipeline` package name, `packages-dev` ignored, `dev-*` versions reported as OUTDATED, and a non-standard `<e>` tag.
- Only `make:dpo` validated class names, and no `make:*` command handled `CliException`.
- `make:repository` could leave a half-generated pair; a batch pre-flight now prevents it.
- A sealed registry raised `generatorNotFound` instead of a dedicated code.
- Table columns misaligned with multibyte cells (`—`, `✓`) in `OutputRenderer`.
- `inspect:ast` accepted directories as files.
- Initial review: generator output indentation (DPO, Entity, ValueObject, Grammar/Visitor), `<e>` output tags, `FileWriter` CREATED/UPDATED detection, the missing `GeneratorContext::$date`, and Grammar/Visitor command wiring.

### Removed

- Durations (`InspectionResult::$durationMs`, the "Completed in" footer, JSON `duration_ms`) and the generated `@author`/`@since` lines, so no ambient clock remains (§19.2). `GeneratorContext` lost `author`, `date` and `extraOption`.
- Unused error codes 9250 and 9300 and the `class_exists()` probe of `kariricode/parser`.
- Java-style accessors in generated entities.
