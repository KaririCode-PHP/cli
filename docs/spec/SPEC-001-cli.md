# SPEC-001 — KaririCode\Cli

**Version:** 5.7.0 · **Spec:** 4.11.0 · **ARFA:** 1.3, level 1 · **ASVS:** 5.0, level 1
**Status:** Implemented; the gate results are in QD-V4110-COMPLIANCE

## 1. Purpose

`kcli` is the developer toolchain of the ecosystem: it scaffolds Spec-conformant
code (`make:*`), inspects a running application through ports (`inspect:*`),
checks source trees and installed versions (`check:*`) and runs the build of a
trusted application (`cache:build`). It never runs in a request path.

## 2. Dependencies and boundaries (§31, ADR-011)

| Package | Constraint | Role |
|---|---|---|
| `kariricode/contract` | ^2.12 | Exception families (ADR-009); `DI\ServiceProvider`, `DI\BindableContainer` |
| `kariricode/exception` | ^3.0 | The bases of the exceptions and the code registry's `ErrorCode` (ADR-014) |
| `kariricode/console` | ^7.1 | Host framework: commands implement its `Command` contract, with `$name` and `$description` properties and an `ExitCode` result (documented §31 exception; ADR-001, amendment) |
| `ext-json`, `ext-mbstring` | * | JSON output; display-width-aware tables |

Optional capabilities arrive through CLI-owned ports, implemented by the
application or an adapter package and bound in its container:

| Port | Used by | Without it |
|---|---|---|
| `BindingSource` → `iterable<BindingEntry>` | `inspect:container` | status line, exit 0 |
| `RouteSource` → `iterable<RouteEntry>` | `inspect:router` | status line, exit 0 |
| `SyntaxTreeDumper::dump(file, format, withPositions)` | `inspect:ast` | exit 1 |
| `DiagnosticsSource::diagnose(path, minimumSeverity, maxFiles)` | `inspect:diagnostics` | exit 1 |
| `ComplianceEngine` (`name`, `scan(directory)`) | `check:arfa` | `RegexComplianceEngine` |

## 3. Commands

| Command | Writes | Exit codes |
|---|---|---|
| `make:dpo`, `make:entity`, `make:value-object` | PHP files (`--fields` inferred) | 0 done or dry run; 1 any contract exception |
| `make:command`, `make:repository`, `make:service`, `make:grammar`, `make:visitor` | PHP files | 0; 1 |
| `add`, `remove` | `kcli add` resolves the package in a copy of the manifest, refuses a recipe file that exists, then runs `composer require` and writes the recipe of `extra.kariricode.recipe` and `kariricode.lock`, or puts the application back as it was; `kcli remove` refuses while the code of the application names the package (8946), then reverts what the lock records and runs `composer remove`, or puts the application back as it was; a file that cannot be put back as it was is named | 0; 1 |
| `new` | `<directory>/` with `composer.json`, `public/index.php`, `bin/console`, `config/routes.php`, `config/commands.php`, the `Subscribe` flow of `make:flow`, `devkit.php`, `phpstan.neon.dist`, `phpunit.xml.dist`, `.gitignore` and `README.md`; optional staged installation with `--install` and Git initialization with `--git`; `--preset=api` installs and applies the official package recipes | 0 complete or preview; 1 installation or write failure; 2 invalid staging arguments |
| `serve` | Foreground PHP development server on loopback; `--port` defaults to 8000 | 0 normal exit; 1 missing project, dependencies or process failure; 2 invalid port |
| `doctor` | Read-only environment checks; text or `--format=json` | 0 required checks pass; 1 prerequisites missing; 2 invalid format |
| `make:flow` | `<path>/<Name>/` with `<Name>Input`, `<Name>Flow` (business stage), `<Name>FlowProvider` (container composition) and the edges `--http` and `--console` select, plus `<tests>/<Name>FlowTest.php` | 0; 1 |
| `make:resource` | `<path>/<Name>/` with `<Name>Input`, `<Name>Flow`, `<Name>FlowProvider` from `make:flow`, `<Name>Store`, `<Name>NotFoundException` and `<Name>Resource`, plus `<tests>/<Name>FlowTest.php` and `<Name>ResourceTest.php`; prints the five routes (ADR-018) |
| `make:operation` (deprecated) | A new `operation-<Name>/` directory with the files `--http`, `--console` and `--test` select | 0 done or dry run; 1 the directory cannot be created or a write fails; 2 invalid name |
| `inspect:container`, `inspect:router` | Output only | 0 |
| `inspect:ast` | Output only | 0; 1 no adapter or parse failure; 2 unreadable file |
| `inspect:diagnostics` | Output only | 0; 1 error diagnostics, no adapter or adapter failure; 2 bad path or severity |
| `check:arfa` | Output only | 0 no static findings or P1 only without `--fail-on-p1`; 1 P0 found or assessment incomplete; 2 P1 found with `--fail-on-p1` |
| `check:ecosystem` | Output only | 0 every comparable package at its minimum; 1 outdated or unknown KaririCode package, or missing, malformed, or non-KaririCode lock; 2 unknown `--profile` |
| `check:ecosystem --profile=orders-v1` | Output only | 0 the lock matches a graph exercised in CI; 1 unverified graph or missing lock |
| `make:migration`, `migrate`, `migrate:status`, `migrate:rollback` | Project ORM recipe decides (preview with `migrate --dry-run`) | Project result; 2 if no project console, 1 if launch fails |
| `openapi:export` | Project OpenAPI recipe: `public/openapi.json` by default, stdout with `--output=-` | Project result; 2 if no project console, 1 if launch fails |
| `cache:build` | Nothing itself; the application's `php app.php build` publishes its artifacts | 0 release ID printed; 1 build failed or no release ID; 2 not an application root, or `APP_BUILD` set |

