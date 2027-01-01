# KaririCode CLI

[![CI](https://github.com/KaririCode-PHP/cli/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/cli/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/cli)](https://packagist.org/packages/kariricode/cli)
[![PHP](https://img.shields.io/badge/PHP-%3E%3D8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

Code generation, inspection and ARFA 1.3 compliance checks for KaririCode projects, from the command line.

Every new PHP service starts with the same work: a bootstrap, the wiring, an input
class for each request, tests, and the settings of the quality tools. `kcli` writes
them as plain PHP files that you then edit as your own. Use it to start a REST API
that answers its first request a few commands later, add an operation that HTTP and
the console share, install a package together with its configuration and take both
out again, or check a source tree in CI against the static rules of ARFA 1.3.

It needs PHP 8.4, Composer to install packages, and no running service. The
applications it creates use KaririCode Framework; the entities, value objects,
repositories and services it writes depend on no package.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Code generation](#code-generation)
- [Inspection](#inspection)
- [Compliance checking](#compliance-checking)
- [Database migrations](#database-migrations)
- [OpenAPI export](#openapi-export)
- [Compile a trusted application](#compile-a-trusted-application)
- [Limits](#limits)
- [Architecture](#architecture)
- [Errors](#errors)
- [Upgrading from 5.0.0-rc.2 and 4.x](#upgrading-from-500-rc2-and-4x)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

Each command does one task in the project directory and ends with an exit code that a
script can test. Generated code is ordinary source: kcli does not run with the
application, does not replace a file unless you pass `--force`, and does not touch
the files again when you update it. `--dry-run` shows a scaffold before it is written.

| You want to | Use | See |
|---|---|---|
| start an API and see it answer | `new --preset=api`, `serve` | [Start a project](#start-a-project) |
| know if a workstation has what it needs | `doctor` | [Check the workstation](#doctor--check-the-workstation) |
| serve one business rule over HTTP and the console | `make:flow` | [Flow with its edges](#makeflow--flow-with-its-edges) |
| publish a REST resource: list, create, read, change, delete | `make:resource` | [REST resource](#makeresource--rest-resource) |
| write an input class with its validation rules | `make:dpo` | [Data Preparation Object](#makedpo--data-preparation-object) |
| add persistence, a cache or a queue with its configuration | `add`, `remove` | [Packages and their recipes](#add-and-remove--packages-and-their-recipes) |
| create and apply database migrations | `make:migration`, `migrate` | [Database migrations](#database-migrations) |
| hand the API contract to a client team | `openapi:export` | [OpenAPI export](#openapi-export) |
| stop a merge that breaks a static ARFA rule | `check:arfa` | [Compliance checking](#compliance-checking) |

**Boundaries.** You write the business rules, choose the database and deploy the
application; kcli generates no Docker image, no CI workflow and no deployment. The
migration and OpenAPI commands run the console of your project, where
[`kariricode/orm`](https://github.com/KaririCode-PHP/orm) and
[`kariricode/openapi`](https://github.com/KaririCode-PHP/openapi) do the work. Code
style, static analysis and mutation testing belong to
[KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`). To write the
commands of your own application, use
[`kariricode/console`](https://github.com/KaririCode-PHP/console).

## Features

**Applications**

- **Create.** `new` writes an application with an HTTP entry, a console entry, a first
  flow and its tests. The `minimal` preset only writes files, unless you ask for
  `--install` or `--git`; the `api` preset also installs its packages and adds a REST
  collection and an OpenAPI export. [Application](#new--application),
  [API preset](#api-preset)
- **Run and diagnose.** `serve` starts PHP's development server on the loopback
  address. `doctor` looks for PHP, its extensions, Composer, Git and Docker, as text
  or JSON. [Local development](#serve--local-development),
  [Check the workstation](#doctor--check-the-workstation)
- **Packages.** `add` installs a package and applies its recipe: files, directories
  and `.env.example` variables. `remove` takes them out, and does not delete a file
  that you edited unless you pass `--force`. The KaririCode packages orm, cache, queue, i18n, rest-api and openapi have a
  recipe; a package of another vendor can declare one.
  [Packages and their recipes](#add-and-remove--packages-and-their-recipes)

**Code generation**

- **Operations.** `make:flow` writes the input, the business stage, the wiring, a
  test and, as you choose, an HTTP edge, a console edge or both. `make:resource`
  writes a REST resource with pages, ETag and both patch formats; its records start in
  a JSON file. [Flow](#makeflow--flow-with-its-edges),
  [Resource](#makeresource--rest-resource)
- **Input classes.** `make:dpo` picks validation and sanitization rules from the name
  and the type of each field, `cpf` and `cnpj` included. `--standalone` leaves the
  console mapping out. [Data Preparation Object](#makedpo--data-preparation-object)
- **Domain and application classes.** Entity, value object, repository (interface and
  skeleton), service and console command. [Domain entity](#makeentity--domain-entity)
  and the sections after it
- **Parser extensions.** A grammar or a visitor for `kariricode/parser`.
  [Parser extensions](#makegrammar-and-makevisitor--kariricodeparser-extensions)
- **Your own templates.** A `Generator` replaces the built-in one of a target in the
  registry. [ADR-003](docs/adr/ADR-003-generator-registry-auto-seal.md)

`make:operation` writes files for an older example. It is deprecated: use `make:flow`.

**Inspection**

- **Container and routes.** `inspect:container` and `inspect:router` list bindings and
  routes, with filters, as a table, a tree, JSON or plain text.
- **Syntax tree and diagnostics.** `inspect:ast` prints the tree of a file, and
  `inspect:diagnostics` the findings of an analyser.

All four read through an adapter that you write; none is included.
[Adapters](#adapters-for-inspect). Reading a project with `--project` is
experimental. [Project inspection](#explicit-project-inspection-experimental)

**Checks for CI**

- **Source rules.** `check:arfa` has a regex engine, and an AST engine when
  `kariricode/parser` is installed; you can bind your own. P0 findings fail the build,
  P1 findings only with `--fail-on-p1`.
  [Compliance checking](#checkarfa--arfa-13--spec-v433-scanner)
- **Package versions.** `check:ecosystem` compares `composer.lock` with the minimum
  versions of the Spec V4.3.3 line. [`check:ecosystem`](#checkecosystem)

**Project operations**

- **Migrations and API contract.** `make:migration`, `migrate`, `migrate:status`,
  `migrate:rollback` and `openapi:export`, for the project in the current directory or
  in `--project=PATH`. [Database migrations](#database-migrations),
  [OpenAPI export](#openapi-export)
- **Build.** `cache:build` runs the build script of an application that has one.
  [Compile a trusted application](#compile-a-trusted-application)

**Use from PHP.** The commands, the generators and the field inference are PHP
classes: run them in a test or a setup tool, or register them in a container with the
service provider. [Preview a generated class](#preview-a-generated-class)

## Requirements

- PHP >=8.4
- `ext-json`
- `ext-mbstring`
- [kariricode/console](https://github.com/KaririCode-PHP/console) ^7.1
- [kariricode/contract](https://github.com/KaririCode-PHP/contract) ^2.12
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^3.0

## Installation

```bash
composer require kariricode/cli
```

The binary is `vendor/bin/kcli` (ADR-006). Or install it globally:

```bash
composer global require kariricode/cli
```

kcli 5.7 requires `kariricode/exception` 3. An application that `kcli new` 5.1
to 5.6 created asks for version 4 of the validator, which does not accept it.
Allow version 5 there, then update the KaririCode packages together:

```bash
composer require "kariricode/validator:^5.1" "kariricode/console:^7.1" --no-update
composer update "kariricode/*"
```

Without the first command Composer keeps kcli 5.6 and reports no error. An
application that has to stay on Exception 2.x keeps kcli 5.6, or installs kcli
globally.

## Usage

### Preview a generated class

After the installation, print an input class without writing it:

```bash
vendor/bin/kcli make:dpo UserRegistration --fields=email:string,cpf:cpf --dry-run
```

The same command runs from PHP. Save this file beside `vendor/`; it prints the class,
with the rules that kcli chose for each field:

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\Cli\Integration\CliServiceProvider;
use KaririCode\Console\Core\Input\ArgvInput;
use KaririCode\Console\Core\Output\BufferedOutput;

$output = new BufferedOutput();

$status = CliServiceProvider::buildApplication()->dispatch(
    new ArgvInput(['make:dpo', 'UserRegistration', '--fields=email:string,cpf:cpf', '--dry-run']),
    $output,
);

assert($status === 0);
assert(str_contains($output->buffer, "#[Validate('required', 'email')]"));
assert(str_contains($output->buffer, "#[Validate('required', 'cpf')]"));

echo $output->buffer;
```

### Start a project

The commands below require `kcli` 5.3 or later. See [Installation](#installation)
if you do not have the CLI yet. Run `kcli doctor` to check PHP and Composer
before creating a project.

```bash
kcli new catalog --preset=api
cd catalog
kcli serve
```

In another terminal, request the catalog:

```bash
curl -fsS -H 'Accept: application/hal+json' http://127.0.0.1:8000/books
```

Expect HTTP 200 and a HAL collection with `BOOK-01` under `_embedded.books`.
The API preset installs dependencies and applies the official RestApi and
OpenAPI recipes. From the project directory, run `composer test` for the
generated test suite. See [the API preset](#api-preset)
for OpenAPI export and the application layout.

For a minimal starter, use `kcli new app --install`, then run `kcli serve`
from `app/`. Plain `kcli new app` only writes files; it does not install
dependencies or initialize Git. Add `--git` if you want a local repository.

Both profiles generate a `SECURITY.md`, a fail-closed test and the
required `composer security` release check. Run it on a trusted Linux
runner with independently pinned owner documents, as the generated
security guide describes. Local development does not need those
credentials or tools. Generation does not declare an ASVS level.

### Common commands

```bash
# Create an application: HTTP and console entries and a first flow
kcli new hello-api

# Generate a DPO with field inference
kcli make:dpo UserRegistration --fields=email:string,password:string,name:string,cpf:cpf

# Preview without writing
kcli make:dpo Order --fields=amount:money,status:string --dry-run

# Generate a Command
kcli make:command SendWelcomeEmail

# Generate an Entity
kcli make:entity Product --fields=name:string,price:money,sku:string

# Generate a Value Object
kcli make:value-object Money --fields=amount:float,currency:string

# Generate Repository interface + DB skeleton
kcli make:repository UserRepository

# Generate an application service
kcli make:service UserRegistration

# Inspect DI container bindings
kcli inspect:container

# Inspect routes as tree
kcli inspect:router --format=tree

# Scan source for ARFA 1.3 violations
kcli check:arfa --path=src

# Check installed KaririCode package versions
kcli check:ecosystem
```

## Code generation

### `new` — Application

```bash
kcli new hello-api
cd hello-api && composer install && kcli serve
```

Writes, in `hello-api/`, an application that runs as soon as Composer
installs it:

| Path | What it holds |
|---|---|
| `composer.json` | `app/hello-api`, kariricode/framework 6.6, kariricode/console 7.1 and the packages the flow uses, PHPUnit 11.5, scripts `serve` and `test` |
| `public/index.php`, `config/http.php` | HTTP entry and pipeline: framework `HttpKernel`, `ProblemDetailsMiddleware` as the error boundary, `RouterRequestHandler` |
| `bin/console` | Console entry: the commands of `config/commands.php` and of the packages in `config/packages/` |
| `config/settings/app.php` | The settings: the variable, the default and the type of each, read once by kariricode/configurator and sealed |
| `config/container.php`, `config/packages/`, `.env.example` | The services: the environment of the process and then `.env`, the settings, one file per package that `kcli add` installed, the classes of `src/` with a DI attribute (compiled by `php bin/console container:compile`), the providers that packages declare, booted by the framework's `Application` |
| `config/routes.php`, `config/commands.php` | One line per edge the application serves, plus `GET /health` |
| `src/Flow/Subscribe/`, `tests/Flow/SubscribeFlowTest.php` | A first flow from `make:flow`: email and name in, trimmed and validated, `POST /subscriptions` and `subscribe` |
| `tests/ApplicationTest.php` | The whole HTTP pipeline: health check and a 404 as Problem Details |
| `devkit.php`, `devkit.lock` | DevKit configuration and the resolved toolchain to commit with the application |
| `phpstan.neon.dist`, `psalm.xml`, `.php-cs-fixer.dist.php`, `phpunit.xml.dist` | PHPStan maximum level, Psalm level 1, PER Coding Style and PHPUnit strict checks |
| `.gitignore`, `README.md` | Local files to ignore and the application's own guide |

The files of `kcli new hello-api`:

```text
hello-api/
├── bin/
│   ├── console
│   └── security-check
├── config/
│   ├── packages/
│   │   └── .gitkeep
│   ├── settings/
│   │   └── app.php
│   ├── commands.php
│   ├── container.php
│   ├── http.php
│   └── routes.php
├── public/
│   └── index.php
├── security/
│   ├── owner.env.example
│   ├── policy.example.json
│   └── providers.example.json
├── src/
│   └── Flow/
│       └── Subscribe/
│           ├── SubscribeConsole.php
│           ├── SubscribeFlow.php
│           ├── SubscribeFlowProvider.php
│           ├── SubscribeHttp.php
│           └── SubscribeInput.php
├── tests/
│   ├── Flow/
│   │   └── SubscribeFlowTest.php
│   ├── ApplicationTest.php
│   └── SecurityBoundaryTest.php
├── var/
│   └── .gitkeep
├── .env.example
├── .gitignore
├── .php-cs-fixer.dist.php
├── README.md
├── SECURITY.md
├── composer.json
├── devkit.lock
├── devkit.php
├── infection.json.dist
├── phpstan.neon.dist
├── phpunit.xml.dist
└── psalm.xml
```

After installing the application dependencies, run `kcode --no-docker init`
and `kcode --no-docker quality` from the application directory. The generation
matrix runs all four checks, audits both dependency locks and scans the
scaffold for credentials. Those checks are not an ARFA or ASVS assessment.
Every failure is answered as RFC 9457 Problem Details: 404 and 405 from the
router, 422 from the flow, 500 for the rest, which is also logged. The
Composer name is `app/` and the directory's name in lower case; `.` creates
the application in the current directory. Existing files are not replaced
without `--force`. A destination that is a symbolic link, or that has one where
a file would go, is refused, also with `--force`: the files would land in
another directory. Remove the link or pass the real directory.

To start from an empty directory and let the CLI install dependencies:

```bash
kcli new hello-api --install
cd hello-api
kcli serve
```

Use a new directory name in a parent you control. The CLI installs in a
private sibling staging directory with Composer scripts and plugins disabled,
then publishes the installed app. It refuses existing destinations and
`--force` in this mode. `--install --dry-run` starts no process and writes
nothing. Omit `--install` or use `--no-install` to keep generation-only
behavior. Add `--git` to initialize a local repository with a first commit,
or use `--git --no-install` to initialize without downloading dependencies.
If your Git identity is missing, the app is published with an empty Git
history and an explanation. The default is `--no-git`; kcli changes no
global configuration and never pushes the new project.

### API preset

```bash
kcli new catalog --preset=api
cd catalog
kcli serve
```

The generated `GET /books` route uses RestApi's responder through the
container. The preset requires OpenAPI 3.1.4 or later in the 3.x line.
With `kcli` 5.4 or later, run `kcli openapi:export --output=-` from the project
directory to inspect the schema without writing a file. OpenAPI reads the same
route registry as the application, not a parallel route list. On `kcli` 5.3,
run `php bin/console openapi:export --output=-` directly.

The explicit API choice installs its packages and applies their recipes before
publication. Its package configuration and export command are not templates
owned by the CLI. The API preset rejects `--no-install` rather than publishing
an incomplete app; `--dry-run` previews without starting Composer. Use the
default `minimal` preset for the 5.x generation-only behavior.

### `doctor` — Check the workstation

Run `kcli doctor` before scaffolding. PHP, its required extensions and
Composer must be available; Git and Docker are optional. Missing items
include a remedy. Use `kcli doctor --format=json` for automation. The check
only looks for launchers on PATH; it does not run them, inspect a Docker
daemon, or install anything.

### `serve` — Local development

From the generated project directory, after `composer install`:

```bash
kcli serve
# Or choose another local port:
kcli serve --port=8080
```

This runs PHP's development server on `127.0.0.1` only, with `public/`
as the document root. Stop it with Ctrl+C; a signal that ends kcli, such as
the `kill` of a script, ends the server too. It is not a production server.
Existing projects can keep using their `composer serve` script.

### `add` and `remove` — Packages and their recipes

```bash
kcli add orm                  # composer require kariricode/orm, then its recipe
kcli migrate --dry-run        # preview pending migrations
kcli migrate                  # apply them
kcli remove orm               # the recipe out, then composer remove
```

A package declares its recipe in `extra.kariricode.recipe` of its
composer.json: files to copy into the application, directories to create
and variables to document in `.env.example`. For kariricode/orm that is
`config/packages/orm.php`, which the application's container loads (its
providers and its commands), the `database/migrations` and `var`
directories and the database variables. `kariricode.lock` records each
file with the SHA-256 of what was written, the directories created and
the variables added; commit it. `kcli remove` deletes a file only while it
still holds what was written (`--force` deletes it anyway) and a directory
only when nothing but its `.gitkeep` is left. Every path of a recipe is
relative and stays inside the package and the application.

Both commands change the application whole or put it back as it was. Composer
first works the command out in a copy of the manifest, and nothing changes when:

- a file of the recipe exists (`kcli add --force` replaces it);
- a file that would stay in `bin/`, `config/`, `public/` or `src/` names a
  class of the package, such as settings you edited in `config/packages/`;
  `kcli remove` lists those files, and `--force` removes the package anyway;
- the package cannot be installed, or another one requires it.

When a later step fails, or you press Ctrl+C, kcli puts the application back:
the files, the directories with their mode and owner, and the symbolic links. It
runs `composer install`, with `--no-dev` when vendor/ was installed like that, and
leaves no composer.lock where there was none. If it cannot put something back, as
on a full disk, or cannot give back the group of a deleted file that others may not
read, it names that path and leaves `composer install` to you: restore it from
version control, and its group, first. A file that the system does not let
`kcli remove` delete is such a failure too, and the reason of the system stands
below its path.

`kcli add orm:^7.1` passes a Composer constraint; `kcli add acme/billing`
installs a package of another vendor, applying its recipe when it has one.

### `make:dpo` — Data Preparation Object

A DPO is a readonly input object. kcli writes the names of the rules; kariricode/validator and kariricode/sanitizer implement them, in your application. The generator translates field hints into variadic rule aliases and parameter maps for validator 3.2 and sanitizer 2.2. Install property-inspector 3.0 to process attributes. Passwords retain surrounding whitespace. Review inferred format checks for phone, currency, timezone, color and locale against your domain. They check syntax only.

```bash
kcli make:dpo UserRegistration --fields=email:string,password:string,name:string,cpf:cpf,phone:phone
```

Add `--standalone` to omit the Console MapInput attribute and import. Use `--dry-run` to preview. Existing generated classes are not migrated automatically.

```php
#[MapInput]
final readonly class UserRegistrationDpo
{
    public function __construct(
        #[Validate('required', 'email')]
        #[Sanitize('trim', 'lower_case')]
        public string $email,

        #[Validate('required', ['length', ['min' => 8]])]
        public string $password,

        #[Validate('required', ['length', ['max' => 255]])]
        #[Sanitize('trim', 'capitalize')]
        public string $name,

        #[Validate('required', 'cpf')]
        #[Sanitize('trim', 'digits_only')]
        public string $cpf,

        #[Validate('required', ['pattern', ['pattern' => '/\\A[0-9]{7,15}\\z/']])]
        #[Sanitize('trim', 'digits_only')]
        public string $phone,
    ) {}
}
```

Run the generated object against released components in isolation with `composer install -d integration/dpo` followed by `composer -d integration/dpo test`.

### `make:command` — Console 4.6 Command

```bash
kcli make:command SendWelcomeEmail --namespace=App\\Command
```

Generates `SendWelcomeEmailCommand`, which implements `KaririCode\Console\Contract\Command` directly: `$name` and `$description` as interface properties, `configure()` for arguments and options, and `execute()` returning `ExitCode`. The command name comes from the class: `send:welcome:email`.

### `make:entity` — Domain Entity

```bash
kcli make:entity User --fields=name:string,email:email,status:string
```

Generates a `final class` entity with a private constructor, a `create()` factory, a `public readonly` id with identity `equals()`, and state as `public private(set)` properties (PHP 8.4 asymmetric visibility, Spec V4.3.3 type taxonomy). No getters are generated.

### `make:value-object` — Final Readonly Value Object

```bash
kcli make:value-object PersonName --fields=first_name:string,last_name:string
```

Generates a `final readonly class` with a private constructor, a static `of()` factory and `equals()`. The factory refuses a blank value for the field names that the inference treats as required, such as `first_name`; for the others it leaves a comment where your rules go. Only text fields get that check: a number, a date or a boolean cannot be blank.

### `make:repository` — Repository Interface + Implementation

```bash
kcli make:repository UserRepository
```

Generates two files: `UserRepository` (interface) and `DbUserRepository` (skeleton implementation). Both targets are checked before anything is written, so one file that exists stops both.

### `make:service` — Application Service

```bash
kcli make:service UserRegistration
```

Generates `UserRegistrationService`, a `final class` with a constructor-injection placeholder for its repository.

### `make:grammar` and `make:visitor` — kariricode/parser extensions

```bash
kcli make:grammar Blade --namespace=App\\Parser
kcli make:visitor ImportCollector --namespace=App\\Parser
```

Generate classes for the contracts of kariricode/parser 4.1: `BladeGrammar`
implements `Grammar` with `id()` (`blade`) and `phpVersionRange()`;
`ImportCollectorVisitor` implements `NodeVisitor`, whose `enterNode()` and
`leaveNode()` return a replacement node or `null`.

### `make:flow` — Flow with its edges

```bash
kcli make:flow PlaceOrder --fields=sku:string,quantity:int --http=POST:/orders --console=orders:place
```

Writes up to six files, checked together before any is written; `--http` and
`--console` choose the edges:

```text
src/Flow/PlaceOrder/PlaceOrderInput.php     DPO with the sanitizer and validator attributes of each field
src/Flow/PlaceOrder/PlaceOrderFlow.php      Your business stage; no HTTP, console or engine setup
src/Flow/PlaceOrder/PlaceOrderFlowProvider.php  Container wiring: typed input preparation, the shared flow and edges
src/Flow/PlaceOrder/PlaceOrderHttp.php      PSR-15 handler: JSON in, 200 JSON or 422 RFC 9457 Problem Details out
src/Flow/PlaceOrder/PlaceOrderConsole.php   orders:place, one argument per field, exit 65 on invalid input
tests/Flow/PlaceOrderFlowTest.php           runs the flow and both edges against the real packages
```

Both edges call the same flow, so the business rule lives once, in
`PlaceOrderFlow::handle()`. Field types are those of `make:dpo`, except
`datetime`: JSON and console arguments carry text, so declare a date as
`string` and parse it in a stage. `--http` takes `POST`, `PUT` or `PATCH`,
because the edge decodes the JSON body. The application needs
kariricode/framework 6.3, kariricode/http 6.1, kariricode/console 6.1,
kariricode/validator 4.2 and kariricode/sanitizer 3.2, or later versions.

The generated flow keeps business behavior in `handle()`. Infrastructure is
wired through the provider's `BindableContainer` contract. Register
`new PlaceOrderFlowProvider()` in `$providers` in `config/container.php`.
Add the HTTP class to `config/routes.php` and the console class ID
(`PlaceOrderConsole::class`) to `config/commands.php`, as printed by `make:flow`.
On an older starter that only accepts console instances, register the
provider and command ID via a `config/packages/` declaration (with
`providers` and `commands` keys) instead. Also bind the shared
`PropertyInspector` and `PropertyChangeApplier` contracts once in that
app's container, as the current starter does, so the package providers
can supply the attribute processors. Existing generated files are not rewritten.

### `make:resource` — REST resource

```bash
kcli add rest-api
kcli make:resource Book --fields=title:string,price:int
```

Writes `BookInput` and `BookFlow` (as `make:flow`), `BookStore` (the records
in `var/data/books.json`, to replace with kariricode/orm), `BookNotFoundException`
and `BookResource` under `src/Resource/Book/`, and `BookFlowTest` and
`BookResourceTest`. Then it prints the five lines for `config/routes.php`:
`GET /books` lists with page links, `POST /books` answers 201 with Location
or 422, `GET /books/{id}` answers with an ETag and 304, `PATCH` takes a merge
patch or a JSON Patch and answers 412 to a stale If-Match, and `DELETE`
answers 204. `--route` sets the collection path; the default is the plural
of the name (`OrderLine` gives `/order-lines`).

### `make:operation` — Local orders starter (deprecated)

Deprecated since 5.1.0; use `make:flow`. From a KaririCode M1 starter root run `kcli make:operation CotarPedido --http --console --test --dry-run`. Remove `--dry-run` to create a fresh operation-CotarPedido directory. Each flag is optional. The starter reads explicit POST /v1/CotarPedido and console registrations. Both use action.php. Run `php operation-CotarPedido/test.php` to check the sample price. The command never replaces an existing directory, even with a new selection. Review local edits before removing generated files.

## Inspection

### `inspect:container`

Displays all DI container bindings with their concrete types and singleton status.

```bash
kcli inspect:container --format=table
kcli inspect:container --format=json
kcli inspect:container --filter=Service
```

### `inspect:router`

Lists all registered routes with method, path, handler, and name.

```bash
kcli inspect:router --format=tree
kcli inspect:router --method=GET
kcli inspect:router --path=/api
```

---

### Adapters for `inspect:*`

The inspect commands read the application through ports the CLI owns
(ADR-011). Bind an implementation in the application container, or pass a
container to `CliServiceProvider::buildApplication($container)`:

| Port | Command | Without an adapter |
|---|---|---|
| `BindingSource` | `inspect:container` | status line |
| `RouteSource` | `inspect:router` | status line |
| `SyntaxTreeDumper` | `inspect:ast` | exit 1 |
| `DiagnosticsSource` | `inspect:diagnostics` | exit 1 |
| `ComplianceEngine` | `check:arfa` | built-in regex engine |

The `kcli` binary starts without a container, so the last three ports need a
script of your own that calls `buildApplication($container)`.

```bash
kcli inspect:ast src/User.php --show-positions          # 0 ok, 1 no adapter, 2 unreadable file
kcli inspect:diagnostics src --severity=warning --format=json
```

### Explicit project inspection (experimental)

In a trusted checkout, try:

```sh
kcli --project=/path/to/app inspect:container --declared
kcli --project=/path/to/app inspect:container --format=json
kcli --project=/path/to/app inspect:router --format=json
```

The first command checks for a local `kariri.inspect.php` without running
it. It does not establish that PHP dependencies are installed or that the
bindings are valid. Effective inspection executes that one adapter as PHP
in the CLI process. Use it only with projects you trust; it is not a
sandbox. There is no discovery from ancestor directories or implicit
execution from the current directory. The adapter returns a
`BindableContainer` holding the existing `BindingSource` and/or
`RouteSource` ports. It must not print anything while booting.
The binary resolves only the selected source, once per inspection.

Explicit project mode reports an unavailable capability with exit 2. An
available capability can legitimately return no rows (exit 0). A boot
failure exits 1. Standalone mode is unchanged. This experiment does not
define a new Framework API or a project manifest.

## Compliance checking

### `check:arfa` — ARFA 1.3 / Spec V4.3.3 Scanner

Runs the installed engine’s static source checks and returns a CI exit code. A clean scan does not prove behavioral conformance or an ARFA level.

```bash
kcli check:arfa --path=src

kcli check:arfa --severity=P0          # list only build-breaking violations
kcli check:arfa --format=json | jq .   # pure JSON, verdict in the exit code

# Exit codes:
# 0 — no static findings, or only P1 findings without --fail-on-p1
# 1 — P0 findings or an incomplete assessment
# 2 — P1 violations with --fail-on-p1
```

To opt in to the AST checks, install Parser in the **same Composer environment**
as the CLI and select the engine explicitly:

```bash
composer require --dev 'kariricode/parser:^5.0.1'
vendor/bin/kcli check:arfa --engine=ast --path=src --format=json
```

For a Composer-global kcli, install Parser with
`composer global require 'kariricode/parser:^5.0.1'` instead. Selecting AST
without a compatible Parser returns exit 1 and an incomplete result, never a
regex fallback. Completed AST scans report all 15 built-in check IDs in `summary.rules`, an empty `summary.rules_skipped` and reserved IDs in `summary.rules_reserved`. V17 uses PHP comment tokens. V12 examines literal patterns and V16 examines direct exception names. These checks do not certify an ARFA level.

If the project keeps domain types in a namespace of their own, declare
that boundary explicitly for the E-001 checks:

```bash
vendor/bin/kcli check:arfa --engine=ast --domain-namespace='App\Domain' --path=src --format=json
```

This applies V04a, V04b and V07 to named types in `App\Domain` and its
subnamespaces, but not to `App\DomainAdapters`. Other static checks still
cover all scanned files. A malformed or unmatched namespace returns
`INCOMPLETE` (exit 1). Without the option, the legacy broad scan is unchanged.
Every JSON summary labels its scope as `static-only` and behavioral
conformance as `not-assessed`.

**Built-in regex rules:**

| Code | Severity | Rule | Source |
|---|---|---|---|
| V01 | P0 | `declare(strict_types=1)` is the first statement | strict typing |
| V03 | P1 | backed enum needs a documented external contract | E-003 |
| V04a / V04b | P0 | `toArray()` / `fromArray()` on a domain type | E-001 |
| V07 | P1 | `jsonSerialize()` on a domain type | E-001 |
| V09 | P1 | more than one class per file | one type per file |
| V10 | P1 | `@package`, `@author`, `@license`, `@since`, `@copyright`, `@category`, `@version` | §17 |
| V11 | P1 | untyped class constant | typed constants |
| V12 | P1 | regex ends with `$` instead of `\z` (no `m` flag) | anchors |
| V13 | P1 | parameterless `getX()` method | properties over getters |
| V14 | P0 | property hook in a `readonly` class | E-040 |
| V15 | P1 | type lacks `Preconditions:`, `Thread-safety:`, `Side effects:`, `Example:` or `References:` | §17 |
| V16 | P1 | `throw new` of a generic SPL exception | contract families |
| V17 | P1 | `// ──` section marker that is not 72 columns | style |
| V18 | P1 | `object`-typed parameter | §31 |

V02, V05, V06 and V08 are reserved for AST engines plugged in through the
`ComplianceEngine` port (ADR-004, ADR-011).

### `check:ecosystem`

Reads `composer.lock` (`packages` and `packages-dev`) from the working directory and compares each KaririCode package with the lowest release that works with kariricode/exception 3, the only line with support: contract 2.14.1, exception 3.0.0, class-discovery 2.0.0, property-inspector 3.0.0, processor-pipeline 3.0.0, cache 4.1.0, console 7.1.0, router 6.0.3 and database 4.4.0. The default diagnostic also checks installed packages from the orders profile, with the minima above taking precedence. Unlisted KaririCode packages are reported as `UNKNOWN` and cause exit 1. Branch installs are reported as `DEV`; exit 1 when a package is below its minimum or the lock is missing or invalid.

```bash
kcli check:ecosystem
kcli check:ecosystem --json
```

For the [orders example](https://github.com/KaririCode-PHP/examples/tree/bbac46d73222cf456b6c3fbe09fdce46740bbca2/evidence/framework-orders), run an external CLI from that directory with `kcli check:ecosystem --profile=orders-v1 --json`. The CLI checks the SHA-256 of the complete lock against the locked and the lowest graph that CI exercises, both on kariricode/exception 3. Even a whitespace change requires revalidation. Missing production dependencies cannot be supplied by packages-dev. Exit 0 means an exact graph match, 1 means unverified, 2 means unknown profile. The report includes the pinned Spec 4.6.1 manifest hash. ARFA 1.3 and the version of the Spec are independent. Neither regex checks nor a matching lock establish conformance of application behavior.

To update the profile, review the lock diff, update the pinned examples revision and expected hashes, and rerun both sets of application tests on both PHP versions. Keep the previous profile and its lock together for rollback.

The default check is a historical package-floor diagnostic, not a full
Specification gate or a generated-application certification. New application
packages such as Dotenv can appear as UNKNOWN until a tested profile covers
them. Missing, invalid or empty KaririCode locks exit 1. With `--json`, lock
errors are one object with an `error` string; comparable graphs keep their
existing array of results.

## Database migrations

In a trusted application created by `kcli new`, install the ORM recipe once.
The application's `.env` selects the database; the recipe uses `var/app.sqlite`
when `DATABASE_URL` is not set.

```bash
kcli add orm
kcli make:migration "Create books table"
# Edit the generated migration in database/migrations.
kcli migrate:status
kcli migrate --dry-run
kcli migrate
```

Use `kcli migrate:rollback` only when you intend to revert the last applied
migration and have checked its down operation. To run from another directory,
put `--project=PATH` before the command, for example
`kcli --project=./books migrate:status`.

These commands run the selected application's `bin/console`. The ORM owns
the migrations, database connection, options, and exit status. Individual
command help is available as `kcli migrate --help`; to list all commands
registered by the project, use `php bin/console list`. Existing scripts using
`php bin/console migrate` still work. Only run these commands in a project
whose code you trust.

## OpenAPI export

`kcli openapi:export` requires `kcli` 5.4 or later and the official OpenAPI
recipe. The API preset installs it for you. In an existing trusted application
without it, run `kcli add openapi` first. Then run:

```bash
kcli openapi:export
kcli openapi:export --output=-
```

The project console exports the document from the application's registered
routes. By default the recipe writes `public/openapi.json`; `--output=-`
writes only the document to stdout. To select a different trusted application,
put `--project=PATH` before the command. The command runs the project's PHP,
preserves its exit status and does not install OpenAPI by itself.

## Compile a trusted application

Run `kcli cache:build` in the trusted project root with APP_BUILD unset.
This runs `php app.php build` in a separate process with the application
dependencies. The application must publish its route table, container and
public configuration atomically and print a single SHA-256 release ID.
Only set APP_BUILD after checking the exit status. Keep the previous code,
lock and ID together for rollback. Never run the command on untrusted code.

## Limits

- The `inspect:*` commands show nothing about an application until you write an adapter; this package includes none ([ADR-011](docs/adr/ADR-011-component-boundaries.md)).
- A field type that kcli does not know becomes `string`, without a warning ([SECURITY.md](SECURITY.md)).
- `make:repository` writes method bodies that throw until you implement them, and `make:resource` keeps its records in a JSON file until you replace the store ([ADR-018](docs/adr/ADR-018-make-resource.md)).
- `GeneratorTarget` also names middleware, events, listeners, validators, sanitizers and transformers. No generator is registered for them, so the registry throws `GeneratorNotFoundException` until you register one.
- `check:arfa` reads source text. A clean scan does not prove behaviour or an ARFA level ([ADR-004](docs/adr/ADR-004-compliance-engines.md)).
- `check:ecosystem` uses the minimum versions of an older line and exits 1 for a KaririCode package that it does not list, so it can refuse a current application.
- `cache:build` needs an `app.php` with a `build` command. An application of `kcli new` has none; it compiles its container with `php bin/console container:compile`.
- `make:dpo`, `make:entity`, `make:value-object`, `make:flow` and `make:resource` write a class that PHP refuses when a field is named `this`, or when two names are equal in camel case, such as `first_name` and `firstName`. Rename the field.
- When `add` or `remove` fails, kcli puts the files back, but not everything around them: an empty directory of the recipe stays away, a directory that it makes again has the default mode, and a symbolic link that `remove` had deleted comes back as a file. The `composer install` that follows also installs the development packages, and writes a `composer.lock` where there was none.
- `serve` is a development server, on `127.0.0.1` only ([ADR-020](docs/adr/ADR-020-local-development-server.md)).
- `add`, `serve`, `cache:build`, the migration and OpenAPI commands and `--project` run Composer or the PHP code of the project. Use them only in a project that you trust.
- Field inference has opinionated defaults that may not match every project's validation library, and its name table follows kariricode/validator ([ADR-002](docs/adr/ADR-002-field-inference-engine.md)).
- Generator plugins must register before the first `get()`: the registry seals itself then ([ADR-003](docs/adr/ADR-003-generator-registry-auto-seal.md)).
- `kcli` is a local developer tool: it runs with the permissions of whoever starts it and is not meant for untrusted input ([SECURITY.md](SECURITY.md)).

## Architecture

### ARFA 1.3 Compliance

**P1 — Immutable State Transformation:** All value objects (`GeneratorContext`, `GeneratedFile`, `FieldDescriptor`, `InspectionResult`, `WriteOutcome`) are `final readonly`. Generators never mutate inputs.

**P2 — Reactive Flow Composition:** The generation pipeline composes `FieldInferenceEngine → Generator → FileWriter` as pure function composition with no shared state.

**P3 — Adaptive Context Awareness:** `FieldInferenceEngine` adapts to the semantic meaning of field names, producing enriched `FieldDescriptor` objects without requiring explicit configuration.

**P4 — Protocol Agnosticism:** All commands implement `KaririCode\Console\Contract\Command`. They can be driven by `ArgvInput` (CLI) or `ArrayInput` (tests) without code changes.

### File structure

```text
cli/
├── bin/kcli             the binary
├── src/
│   ├── Contract/        ports: generators, inspection adapters, compliance engine, Composer
│   ├── Core/
│   │   ├── Application/ writing files, installation and Git of a new project
│   │   ├── Command/     the commands, by group
│   │   ├── Generator/   one class per artifact, and the registry
│   │   ├── Inference/   rules chosen from the fields
│   │   ├── Inspector/   container, routes, regex compliance engine
│   │   ├── Recipe/      applying and reverting package recipes
│   │   └── Template/    table, tree, JSON and plain output
│   ├── Enum/
│   ├── Exception/
│   ├── Integration/     service provider, project console, AST engine
│   └── ValueObject/
├── resources/scaffold/  files that `new` copies
├── integration/         runs generated code against released packages
├── tests/
└── docs/
```

## Errors

Block 8900–8999 of the registry of codes. Each failure is a final class on
the base of its family in kariricode/exception, built only by its named
constructors, one per rule, and its message starts with `[CLI_89xx]`
(ADR-009, ADR-014). The family says who must act (KaririCode Specification
4.11.0 §8.4): the person who runs the command for `Validation` and
`Conflict`, the file system for `Runtime`, the application that set up the
generator registry for `Configuration`.

| Code | Class | Family | Named constructors |
|---|---|---|---|
| 8900 | `InvalidClassNameException` | Validation | `notPascalCase()`, `reservedWord()` |
| 8901 | `InvalidNamespaceException` | Validation | `notIdentifiers()` |
| 8902 | `InvalidFieldDefinitionException` | Validation | `notNameAndType()`, `namedThis()`, `sameProperty()`, `noFlowInput()`, `notDecodableByFlow()` |
| 8903 | `InvalidFlowEdgeException` | Validation | `notMethodAndPath()`, `notCollectionPath()`, `notCommandName()` |
| 8904 | `InvalidPackageNameException` | Validation | `notAPackage()` |
| 8920 | `GeneratorNotFoundException` | Configuration | `forTarget(GeneratorTarget $target)` |
| 8921 | `InvalidRecipeException` | Configuration | `malformed()`, `unreadableLock()` |
| 8940 | `TargetFileExistsException` | Conflict | `withoutForce(string $path)` |
| 8941 | `WriteFailedException` | Runtime | `directoryNotCreated(string $path, string $directory, string $systemError)`, `fileNotWritten(string $path, string $systemError)`, `fileNotRemoved(string $path, string $systemError)` |
| 8942 | `RegistrySealedException` | Configuration | `afterFirstRead(GeneratorTarget $target)` |
| 8943 | `ScaffoldToolchainUnavailableException` | Runtime | `bundledLockUnavailable()` |
| 8944 | `ScaffoldSecurityUnavailableException` | Runtime | `bundledTemplateUnavailable()` |
| 8945 | `LinkedDestinationException` | Conflict | `throughLink(string $path)` |
| 8946 | `PackageInUseException` | Conflict | `byFiles(array $files)` |

A message never repeats what the person typed, nor a path (E-047): the
target and the paths are typed data (`$target`, `$path`, `$directory`), and
the make: commands print the path of a file system failure on the line
after the message:

```text
✗ [CLI_8940] A file already exists at the target path; pass --force to replace it.
  /app/src/Domain/Entity/Customer.php
```

`CliException` takes every failure of the package, and its `$errorCode` is a
`CliCode`. `InvalidScaffoldRequestException` (8900–8904) and
`ScaffoldFailureException` (8940–8945) are interfaces of their codes.

## Upgrading from 5.0.0-rc.2 and 4.x

The codes keep their numbers; the classes, the factories and some families
change. A `catch` of `InvalidScaffoldRequestException`,
`ScaffoldFailureException`, `GeneratorNotFoundException` or a
kariricode/contract family keeps working, except for the families that
moved (below).

| 5.0.0-rc.2 and 4.x | 5.0.0 |
|---|---|
| `InvalidScaffoldRequestException::invalidClassName()` | `InvalidClassNameException::notPascalCase()` or `::reservedWord()` |
| `InvalidScaffoldRequestException::invalidNamespace()` | `InvalidNamespaceException::notIdentifiers()` |
| `InvalidScaffoldRequestException::invalidFieldDefinition()` | `InvalidFieldDefinitionException::notNameAndType()` |
| `GeneratorNotFoundException::forTarget(string $target)`, NotFound | `GeneratorNotFoundException::forTarget(GeneratorTarget $target)`, Configuration |
| `ScaffoldFailureException::fileExists(string $path)`, Runtime | `TargetFileExistsException::withoutForce(string $path)`, Conflict (a subfamily of Runtime) |
| `ScaffoldFailureException::writeFailed(string $path, string $systemError)` | `WriteFailedException::directoryNotCreated(string $path, string $directory)` or `::fileNotWritten(string $path)` |
| `ScaffoldFailureException::registrySealed(string $target)`, Runtime | `RegistrySealedException::afterFirstRead(GeneratorTarget $target)`, Configuration |

The classes no longer extend `\InvalidArgumentException` or
`\RuntimeException` directly: catch the package's interfaces or the
kariricode/contract families instead. Code that read the path out of a
message reads `$path`.

## Conformance

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

The ASVS scope is in [SECURITY.md](SECURITY.md), and the records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |

## Compatibility

The public types tagged `@api` are covered: within a major version, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.0 §32.3). Types tagged `@internal`, the experimental inspection of `--project`, message texts, performance and cache or serialized formats are not part of the promise.

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit)
(ADR-013). Install once the `kcode` release that `.github/workflows/ci.yml` pins by
version and SHA-256. `devkit.php` pins PHPUnit, PHPStan, Psalm, PHP-CS-Fixer and
Infection, and they run the configs committed here (ADR-010).

```bash
composer install
kcode init                 # installs the pinned tools into .kcode/
composer check             # cs-check, phpstan (max), psalm (level 1), complexity, test, security
composer test-conformance  # the Specification's conformance tests only
composer mutation          # mutation testing, MSI >= 80
composer sbom              # CycloneDX 1.5 SBOM from composer.lock
```

`composer.lock` is committed and CI pins every action by commit SHA (§32). kcode's
binary is `kcode`, this package's is `kcli` (ADR-006).
[CONTRIBUTING.md](CONTRIBUTING.md) lists the code rules.

## Documentation

- [SPEC-001 — KaririCode\Cli](docs/spec/SPEC-001-cli.md)
- [Architecture decision records](docs/adr)
- [QD-V4110-COMPLIANCE: kariricode/cli 5.7.0](docs/quality/QD-V4110-COMPLIANCE.md)
- [QD-V480-COMPLIANCE: kariricode/cli](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/cli](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE — KaririCode\Cli 4.1.0](docs/quality/QD-V433-COMPLIANCE.md)
- [KaririCode\Cli — Documentation Index](docs/README.md)

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md)
describes; please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/cli/issues); pull requests
must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
