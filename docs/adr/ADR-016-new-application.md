# ADR-016 — `kcli new` Creates an Application That Runs

**Status:** Accepted (5.1.0); amended 2026-12-22 (links in the destination; the environment; commands built when they run; the scope of the bootstrap; what a boot reads)
**Date:** 2026-12-18

## Context

Up to 5.0.0 the CLI generated classes into an application that had to exist
already, and the only starting point was the examples repository, whose
starter used no KaririCode package in its runtime. A person who installs
the CLI has no command that gives them a KaririCode application.

kariricode/framework 6.3 has the HTTP kernel (`HttpKernel`, PSR-15),
kariricode/http 6.1 the router handler (`RouterRequestHandler`, 404 and 405
as RFC 9457), the error boundary (`ProblemDetailsMiddleware`) and the SAPI
emitter, and kariricode/console 6.1 the console application. `make:flow`
(ADR-015) writes a flow with an HTTP and a console edge.

## Decision

`kcli new <directory>` writes an application that runs after `composer
install` and passes `kcode quality` as generated:

- `composer.json` with the packages the entries and the flow use, PHPUnit
  11.5, and the scripts `serve` (PHP's built-in server) and `test`;
- `public/index.php` and `config/http.php`: `HttpKernel` with
  `ProblemDetailsMiddleware` outermost and `RouterRequestHandler` at the
  end, whose resolver calls a handler class's `create()`;
- `bin/console`: the console application with the commands of
  `config/commands.php` and of the packages in `config/packages/`;
- `config/container.php` and `.env.example`: kariricode/dependency-injection,
  `.env` through kariricode/dotenv, the files of `config/packages/` that
  `kcli add` writes (ADR-017) and the framework's `Application`;
- `config/routes.php` (with `GET /health`) and `config/commands.php`, one
  line per edge;
- a first flow, `Subscribe` (`email:email,name:string`, `POST
  /subscriptions`, `subscribe`), from the generator registered for
  `GeneratorTarget::Flow`, with its test, and `tests/ApplicationTest.php`,
  which runs the whole HTTP pipeline;
- `phpunit.xml.dist`, `.gitignore` and a README for the application.

The Composer name is `app/` and the directory's name in lower case. The
files go through `ScaffoldRunner::write()`, so existing files are refused
before any is written, unless `--force`, and `--dry-run` prints them.

### Amendment — 2026-12-22: links in the destination

`kcli new` refuses to write through a symbolic link: the destination, a
directory below it on the way to a file, or the file itself, dangling or not.
`DestinationLinks` checks the whole batch before the first write and names the
link (8945). It is the rule of ADR-019 for links, ahead of the rest of that
plan; a staged creation (ADR-022) already refused a linked destination.

- `--force` does not lift it. It replaces files of the project; following a
  link would replace files somewhere else.
- `--dry-run` refuses too, because it shows what the command would do.
- Links above the destination are followed. The person typed that path, and a
  parent is often a link, as `/tmp` is on macOS.
- Links that no file goes through are left alone, so an application can still
  be created with `.` in a repository that has them.
- `make:*` does not change. It writes one class into a project that exists,
  where a linked directory is a choice of its owner.

PHP cannot open a file without following links, so a link that another process
creates between the check and the write is not seen.

### Amendment — 2026-12-22: the environment

The generated bootstrap read `.env` alone. Without that file, which is how a
container runs, `APP_ENV` and `DATABASE_URL` of the process were ignored: the
application ran in production on `var/app.sqlite`. With it, a variable that
both defined stopped the boot (`ENV_2711`), and so did a second boot in the
same process, because the first had copied `.env` into `$_ENV`.

`config/container.php` now composes the two resolvers that exist:

```
SystemEnvironmentResolver    $_ENV, $_SERVER, getenv(): the process
DotenvEnvironmentResolver    what .env holds
default                      of the file of config/packages/ that asks
```

- `CompositeEnvironmentResolver` and `SystemEnvironmentResolver` come from
  kariricode/configurator, which the application now requires.
- `.env` is loaded with `SkipExisting`, so `${NAME}` inside it also takes the
  value of the process.
- `.env` is not copied to `$_ENV`, `$_SERVER` or `getenv()`. A copy would look
  like the process to the next boot, and to another application in it.
- A value that is set and wrong is not replaced: `APP_ENV=prod` and an empty
  `APP_ENV` stop the boot, in the process as in `.env`.

### Amendment — 2026-12-22: a command is built when it runs

`bin/console` built every command before it ran one. The migration commands of
kariricode/orm open the connection when they are built, so with the database
away, or without its driver, no command worked: not `list`, not
`container:compile`, which a container image runs while it is built.

`bin/console` now reads the name, the description and the aliases that a class
declares in `#[AsCommand]`, and builds the command when it runs. The console
reports the failure of that one and exits with 1. A command that declares no
attribute, such as the console edge that `make:flow` writes, is built at once,
because only the object knows its name.

### Amendment — 2026-12-22: the bootstrap runs in a function

PHP gives a required file the variables of the scope that requires it, and
`config/container.php` sets a dozen: `$file`, `$packages`, `$container`. A test
that required it inside a method, with a `$file` of its own, was left with the
last file of `config/packages/`, and deleted that one when it ended. Both
`config/container.php` and `config/http.php` now return what a function returns.

### Amendment — 2026-12-23: what a boot reads

Under PHP-FPM every request boots. Instructions for one request, OPcache warm,
counted by Valgrind on PHP 8.4.29 with the container compiled and no coverage
extension:

| | `GET /health` | `POST /subscriptions` |
|---|---:|---:|
| Application of kcli 5.5.0 | 3,453,973 | 4,489,969 |
| `PackageManifest::fromComposer()` | 3,791,917 | 4,830,864 |
| `PackageManifest::cached()` | 1,475,082 | 2,516,101 |
| and no class of dotenv without a `.env` | 1,375,309 | 2,413,748 |

The second row costs more than 5.5.0 because it also reads the environment of
the process and the settings (ADR-027). The counts first published here, 6.43 to
3.62 million and 8.42 to 5.60, were taken with the coverage extension pcov
enabled. It replaces the executor of PHP, so each request looked more expensive
and the reduction smaller.

- The bootstrap keeps the manifest in `var/packages.json`. The framework
  compares the size and the time of both files of Composer, and writes again
  when one changed. `php bin/console container:compile` boots the application,
  so a deployment that compiles the container leaves this file too.
- When the file cannot be written, the framework throws 9307. The bootstrap then
  reads Composer's file: a read only `var/` costs time, and stops nothing.
- `Dotenv` is built only when there is a `.env`. A server sets its variables in
  the process, and the answer is the same.

## Consequences

- The application answers every failure as Problem Details and logs the
  faults of the server; the flow's test runs the flow and both edges.
- A team that registers its own Flow generator gets its flow in new
  applications too.
- `make:flow` does not add its edges to `config/routes.php` and
  `config/commands.php`; the README of the application and of the CLI say
  which line to add.
- Only one kind of application exists; profiles (worker, console only) can
  be added as options without changing the default.

## Alternatives Considered

- **A Composer `create-project` skeleton repository.** It needs one more
  repository to release with the packages, and it cannot reuse the
  generators, so its flow would drift from `make:flow`.
- **The framework's `Application` and service providers for wiring.** They
  suit an application with a container; a first application reads better
  with the kernel, the router and the commands in two short files.
- **An empty application without a flow.** Nothing would show how an
  input becomes a response, which is what a first run has to show.

## References

- kariricode/framework 6.3 `Core\Http\HttpKernel`; kariricode/http 6.1
  `RouterRequestHandler`, `ProblemDetailsMiddleware`, `SapiEmitter`.
- RFC 9457, Problem Details for HTTP APIs; PSR-15.
- ADR-008 (ScaffoldRunner), ADR-015 (flows).