`make:*` except `make:operation` run through `ScaffoldRunner`; `FileWriter`
checks the whole batch before the first write and never overwrites without
`--force` (ADR-005, ADR-008). `make:operation` creates its directory
exclusively and never replaces an existing one. `new` also refuses to write
through a symbolic link at its destination or below it (8945), with `--force`
and in `--dry-run` too; links above the destination are followed (ADR-016).

The migration and OpenAPI commands above are allowlisted delegates. They run
the trusted application's `bin/console` in a child PHP process from the current
directory or the project selected by a leading `--project=PATH`. The CLI
preserves argument boundaries, streams and child exit status. The project
owns options, package registration and work; kcli neither loads its autoloader
in-process nor depends on ORM or OpenAPI to delegate.

Explicit project inspection mode (experimental): `kcli --project=<path>` followed by
`inspect:container` or `inspect:router` loads the project's
`kariri.inspect.php` adapter into the CLI process, which executes that
project's PHP. `--declared` only reports whether the adapter exists (0 or 2).
Outside the delegates listed above, exit 2 for any unsupported command, a missing adapter or an unavailable capability;
1 when the adapter fails to boot or prints while booting.

## 4. Generated artifacts

| Target | Shape | Notes |
|---|---|---|
| DPO | `final readonly class` | `#[Validate]` / `#[Sanitize]` inferred per field (ADR-002) |
| Entity | `final class`, `public readonly $id`, `public private(set)` state | named constructor `create()` |
| Value Object | `final readonly class`, `of()` with guards | guards throw `\InvalidArgumentException` (V16, ADR-012) |
| Core\Command | `final class` implementing Console 4.6 `Command` | `#[AsCommand]`, `$name`/`$description` properties, `execute()` returns `ExitCode` |
| Repository | `interface` + `final class` adapter | aggregate-typed parameters; adapter stubs throw until implemented (V16) |
| Service | `final class` | constructor-injection placeholder |
| Grammar, Visitor | `final class` implementing kariricode/parser 4.1 `Grammar` / `NodeVisitor` | `id()` and `phpVersionRange()`; `enterNode()`/`leaveNode()` return `?Node` |

Every generated type carries the five documentation elements of §17.

## 5. Error model (ADR-009, ADR-014)

One final class per code, on the base of its family in kariricode/exception;
the family says who must act (Specification 4.11.0 §8.4).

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

Messages start with `[CLI_89xx]` and contain neither the input nor a path
(E-047): the target and the paths are typed data, and
`ScaffoldRunner::report()` prints a path on the line after the message.
`InvalidScaffoldRequestException` and `ScaffoldFailureException` are
interfaces of their codes; `CliException` takes every failure.

## 6. Internal taxonomy

| Kind | Types |
|---|---|
| Value Objects (`final readonly`) | `GeneratorContext`, `FieldDescriptor`, `GeneratedFile`, `InspectionResult`, `WriteOutcome`, `BindingEntry`, `RouteEntry` |
| Pure enums (E-003) | `GeneratorTarget`, `FieldType`, `OutputFormat`, `ViolationSeverity`, `WriteStatus` |
| Backed enum (E-003) | `CliCode`: the registry's numbers, which kariricode/exception's `ErrorCode` reads from `->value` |
| Services (`final`, stateless) | 8 generators, `FieldInferenceEngine`, `FileWriter`, `ScaffoldRunner`, `OutputRenderer`, inspectors, `RegexComplianceEngine` |
| Two-phase service | `GeneratorRegistry` (sealed on first `get()`, ADR-003) |
| Ports | `Generator`, `Inspector` and the five ports of §2 |
| Internal (`@internal`, outside the §32.3 promise) | `BuildCacheCommand`, `MakeOperationCommand`, `OrdersProfile`, `ProjectConsole`, `ProjectInspection` |

## 7. `check:arfa` rules (regex engine, ADR-004)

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

V02, V05, V06 and V08 are reserved for AST engines. Rows carry `code`,
`severity`, `file`, `line` and `message`; the summary carries `files_scanned`,
`p0_violations`, `p1_violations`, `total`, `status` and `engine`.
The CLI verifies the full result before applying the display-only severity
filter. The counters must be integers and match the P0/P1 rows and total.
The `status` must be `NO STATIC VIOLATIONS DETECTED` or `VIOLATIONS FOUND`,
as appropriate. Invalid or incomplete results exit 1 and produce
`summary.status: INCOMPLETE` in JSON. A valid result describes static checks
only; it does not declare an ARFA level. JSON marks that boundary as
`assessment_scope: static-only` and `behavioral_conformance: not-assessed`.

`--engine=ast` selects the optional KaririCode Parser 5.0.1+ adapter.
The covered rules are V01 (strict directive), V03 (backed enums), V04a and V04b (public toArray and fromArray declarations), V09
(multiple named classes), V10 (tags in attached docblocks), V11 (untyped
class constants), V13 (public parameterless getters), V14 (hooked properties declared in readonly classes), V15 (missing
documentation labels on named types) and V18 (declared `object` parameters).
V09 is reported at the second named class. V10 locates the actual tag, and
V15 reads the docblock attached to each named class, enum, interface or trait;
neither counts text in fenced examples. V18 covers nullable and union
parameter types, not return types or documentation. These are source checks:
V15 cannot judge the semantic quality of a paragraph and V18 is a review
finding, not proof of coupling. JSON lists the applied rules in `summary.rules`.
V04 compares names case-insensitively. It flags public declarations across all types. Review domain applicability manually. V07 flags public jsonSerialize declarations. V12 checks common delimiters in literal preg_* patterns. V16 checks direct generic exception names without alias resolution. V17 uses comment tokens to measure section markers. Completed AST reports list skipped and reserved IDs separately in `summary.rules_skipped` and `summary.rules_reserved`. Exit zero conveys no behavioral assurance.
With `--engine=ast --domain-namespace='App\Domain'`, E-001 rules V04a,
V04b and V07 examine public declarations on named classes, interfaces, traits
and enums in the declared namespace and its descendant segments. PHP namespace
comparison ignores case. A similarly spelled segment, the global namespace,
and anonymous classes are not in the declared scope. The scope is supplied
by the project; this is not semantic inference or proof that the project has
named every domain type. The other checks still apply to all scanned files.
An invalid prefix, use with any other engine, or a prefix matching no named
type returns `INCOMPLETE` (1). The optional prefix uses ASCII PHP identifiers.
Matching scans expose `domain_namespace` and `domain_types_scanned`. Without
this option, the legacy broad E-001 scan is preserved.

A missing Parser or an incomplete
parse exits 1 rather than switching engines. The default still uses the
configured engine, normally the dependency-free regex engine.

## 8. Quality gates (§13, §29.1, §32; ADR-010)

`composer check` runs `cs-check`, `phpstan` (max), `psalm` (level 1),
`complexity` (cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4, cognitive ≤ 15),
`test` and `security`; CI adds `kcode spec:check`, `kcode perf:audit`,
`kcode docs:examples:run`, `infection` (MSI ≥ 80) and `sbom`
(CycloneDX 1.5). Conformance tests (`tests/Conformance`) check the rules of
§7 on the CLI itself, the error model, G4 metadata, the supply chain files,
the documentation layout and that `kcli --version` reports the latest release
in CHANGELOG.md.

## 9. ARFA 1.3 mapping

| Principle | Where |
|---|---|
| P1 Immutable state | Value Objects; registry sealed after first use |
| P3 Adaptive context | `FieldInferenceEngine` infers processors from names and types |
| P4 Protocol agnosticism | generators produce strings only; I/O in `FileWriter`; `InspectionResult` is rendered by `OutputRenderer` in any format; capabilities reach the CLI through ports |

## 10. Known deviations

| Item | Rule | Status |
|---|---|---|
| `InspectionResult::$rows` / `$summary` are array shapes | §18 | Accepted: renderer input, not a domain type |
| `Generator::generate()` returns `list<GeneratedFile>` | §18 | Accepted: typed list |
| `kariricode/console` required | §31 | Documented exception (ADR-011) |
| Generated VO guards and repository stubs throw SPL exceptions | V16 | Intended P1 for the application to replace (ADR-012) |
| No complexity breach | §13 | `kcode complexity` exempts the two readonly DPO constructors and counts a `match` once, so the five breaches the old token-based check baselined are gone and `tools/complexity-baseline.json` is empty |
